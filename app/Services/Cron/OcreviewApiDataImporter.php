<?php

declare(strict_types=1);

namespace App\Services\Cron;

use App\Models\CommentRepositories\CommentDB;
use App\Models\Repositories\DB;
use App\Models\SQLite\SQLiteInsertImporter;
use App\Models\SQLite\SQLiteStatistics;
use App\Models\SQLite\SQLiteRankingPosition;
use App\Models\SQLite\SQLiteOcgraphSqlapi;
use App\Services\Cron\Utility\CronUtility;
use PDO;
use PDOStatement;

/**
 * ocgraph_sqlapi データベース（SQLite）へのデータインポートサービス
 * 
 * docker compose exec app ./vendor/bin/phpunit app/Services/Cron/test/OcreviewApiDataImporterUpsertTest.php
 *　
 * 【実行頻度】毎時実行を想定
 *
 * 【差分同期の仕組み】
 * このインポーターは、実行が中断されても自動的に差分を検知して最新化できる設計になっています。
 * 各テーブルのインポート処理は、前回の最終取り込み時点を記録し、その時点以降の差分のみを取得します。
 * そのため、数時間～数日間実行が停止していても、次回実行時に自動的に未取り込みデータを全て取り込み、
 * データベースを最新状態に復元できます。
 *
 * 【データソース】
 * - ソースDB: MySQL ocgraph_ocreview（メインデータベース）
 * - ソースDB: SQLite statistics（統計データ）
 * - ソースDB: SQLite ranking_position（ランキング履歴データ）
 * - ターゲットDB: SQLite ocgraph_sqlapi（API公開用データベース）
 */
class OcreviewApiDataImporter
{
    protected PDO $targetPdo;
    protected PDO $sourcePdo;
    protected PDO $sourceCommentPdo;
    protected PDO $sqliteStatisticsPdo;
    protected PDO $sqliteRankingPositionPdo;

    /** Discord通知カウンター */
    private int $progressLogCount = 0;

    /** Discord通知間隔（何件処理するごとに通知するか） */
    private const PROGRESS_LOG_INTERVAL = 100;

    /** チャンクサイズ（MySQL一括処理） */
    private const CHUNK_SIZE = 2000;

    /** チャンクサイズ（SQLite一括処理） */
    private const CHUNK_SIZE_SQLITE = 10000;

    /** open_chat → openchat_master で取り込む全列（transformOpenChatRow の入力） */
    private const OPEN_CHAT_ALL_COLUMNS = 'id, emid, name, url, description, img_url, member, emblem, category, join_method_type, api_created_at, created_at, updated_at';

    /** 毎時の全件照合で突き合わせる照合キー列（transformOpenChatScanRow の入力。名前・説明・画像の文字列列は含めない） */
    private const OPEN_CHAT_SCAN_COLUMNS = 'id, emid, url, member, emblem, category, join_method_type, api_created_at, created_at, updated_at';

    public function __construct(
        private SQLiteInsertImporter $sqlImporter,
    ) {}

    /**
     * 全データインポート処理を実行
     *
     * 各テーブルのインポート処理を順次実行します。
     * すべての処理は差分同期対応しているため、実行が中断されても次回実行時に自動復旧します。
     */
    public function execute(): void
    {
        $this->initializeConnections();

        // オープンチャットマスターデータのインポート（全件照合による差分同期）
        $this->importOpenChatMaster();

        // 現存オープンチャットIDのインポート（全件洗い替え）
        $this->importOpenChatExisting();

        // 成長ランキングのインポート（全件リフレッシュ）
        $this->importGrowthRankings();

        // 日次メンバー統計のインポート（差分同期）
        $this->importDailyMemberStatistics();

        // LINE公式アクティビティ履歴のインポート（差分同期）
        $this->importLineOfficialActivityHistory();

        // LINE公式ランキング総数のインポート（差分同期）
        $this->importTotalCount();

        // 削除されたオープンチャット履歴のインポート（差分同期）
        $this->importOpenChatDeleted();

        // 公式ランキング未掲載（掲載制限）記録のインポート（全件リフレッシュ）
        $this->importRankingBan();

        // コメント関連データのインポート（差分同期）
        $commentImporter = new OcreviewApiCommentDataImporter($this->sourceCommentPdo, $this->targetPdo);
        $commentImporter->execute();

        // 全インポート完了時刻を記録（API の lastUpdate として返す）
        $this->recordImportFinishedAt();
    }

    /**
     * インポート処理の完了時刻を import_meta テーブルに記録する。
     *
     * ここに記録された時刻が、データAPIのレスポンスの lastUpdate として返される。
     */
    private function recordImportFinishedAt(): void
    {
        // 新規テーブルのため、存在しなければ作成（本番の既存DBにも自動反映）
        $this->targetPdo->exec(
            "CREATE TABLE IF NOT EXISTS import_meta (meta_key TEXT PRIMARY KEY, meta_value TEXT NOT NULL)"
        );

        $stmt = $this->targetPdo->prepare(
            "INSERT OR REPLACE INTO import_meta (meta_key, meta_value) VALUES ('last_imported_at', ?)"
        );
        $stmt->execute([date('Y-m-d H:i:s')]);
    }

    /**
     * データベース接続を初期化
     *
     * テスト時にオーバーライド可能にするためprotectedに変更
     */
    protected function initializeConnections(): void
    {
        // ソースデータベース（MySQL: ocgraph_ocreview）に接続
        $this->sourcePdo = DB::connect();

        // ソースデータベース（MySQL: ocgraph_comment）に接続
        $this->sourceCommentPdo = CommentDB::connect();

        // ターゲットデータベース（SQLite: ocgraph_sqlapi）に接続
        $this->targetPdo = SQLiteOcgraphSqlapi::connect();

        // 統計データベース（SQLite: statistics）に読み取りで接続
        // （mode=ro は WAL の -shm に触れず私的 wal-index＋排他ロック化するため rw で開く。
        //   バッチは busy_timeout 既定10秒のまま長く待つ）
        $this->sqliteStatisticsPdo = SQLiteStatistics::connect([
            'mode' => '?mode=rw'
        ]);

        // ランキング履歴データベース（SQLite: ranking_position）に読み取りで接続
        $this->sqliteRankingPositionPdo = SQLiteRankingPosition::connect([
            'mode' => '?mode=rw'
        ]);
    }

    /**
     * オープンチャットマスターデータのインポート（全件照合による差分同期）
     *
     * 【差分同期の仕組み】
     * open_chat の全行を id 順に走査し、openchat_master の同じ部屋と照合キー列
     * （名前・説明・画像を除く全列: updated_at・メンバー数・参加URL・参加方法・カテゴリ・バッジ・emid・作成日時・登録日時）
     * を突き合わせて、違う行だけを反映する。
     * - ターゲットに無い行／メンバー数以外の照合キー列が違う行 → 全列を取り直して UPSERT
     * - メンバー数だけが違う行 → current_member_count だけを一括 UPDATE
     *
     * 【透かし方式（WHERE updated_at >= MAX(last_updated_at)）をやめた理由】
     * open_chat.updated_at は「書き込んだ時刻」ではない。既存行の更新はクローラ起動時の cron 時刻
     * （OpenChatUpdaterDtoFactory: 毎時の HH:30:00 で固定）、新規行の登録は実時刻（FROM_UNIXTIME(time())）が入る。
     * そのため毎時処理の取り込みで新規行の実時刻（例 00:52:13）まで透かしが進んだ後に、
     * 日次クローリング（数十分〜数時間続き、スタンプは 23:30:00 / 00:30:00 のまま）が書いた行は
     * 透かしより古く、以後ずっと取り込まれなかった（本番で全体の約4%・1.1万部屋が古いまま残っていた）。
     * 参加URL（updateUrl）・参加方法も updated_at を動かさずに変わることがあり、透かし方式では追随できなかった
     * （本番で参加URL 約9千件・参加方法 約1.5千件がずれていた）。
     * 全件照合は書き込み順・スタンプの付け方・取り込みの中断に左右されず、照合のたびに必ず収束する。
     * 照合キー列だけの走査なので約26万行でも数秒で終わる。
     *
     * 名前・説明・画像の変更は必ず updated_at の更新を伴う（OpenChatUpdaterDtoFactory）ので、
     * 毎時は照合キー列だけで足りる（重い文字列列を毎時全件読まないため）。
     * 全列の突き合わせは resyncOpenChatMasterAllColumns()（管理画面から一度だけ）。
     *
     * テスト時にアクセス可能にするためprotected
     */
    protected function importOpenChatMaster(): void
    {
        $this->syncOpenChatMaster(compareAllColumns: false);
    }

    /**
     * openchat_master を open_chat と全列で照合し、違う行をすべて取り直す（一度きりの埋め直し用）。
     *
     * 管理画面 /admin/apidb_resync_master からバックグラウンドで実行する。毎時の照合（キー列のみ）で
     * 拾えない「updated_at は同じだが中身が違う行」まで含めて揃える。冪等なので何度実行してもよい。
     *
     * @return int 取り直した（UPSERT・メンバー数更新した）行数
     */
    public function resyncOpenChatMasterAllColumns(): int
    {
        $this->initializeConnections();
        return $this->syncOpenChatMaster(compareAllColumns: true);
    }

    /**
     * open_chat を id 順に走査して openchat_master と照合し、差分のある行だけを反映する。
     *
     * ページングは OFFSET ではなく id のキーセット（WHERE id > 前回の最終id）で行う。
     * 走査中に部屋の追加・削除があっても行の取りこぼし・重複が起きない。
     *
     * @param bool $compareAllColumns true: 全列を照合（管理画面からの一括照合）／false: 照合キー列のみ（毎時）
     * @return int 反映した行数
     */
    private function syncOpenChatMaster(bool $compareAllColumns): int
    {
        $sourceColumns = $compareAllColumns ? self::OPEN_CHAT_ALL_COLUMNS : self::OPEN_CHAT_SCAN_COLUMNS;
        $sourceStmt = $this->sourcePdo->prepare(
            "SELECT {$sourceColumns} FROM open_chat WHERE id > ? ORDER BY id LIMIT ?"
        );

        $syncedCount = 0;
        $lastId = 0;

        while (true) {
            $sourceStmt->bindValue(1, $lastId, PDO::PARAM_INT);
            $sourceStmt->bindValue(2, self::CHUNK_SIZE, PDO::PARAM_INT);
            $sourceStmt->execute();
            $rows = $sourceStmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) {
                break;
            }

            $lastId = (int)$rows[array_key_last($rows)]['id'];
            $expectedRows = array_map(
                fn(array $row) => $compareAllColumns ? $this->transformOpenChatRow($row) : $this->transformOpenChatScanRow($row),
                $rows
            );

            $targetRows = $this->fetchTargetOpenChatMasterRows(
                array_keys($expectedRows[0]),
                (int)$rows[0]['id'],
                $lastId
            );

            $fullSyncIds = [];
            $memberOnlyUpdates = [];
            foreach ($expectedRows as $expected) {
                $id = (int)$expected['openchat_id'];
                $target = $targetRows[$id] ?? null;

                if ($target === null) {
                    $fullSyncIds[] = $id;
                    continue;
                }

                $diffColumns = $this->diffColumns($expected, $target);
                if ($diffColumns === []) {
                    continue;
                }

                if ($diffColumns === ['current_member_count']) {
                    $memberOnlyUpdates[] = ['id' => $id, 'member' => $expected['current_member_count']];
                } else {
                    $fullSyncIds[] = $id;
                }
            }

            if ($memberOnlyUpdates === [] && $fullSyncIds === []) {
                continue;
            }

            // チャンク単位でまとめてコミット（行ごとの自動コミットによる fsync の連発を避ける）
            $this->targetPdo->beginTransaction();
            try {
                $this->bulkUpdateTargetRecordsSqlite($memberOnlyUpdates);

                if ($fullSyncIds !== []) {
                    // 全列照合ではすでに全列を持っているので取り直さない
                    $fullSyncIdSet = array_flip($fullSyncIds);
                    $fullRows = $compareAllColumns
                        ? array_values(array_filter($expectedRows, fn(array $row) => isset($fullSyncIdSet[(int)$row['openchat_id']])))
                        : $this->fetchSourceOpenChatRowsByIds($fullSyncIds);

                    $this->sqliteUpsert('openchat_master', $fullRows);
                }

                $this->targetPdo->commit();
            } catch (\Throwable $e) {
                if ($this->targetPdo->inTransaction()) {
                    $this->targetPdo->rollBack();
                }
                throw $e;
            }

            $syncedCount += count($memberOnlyUpdates) + count($fullSyncIds);
        }

        return $syncedCount;
    }

    /**
     * openchat_master から id 範囲の行を取得する（照合用）
     *
     * IN 句ではなく範囲で引く（SQLite のパラメータ数上限を気にしなくてよく、主キーの範囲走査で速い）。
     * 範囲内の削除済み部屋の行も返るが、呼び出し側はソースにある id しか見ないので問題ない。
     *
     * @param string[] $columns
     * @return array<int, array<string, mixed>> openchat_id => 行
     */
    private function fetchTargetOpenChatMasterRows(array $columns, int $minId, int $maxId): array
    {
        $stmt = $this->targetPdo->prepare(
            'SELECT ' . implode(', ', $columns) . ' FROM openchat_master WHERE openchat_id BETWEEN ? AND ?'
        );
        $stmt->execute([$minId, $maxId]);

        $result = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $result[(int)$row['openchat_id']] = $row;
        }
        return $result;
    }

    /**
     * ソースから指定 id の行を全列取得し、openchat_master 形式に変換して返す
     *
     * @param int[] $ids
     * @return array<int, array<string, mixed>>
     */
    private function fetchSourceOpenChatRowsByIds(array $ids): array
    {
        $result = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $stmt = $this->sourcePdo->prepare(
                'SELECT ' . self::OPEN_CHAT_ALL_COLUMNS . " FROM open_chat WHERE id IN ({$placeholders})"
            );
            $stmt->execute($chunk);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $result[] = $this->transformOpenChatRow($row);
            }
        }
        return $result;
    }

    /**
     * 2行の同名列を比べ、値が違う列名を返す（MySQL と SQLite の型の差を吸収して文字列で比較）
     *
     * @return string[]
     */
    private function diffColumns(array $expected, array $actual): array
    {
        $diff = [];
        foreach ($expected as $column => $value) {
            $other = $actual[$column] ?? null;
            $same = $value === null
                ? $other === null
                : $other !== null && (string)$value === (string)$other;

            if (!$same) {
                $diff[] = $column;
            }
        }
        return $diff;
    }

    /**
     * ソースDBのopen_chatレコードをターゲットDBのopenchat_master形式に変換
     */
    private function transformOpenChatRow(array $row): array
    {
        return [
            'openchat_id' => $row['id'],
            'line_internal_id' => $row['emid'],
            'display_name' => $row['name'],
            'invitation_url' => $row['url'],
            'description' => $row['description'],
            'profile_image_url' => $row['img_url'],
            'current_member_count' => $row['member'],
            'verification_badge' => $this->convertEmblem($row['emblem']),
            'category_id' => $row['category'],
            'join_method' => $this->convertJoinMethod($row['join_method_type']),
            'established_at' => $this->convertUnixTimeToDatetime($row['api_created_at']),
            'first_seen_at' => $row['created_at'],
            'last_updated_at' => $row['updated_at'],
        ];
    }

    /**
     * 毎時の照合用：照合キー列だけを openchat_master 形式に変換する
     *
     * transformOpenChatRow() の部分集合。照合キー列を増やすときは両方と OPEN_CHAT_SCAN_COLUMNS を揃える。
     */
    private function transformOpenChatScanRow(array $row): array
    {
        return [
            'openchat_id' => $row['id'],
            'line_internal_id' => $row['emid'],
            'invitation_url' => $row['url'],
            'current_member_count' => $row['member'],
            'verification_badge' => $this->convertEmblem($row['emblem']),
            'category_id' => $row['category'],
            'join_method' => $this->convertJoinMethod($row['join_method_type']),
            'established_at' => $this->convertUnixTimeToDatetime($row['api_created_at']),
            'first_seen_at' => $row['created_at'],
            'last_updated_at' => $row['updated_at'],
        ];
    }

    /**
     * エンブレム値を認証バッジテキストに変換
     */
    private function convertEmblem(?int $emblem): ?string
    {
        return match ($emblem) {
            1 => 'スペシャル',
            2 => '公式認証',
            default => null,
        };
    }

    /**
     * 参加方法タイプを日本語テキストに変換
     */
    private function convertJoinMethod(int $joinMethodType): string
    {
        return match ($joinMethodType) {
            0 => '全体公開',
            1 => '参加承認制',
            2 => '参加コード入力制',
            default => '全体公開',
        };
    }

    /**
     * Unixタイムスタンプを日時文字列に変換
     */
    private function convertUnixTimeToDatetime(?int $unixTime): ?string
    {
        if ($unixTime === null || $unixTime === 0) {
            return null;
        }
        return date('Y-m-d H:i:s', $unixTime);
    }

    /**
     * プリペアドステートメントでデータをチャンク単位で処理
     *
     * @param PDOStatement $stmt 実行するプリペアドステートメント
     * @param array $bindParams バインドするパラメータ配列 [position => [value, type]]
     * @param int $totalCount 処理するレコードの総数
     * @param int $chunkSize チャンクサイズ
     * @param callable $processCallback 取得データを処理するコールバック関数
     * @param string|null $progressMessage 進捗メッセージフォーマット（%dで件数を表示）
     */
    private function processInChunks(
        PDOStatement $stmt,
        array $bindParams,
        int $totalCount,
        int $chunkSize,
        callable $processCallback,
        ?string $progressMessage = null
    ): void {
        $processedCount = 0;

        for ($offset = 0; $offset < $totalCount; $offset += $chunkSize) {
            // 静的パラメータをバインド
            foreach ($bindParams as $position => [$value, $type]) {
                $stmt->bindValue($position, $value, $type);
            }

            // 動的パラメータ（LIMIT、OFFSET）をバインド
            $nextPosition = count($bindParams) + 1;
            $stmt->bindValue($nextPosition, $chunkSize, PDO::PARAM_INT);
            $stmt->bindValue($nextPosition + 1, $offset, PDO::PARAM_INT);

            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($data)) {
                $processCallback($data);
                $processedCount += count($data);

                if ($progressMessage !== null) {
                    $this->log(sprintf($progressMessage, $processedCount, $totalCount));
                }
            }
        }
    }

    /**
     * ログメッセージを出力
     *
     * @param string $message 出力するメッセージ
     */
    private function log(string $message): void
    {
        $this->progressLogCount++;

        // 100回に1回だけ cron ログへ残す（進捗は Discord に送らない。うるさいだけで対応不要なため）
        if ($this->progressLogCount % self::PROGRESS_LOG_INTERVAL === 0) {
            CronUtility::addCronLog($message);
        }
    }

    /**
     * 現在オプチャグラフに存在するオープンチャットIDのインポート（全件洗い替え）
     *
     * メインDB（MySQL: open_chat）に存在するIDが「現在オプチャグラフに存在するルーム」です。
     * openchat_master は過去に存在したルームも保持し続けるため、現存ルームだけを抽出するには
     * このテーブルと JOIN します。差分ではなく毎回全件洗い替え（全削除→全挿入）します。
     */
    private function importOpenChatExisting(): void
    {
        // 新規テーブルのため、存在しなければ作成（本番の既存DBにも自動反映）
        $this->targetPdo->exec(
            "CREATE TABLE IF NOT EXISTS openchat_existing (openchat_id INTEGER PRIMARY KEY)"
        );

        $totalCount = (int)$this->sourcePdo->query("SELECT COUNT(*) FROM open_chat")->fetchColumn();

        if ($totalCount === 0) {
            return;
        }

        $query = "SELECT id AS openchat_id FROM open_chat ORDER BY id LIMIT ? OFFSET ?";
        $stmt = $this->sourcePdo->prepare($query);

        // 全削除→全挿入を1トランザクションにまとめる。
        // WALモードのため、コミットされるまで読み取り側は洗い替え前の状態を見続け、
        // テーブルが一瞬空になる窓は発生しない。失敗時はロールバックして旧データを保持する。
        $this->targetPdo->beginTransaction();
        try {
            // 全件洗い替え（SQLiteはTRUNCATEをサポートしていないため DELETE を使用）
            $this->targetPdo->exec("DELETE FROM openchat_existing");

            $this->processInChunks(
                $stmt,
                [],
                $totalCount,
                self::CHUNK_SIZE,
                function (array $data) {
                    if (!empty($data)) {
                        $this->sqlImporter->import($this->targetPdo, 'openchat_existing', $data, self::CHUNK_SIZE);
                    }
                },
                // 毎時全件洗い替え（常に20万件超）のため進捗のDiscord通知はしない
                null
            );

            $this->targetPdo->commit();
        } catch (\Throwable $e) {
            if ($this->targetPdo->inTransaction()) {
                $this->targetPdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * 成長ランキングのインポート（1時間、24時間、1週間）
     *
     * 【差分同期の仕組み】
     * このテーブルは差分同期ではなく、毎回全件リフレッシュします。
     * ソースDBのランキングデータは常に最新の全順位を保持しているため、
     * 全削除→全挿入で最新状態に更新します。
     */
    private function importGrowthRankings(): void
    {
        $rankings = [
            'statistics_ranking_hour' => 'growth_ranking_past_hour',
            'statistics_ranking_hour24' => 'growth_ranking_past_24_hours',
            'statistics_ranking_week' => 'growth_ranking_past_week',
        ];

        foreach ($rankings as $sourceTable => $targetTable) {
            // ソーステーブルのレコード数を取得
            $countQuery = "SELECT COUNT(*) FROM $sourceTable";
            $totalCount = $this->sourcePdo->query($countQuery)->fetchColumn();

            if ($totalCount === 0) {
                continue;
            }

            // ターゲットテーブルを全削除（SQLiteはTRUNCATEをサポートしていないため DELETE を使用）
            $this->targetPdo->exec("DELETE FROM $targetTable");

            // ソーステーブルから全データを取得
            $query = "
                SELECT
                    id as ranking_position,
                    open_chat_id as openchat_id,
                    diff_member as member_increase_count,
                    percent_increase as growth_rate_percent
                FROM
                    $sourceTable
                ORDER BY id
                LIMIT ? OFFSET ?
            ";

            $stmt = $this->sourcePdo->prepare($query);

            $this->processInChunks(
                $stmt,
                [],
                $totalCount,
                self::CHUNK_SIZE,
                function (array $data) use ($targetTable) {
                    if (!empty($data)) {
                        $this->sqlImporter->import($this->targetPdo, $targetTable, $data, self::CHUNK_SIZE);
                    }
                },
            );

            // レコード数の整合性を検証し、不一致があれば修正
            $this->verifyAndFixRecordCount(
                $sourceTable,
                $targetTable,
                'id',
                'ranking_position',
                function ($row) {
                    return [
                        'ranking_position' => $row['id'],
                        'openchat_id' => $row['open_chat_id'],
                        'member_increase_count' => $row['diff_member'],
                        'growth_rate_percent' => $row['percent_increase']
                    ];
                },
                $this->sourcePdo,
                $this->targetPdo
            );
        }
    }

    /**
     * 日次メンバー統計のインポート
     *
     * 【差分同期の仕組み】
     * ターゲットDBの record_id の最大値を取得し、それより大きいIDのレコードのみをソースから取得。
     * 実行が中断されても、前回の最終取り込みID以降のレコードを自動的に取り込みます。
     */
    private function importDailyMemberStatistics(): void
    {
        // ターゲットDBから最大レコードIDを取得（差分同期の起点）
        $stmt = $this->targetPdo->query("SELECT COALESCE(MAX(record_id), 0) as max_id FROM daily_member_statistics");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $maxId = (int)$result['max_id'];

        // ソースDBから差分レコード数を取得
        $stmt = $this->sqliteStatisticsPdo->prepare("SELECT count(*) FROM statistics WHERE id > ?");
        $stmt->execute([$maxId]);
        $count = $stmt->fetchColumn();

        if ($count === 0) {
            return;
        }

        // 差分レコードのみを取得
        $query = "
            SELECT
                id as record_id,
                open_chat_id as openchat_id,
                member as member_count,
                date as statistics_date
            FROM
                statistics
            WHERE id > ?
            ORDER BY id
            LIMIT ? OFFSET ?
        ";

        $stmt = $this->sqliteStatisticsPdo->prepare($query);

        $this->processInChunks(
            $stmt,
            [1 => [$maxId, PDO::PARAM_INT]],
            $count,
            self::CHUNK_SIZE_SQLITE,
            function (array $data) {
                if (!empty($data)) {
                    $this->sqlImporter->import($this->targetPdo, 'daily_member_statistics', $data, self::CHUNK_SIZE_SQLITE);
                }
            },
            'daily_member_statistics: %d / %d 件処理完了'
        );

        // レコード数の整合性を検証し、不一致があれば修正
        // ※ 本番環境の大量データ（8700万行）でメモリ不足・タイムアウトが発生するため無効化
        // IDベースの差分同期のため、チャンク処理が正常完了すれば整合性は保証される
        // $this->verifyAndFixRecordCount(
        //     'statistics',
        //     'daily_member_statistics',
        //     'id',
        //     'record_id',
        //     function ($row) {
        //         return [
        //             'record_id' => $row['id'],
        //             'openchat_id' => $row['open_chat_id'],
        //             'member_count' => $row['member'],
        //             'statistics_date' => $row['date']
        //         ];
        //     },
        //     $this->sqliteStatisticsPdo,
        //     $this->targetPdo
        // );
    }

    /**
     * LINE公式ランキング総数のインポート
     *
     * 【差分同期の仕組み】
     * ターゲットDBの record_id の最大値を取得し、それより大きいIDのレコードのみをソースから取得。
     * 実行が中断されても、前回の最終取り込みID以降のレコードを自動的に取り込みます。
     */
    private function importTotalCount(): void
    {
        // ターゲットDBから最大レコードIDを取得（差分同期の起点）
        $stmt = $this->targetPdo->query("SELECT COALESCE(MAX(record_id), 0) as max_id FROM line_official_ranking_total_count");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $maxId = (int)$result['max_id'];

        // ソースDBから差分レコード数を取得
        $stmt = $this->sqliteRankingPositionPdo->prepare("SELECT count(*) FROM total_count WHERE id > ?");
        $stmt->execute([$maxId]);
        $count = $stmt->fetchColumn();

        if ($count === 0) {
            return;
        }

        // 差分レコードのみを取得
        $query = "
            SELECT
                id as record_id,
                total_count_rising as activity_trending_total_count,
                total_count_ranking as activity_ranking_total_count,
                time as recorded_at,
                category as category_id
            FROM
                total_count
            WHERE id > ?
            ORDER BY id
            LIMIT ? OFFSET ?
        ";

        $stmt = $this->sqliteRankingPositionPdo->prepare($query);

        $this->processInChunks(
            $stmt,
            [1 => [$maxId, PDO::PARAM_INT]],
            $count,
            self::CHUNK_SIZE_SQLITE,
            function (array $data) {
                if (!empty($data)) {
                    $this->sqlImporter->import($this->targetPdo, 'line_official_ranking_total_count', $data, self::CHUNK_SIZE_SQLITE);
                }
            },
            'line_official_ranking_total_count: %d / %d 件処理完了'
        );

        // レコード数の整合性を検証し、不一致があれば修正
        // ※ 時系列データのため将来的に大量データになる可能性があり、メモリ不足・タイムアウトが発生するため無効化
        // IDベースの差分同期のため、チャンク処理が正常完了すれば整合性は保証される
        // $this->verifyAndFixRecordCount(
        //     'total_count',
        //     'line_official_ranking_total_count',
        //     'id',
        //     'record_id',
        //     function ($row) {
        //         return [
        //             'record_id' => $row['id'],
        //             'activity_trending_total_count' => $row['total_count_rising'],
        //             'activity_ranking_total_count' => $row['total_count_ranking'],
        //             'recorded_at' => $row['time'],
        //             'category_id' => $row['category']
        //         ];
        //     },
        //     $this->sqliteRankingPositionPdo,
        //     $this->targetPdo
        // );
    }

    /**
     * LINE公式アクティビティ履歴のインポート（ランキング・急上昇）
     *
     * 【差分同期の仕組み】
     * ターゲットDBの record_id の最大値を取得し、それより大きいIDのレコードのみをソースから取得。
     * 実行が中断されても、前回の最終取り込みID以降のレコードを自動的に取り込みます。
     */
    private function importLineOfficialActivityHistory(): void
    {
        $tables = [
            'ranking' => 'line_official_activity_ranking_history',
            'rising' => 'line_official_activity_trending_history',
        ];

        foreach ($tables as $sourceTable => $targetTable) {
            // ターゲットDBから最大レコードIDを取得（差分同期の起点）
            $stmt = $this->targetPdo->query("SELECT COALESCE(MAX(record_id), 0) as max_id FROM $targetTable");
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $maxId = (int)$result['max_id'];

            // ソースDBから差分レコード数を取得
            $stmt = $this->sqliteRankingPositionPdo->prepare("SELECT count(*) FROM {$sourceTable} WHERE id > ?");
            $stmt->execute([$maxId]);
            $count = $stmt->fetchColumn();

            if ($count === 0) {
                continue;
            }

            $positionColumn = $sourceTable === 'ranking' ? 'activity_ranking_position' : 'activity_trending_position';

            // 差分レコードのみを取得
            $query = "
                SELECT
                    id as record_id,
                    open_chat_id as openchat_id,
                    category as category_id,
                    position as {$positionColumn},
                    strftime('%Y-%m-%d %H:%M:%S', time) as recorded_at,
                    strftime('%Y-%m-%d', date) as record_date
                FROM
                    {$sourceTable}
                WHERE id > ?
                ORDER BY id
                LIMIT ? OFFSET ?
            ";

            $stmt = $this->sqliteRankingPositionPdo->prepare($query);

            $this->processInChunks(
                $stmt,
                [1 => [$maxId, PDO::PARAM_INT]],
                $count,
                self::CHUNK_SIZE_SQLITE,
                function (array $data) use ($targetTable) {
                    if (!empty($data)) {
                        $this->sqlImporter->import($this->targetPdo, $targetTable, $data, self::CHUNK_SIZE_SQLITE);
                    }
                },
                "$targetTable: %d / %d 件処理完了"
            );

            // レコード数の整合性を検証し、不一致があれば修正
            // ※ 履歴データは数千万行規模になる可能性があり、メモリ不足・タイムアウトが発生するため無効化
            // IDベースの差分同期のため、チャンク処理が正常完了すれば整合性は保証される
            // $this->verifyAndFixRecordCount(
            //     $sourceTable,
            //     $targetTable,
            //     'id',
            //     'record_id',
            //     function ($row) use ($sourceTable) {
            //         $positionColumn = $sourceTable === 'ranking' ? 'activity_ranking_position' : 'activity_trending_position';
            //         return [
            //             'record_id' => $row['id'],
            //             'openchat_id' => $row['open_chat_id'],
            //             'category_id' => $row['category'],
            //             $positionColumn => $row['position'],
            //             'recorded_at' => date('Y-m-d H:i:s', strtotime($row['time'])),
            //             'record_date' => date('Y-m-d', strtotime($row['date']))
            //         ];
            //     },
            //     $this->sqliteRankingPositionPdo,
            //     $this->targetPdo
            // );
        }
    }

    /**
     * ターゲットDBのレコードを一括更新（CASE文で高速化）
     *
     * SQLiteのパラメータ数制限（デフォルト999）を考慮してチャンク処理を行います。
     * 1レコードあたり3パラメータ（id × 2 + member × 1）を使用するため、
     * 999 / 3 = 333が理論上の最大値。安全マージンを考慮して250件ずつ処理します。
     */
    private function bulkUpdateTargetRecordsSqlite(array $records): void
    {
        if (empty($records)) {
            return;
        }

        // SQLiteのパラメータ数制限を考慮したチャンクサイズ
        $recordsPerBatch = 100;

        // レコードをチャンク単位で処理
        foreach (array_chunk($records, $recordsPerBatch) as $chunk) {
            $this->executeBulkUpdateBatch($chunk);
        }
    }

    /**
     * バッチ単位でのUPDATE実行
     */
    private function executeBulkUpdateBatch(array $records): void
    {
        // CASE文を使った一括UPDATE
        $whenClauses = [];
        $openchatIds = [];
        $params = [];

        foreach ($records as $record) {
            $whenClauses[] = "WHEN ? THEN ?";
            $openchatIds[] = $record['id'];
            $params[] = $record['id'];
            $params[] = $record['member'];
        }

        // 全openchat_idを最後に追加
        $params = array_merge($params, $openchatIds);

        $whenClause = implode(' ', $whenClauses);
        $placeholders = implode(',', array_fill(0, count($openchatIds), '?'));

        $sql = "UPDATE openchat_master SET current_member_count = CASE openchat_id {$whenClause} END WHERE openchat_id IN ($placeholders)";

        $stmt = $this->targetPdo->prepare($sql);
        $stmt->execute($params);
    }

    /**
     * SQLite用UPSERTヘルパー（INSERT ... ON CONFLICT ... DO UPDATE）
     *
     * MySQLの ON DUPLICATE KEY UPDATE と同等の動作をSQLiteで実現します。
     * INSERT OR REPLACE と異なり、既存レコードを削除せずに更新します。
     *
     * 高速化のため一括UPSERT（複数VALUES句）を使用
     * SQLiteのパラメータ数制限（デフォルト999）を考慮してチャンク処理を行います
     */
    protected function sqliteUpsert(string $tableName, array $data): void
    {
        if (empty($data)) {
            return;
        }

        $columns = array_keys($data[0]);
        $columnCount = count($columns);

        // SQLiteのパラメータ数制限（デフォルト999）を考慮したチャンクサイズ
        // openchat_master は13カラムなので、999 / 13 = 76が理論上の最大値
        // 安全マージンを考慮して50件ずつ処理（50 × 13 = 650パラメータ）
        $recordsPerBatch = (int)floor(999 / $columnCount) - 20;

        // データをチャンク単位で処理
        foreach (array_chunk($data, $recordsPerBatch) as $chunk) {
            $this->executeSqliteUpsertBatch($tableName, $chunk, $columns, $columnCount);
        }
    }

    /**
     * SQLite UPSERT のバッチ実行
     */
    private function executeSqliteUpsertBatch(string $tableName, array $chunk, array $columns, int $columnCount): void
    {
        // openchat_master テーブルの主キーは openchat_id
        $primaryKey = 'openchat_id';

        // line_internal_idが重複する既存レコードを削除（openchat_idが異なる場合）
        if ($tableName === 'openchat_master') {
            $this->removeConflictingLineInternalIds($chunk);
        }

        // UPDATE句を生成（主キー以外のカラムを更新）
        $updateClauses = [];
        foreach ($columns as $column) {
            if ($column !== $primaryKey) {
                $updateClauses[] = "{$column} = excluded.{$column}";
            }
        }

        // 一括UPSERT用のVALUES句を生成
        $placeholders = '(' . implode(', ', array_fill(0, $columnCount, '?')) . ')';
        $valuesClause = implode(', ', array_fill(0, count($chunk), $placeholders));

        $sql = "INSERT INTO {$tableName} (" . implode(', ', $columns) . ") " .
            "VALUES {$valuesClause} " .
            "ON CONFLICT({$primaryKey}) DO UPDATE SET " . implode(', ', $updateClauses);

        // 全行のデータを1次元配列にフラット化
        $allValues = [];
        foreach ($chunk as $row) {
            foreach (array_values($row) as $value) {
                $allValues[] = $value;
            }
        }

        $stmt = $this->targetPdo->prepare($sql);
        $stmt->execute($allValues);
    }

    /**
     * line_internal_idが重複する既存レコードを削除
     * （openchat_idが異なる場合のみ）
     *
     * openchat_masterテーブルでは line_internal_id にUNIQUE制約があるため、
     * 異なるopenchat_idで同じline_internal_idを持つレコードが存在すると、
     * UPSERT時にUNIQUE制約違反が発生する。
     * これを防ぐため、挿入前に重複する古いレコードを削除する。
     */
    private function removeConflictingLineInternalIds(array $chunk): void
    {
        foreach ($chunk as $row) {
            if (!empty($row['line_internal_id'])) {
                $stmt = $this->targetPdo->prepare(
                    "DELETE FROM openchat_master
                     WHERE line_internal_id = ? AND openchat_id != ?"
                );
                $stmt->execute([$row['line_internal_id'], $row['openchat_id']]);
            }
        }
    }

    /**
     * 削除されたオープンチャット履歴のインポート
     *
     * 【差分同期の仕組み】
     * ターゲットDBの deleted_at の最大値を取得し、それ以降に削除されたレコードのみをソースから取得。
     * 実行が中断されても、前回の最終取り込み時点以降の削除レコードを自動的に取り込みます。
     *
     * 【idカラムについて】
     * open_chat_deleted.id は AUTO_INCREMENT だが、実際には openchat_id の値が明示的に挿入されています。
     * このため、openchat_master.openchat_id = open_chat_deleted.id でJOINできます。
     */
    /**
     * 公式ランキング未掲載（掲載制限）記録のインポート（差分同期）
     *
     * 【差分同期の仕組み】
     * ranking_ban の行は「未掲載検知で INSERT（flag=0・end_datetime NULL）→ 復活時に一度だけ
     * UPDATE（flag=1・end_datetime 設定・update_items）→ 以後不変」というライフサイクル
     * （RankingBanTableUpdater::updateTable は flag=0 の行しか更新しない）。そのため
     *   1. 新規行: id がターゲットの最大 id より大きい行
     *   2. 変更行: 復活で閉じられた行だけ ＝ end_datetime がターゲットの最終クローズ時刻以降の行
     * の2種類を UPSERT すれば完全に追随でき、全件リフレッシュは不要（約270万行を毎時
     * 入れ直すとサーバ負荷と Discord 進捗通知の連打になるため差分化した経緯がある）。
     * 境界の重複取得は INSERT OR REPLACE で冪等。ターゲットが空のときだけ初回全件ロード。
     * 進捗メッセージは渡さない（Discord 通知を出さない）。
     * sort_datetime は MariaDB の VIRTUAL 生成列のためインポート対象外。
     */
    private function importRankingBan(): void
    {
        // 新規テーブルのため、存在しなければ作成（本番の既存DBにも自動反映）
        $this->targetPdo->exec(
            "CREATE TABLE IF NOT EXISTS ranking_ban (
                id INTEGER PRIMARY KEY,
                open_chat_id INTEGER NOT NULL,
                datetime TEXT NOT NULL,
                percentage INTEGER NOT NULL,
                member INTEGER NOT NULL,
                flag INTEGER NOT NULL DEFAULT 0,
                updated_at INTEGER NOT NULL,
                update_items TEXT,
                end_datetime TEXT
            )"
        );
        $this->targetPdo->exec("CREATE INDEX IF NOT EXISTS idx_ranking_ban_open_chat ON ranking_ban(open_chat_id)");
        $this->targetPdo->exec("CREATE INDEX IF NOT EXISTS idx_ranking_ban_datetime ON ranking_ban(datetime)");

        $columnList = 'id, open_chat_id, datetime, percentage, member, flag, updated_at, update_items, end_datetime';

        $targetCount = (int)$this->targetPdo->query("SELECT COUNT(*) FROM ranking_ban")->fetchColumn();

        if ($targetCount === 0) {
            // 初回のみ全件ロード
            $totalCount = (int)$this->sourcePdo->query("SELECT COUNT(*) FROM ranking_ban")->fetchColumn();
            if ($totalCount === 0) {
                return;
            }

            $stmt = $this->sourcePdo->prepare(
                "SELECT {$columnList} FROM ranking_ban ORDER BY id LIMIT ? OFFSET ?"
            );

            $this->processInChunks(
                $stmt,
                [],
                $totalCount,
                self::CHUNK_SIZE,
                function (array $data) {
                    $this->upsertRankingBanRows($data);
                },
            );
            return;
        }

        // 差分同期: 新規行（id 超過分）＋ 復活で閉じられた行（end_datetime が境界以降）
        $maxId = (int)$this->targetPdo->query("SELECT MAX(id) FROM ranking_ban")->fetchColumn();
        $since = $this->targetPdo->query("SELECT MAX(end_datetime) FROM ranking_ban")->fetchColumn()
            ?: '1970-01-01 00:00:00';

        $countStmt = $this->sourcePdo->prepare(
            "SELECT COUNT(*) FROM ranking_ban WHERE id > ? OR end_datetime >= ?"
        );
        $countStmt->execute([$maxId, $since]);
        $totalCount = (int)$countStmt->fetchColumn();

        if ($totalCount === 0) {
            return;
        }

        $stmt = $this->sourcePdo->prepare(
            "SELECT {$columnList} FROM ranking_ban
             WHERE id > ? OR end_datetime >= ?
             ORDER BY id LIMIT ? OFFSET ?"
        );

        $this->processInChunks(
            $stmt,
            [
                1 => [$maxId, PDO::PARAM_INT],
                2 => [$since, PDO::PARAM_STR],
            ],
            $totalCount,
            self::CHUNK_SIZE,
            function (array $data) {
                $this->upsertRankingBanRows($data);
            },
        );
    }

    /**
     * ranking_ban 行の一括 UPSERT（主キー id・全カラム置き換え）。
     * 共通の sqliteUpsert は主キーが openchat_id 前提のためここでは使わない。
     */
    private function upsertRankingBanRows(array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $columns = array_keys($rows[0]);
        $columnCount = count($columns);
        // SQLiteのパラメータ数制限（999）内に収める
        $recordsPerBatch = (int)floor(999 / $columnCount) - 20;

        foreach (array_chunk($rows, $recordsPerBatch) as $chunk) {
            $placeholders = '(' . implode(', ', array_fill(0, $columnCount, '?')) . ')';
            $sql = "INSERT OR REPLACE INTO ranking_ban (" . implode(', ', $columns) . ") VALUES "
                . implode(', ', array_fill(0, count($chunk), $placeholders));

            $params = [];
            foreach ($chunk as $row) {
                foreach ($columns as $column) {
                    $params[] = $row[$column];
                }
            }

            $stmt = $this->targetPdo->prepare($sql);
            $stmt->execute($params);
        }
    }

    private function importOpenChatDeleted(): void
    {
        // ターゲットDBから最終削除日時を取得（差分同期の起点）
        $stmt = $this->targetPdo->query("SELECT MAX(deleted_at) as max_deleted FROM open_chat_deleted");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $maxDeleted = $result['max_deleted'] ?? '1970-01-01 00:00:00';

        // ソースDBから差分レコード数を取得
        $countQuery = "SELECT COUNT(*) FROM open_chat_deleted WHERE deleted_at > ?";
        $countStmt = $this->sourcePdo->prepare($countQuery);
        $countStmt->execute([$maxDeleted]);
        $totalCount = $countStmt->fetchColumn();

        if ($totalCount === 0) {
            return;
        }

        // 差分レコードのみを取得
        $query = "
            SELECT
                id,
                emid,
                deleted_at
            FROM
                open_chat_deleted
            WHERE deleted_at > ?
            ORDER BY id
            LIMIT ? OFFSET ?
        ";

        $stmt = $this->sourcePdo->prepare($query);

        $this->processInChunks(
            $stmt,
            [1 => [$maxDeleted, PDO::PARAM_STR]],
            $totalCount,
            self::CHUNK_SIZE,
            function (array $data) {
                if (!empty($data)) {
                    $this->sqlImporter->import($this->targetPdo, 'open_chat_deleted', $data, self::CHUNK_SIZE);
                }
            },
            'open_chat_deleted: %d / %d 件処理完了'
        );

        // レコード数の整合性を検証し、不一致があれば修正
        $this->verifyAndFixRecordCount(
            'open_chat_deleted',
            'open_chat_deleted',
            'id',
            'id',
            null,
            $this->sourcePdo,
            $this->targetPdo
        );
    }

    /**
     * ソースの全レコードがターゲットに存在するか検証し、不足があれば修正
     *
     * アーカイブ用DBなので、ターゲット側はデータを削除しません。
     * そのため、ターゲット ≧ ソースが正常な状態です。
     * ソースに存在してターゲットに存在しないレコードがあれば、それを挿入します。
     *
     * @param string $sourceTable ソーステーブル名
     * @param string $targetTable ターゲットテーブル名
     * @param string $sourceIdColumn ソースのIDカラム名
     * @param string $targetIdColumn ターゲットのIDカラム名
     * @param callable|null $transformCallback データ変換コールバック (null の場合は変換なし)
     * @param PDO $sourcePdo ソースDB接続 (デフォルトは $this->sourcePdo)
     * @param PDO $targetPdo ターゲットDB接続 (デフォルトは $this->targetPdo)
     * @param string|null $sourceWhereClause ソースのWHERE条件 (オプション)
     */
    private function verifyAndFixRecordCount(
        string $sourceTable,
        string $targetTable,
        string $sourceIdColumn,
        string $targetIdColumn,
        ?callable $transformCallback = null,
        ?PDO $sourcePdo = null,
        ?PDO $targetPdo = null,
        ?string $sourceWhereClause = null
    ): void {
        $sourcePdo = $sourcePdo ?? $this->sourcePdo;
        $targetPdo = $targetPdo ?? $this->targetPdo;

        // ソースとターゲットの全IDを100件ずつ取得して差分を計算
        $missingIds = $this->findMissingIds($sourcePdo, $targetPdo, $sourceTable, $targetTable, $sourceIdColumn, $targetIdColumn, $sourceWhereClause);

        if (empty($missingIds)) {
            // 差分なし（全てのソースレコードがターゲットに存在する）
            return;
        }

        // 不足しているレコードを100件ずつチャンクで取得・挿入
        $this->insertMissingRecords(
            $sourcePdo,
            $targetPdo,
            $sourceTable,
            $targetTable,
            $sourceIdColumn,
            $missingIds,
            $transformCallback
        );
    }

    /**
     * ソースとターゲット間で不足しているIDを検出
     *
     * @return array 不足しているIDの配列
     */
    private function findMissingIds(
        PDO $sourcePdo,
        PDO $targetPdo,
        string $sourceTable,
        string $targetTable,
        string $sourceIdColumn,
        string $targetIdColumn,
        ?string $sourceWhereClause
    ): array {
        // ターゲットの全IDを100件ずつ取得
        $targetIds = $this->fetchAllIdsInChunks($targetPdo, $targetTable, $targetIdColumn);

        // ソースの全IDを100件ずつ取得
        $sourceIds = $this->fetchAllIdsInChunks($sourcePdo, $sourceTable, $sourceIdColumn, $sourceWhereClause);

        // 差分を計算（ソースに存在し、ターゲットに存在しないID）
        return array_diff($sourceIds, $targetIds);
    }

    /**
     * 指定されたテーブルから全IDを100件ずつチャンクで取得
     *
     * @return array IDの配列
     */
    private function fetchAllIdsInChunks(
        PDO $pdo,
        string $tableName,
        string $idColumn,
        ?string $whereClause = null
    ): array {
        $allIds = [];
        $chunkSize = 100;
        $offset = 0;

        // 全体のレコード数を取得
        $countQuery = "SELECT COUNT(*) FROM {$tableName}" . ($whereClause ? " WHERE {$whereClause}" : "");
        $totalCount = $pdo->query($countQuery)->fetchColumn();

        if ($totalCount === 0) {
            return [];
        }

        // 100件ずつ取得
        while ($offset < $totalCount) {
            $query = "SELECT {$idColumn} FROM {$tableName}" .
                ($whereClause ? " WHERE {$whereClause}" : "") .
                " ORDER BY {$idColumn} LIMIT {$chunkSize} OFFSET {$offset}";

            $stmt = $pdo->query($query);
            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $allIds = array_merge($allIds, $ids);
            $offset += $chunkSize;
        }

        return $allIds;
    }

    /**
     * 不足しているレコードを100件ずつチャンクで取得・挿入
     */
    private function insertMissingRecords(
        PDO $sourcePdo,
        PDO $targetPdo,
        string $sourceTable,
        string $targetTable,
        string $sourceIdColumn,
        array $missingIds,
        ?callable $transformCallback
    ): void {
        $chunkSize = 100;

        foreach (array_chunk($missingIds, $chunkSize) as $chunk) {
            // ソースDBから不足しているレコードを取得
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $query = "SELECT * FROM {$sourceTable} WHERE {$sourceIdColumn} IN ({$placeholders})";
            $stmt = $sourcePdo->prepare($query);
            $stmt->execute($chunk);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($records)) {
                continue;
            }

            // データ変換が必要な場合は変換
            if ($transformCallback !== null) {
                $transformedRecords = [];
                foreach ($records as $record) {
                    $transformedRecords[] = $transformCallback($record);
                }
                $records = $transformedRecords;
            }

            // ターゲットDBに挿入
            if ($targetTable === 'openchat_master') {
                // openchat_masterはUPSERTを使用
                $this->sqliteUpsert($targetTable, $records);
            } else {
                // その他のテーブルはINSERT OR IGNOREを使用
                $this->sqlImporter->import($targetPdo, $targetTable, $records, $chunkSize);
            }
        }
    }
}
