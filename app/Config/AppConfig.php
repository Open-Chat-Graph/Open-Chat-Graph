<?php

namespace App\Config;

class AppConfig
{
    // サイトのURL（末尾にスラッシュなし）
    static string $siteDomain = 'https://openchat-review.me';

    static string $phpBinary = '/usr/bin/php8.5';

    const SITE_ICON_FILE_PATH = 'assets/icon-192x192.png';

    /**
     * 管理者がコメント・いいね・マイリストを操作するときに comment DB の user_id に入れる固定値。
     * 一般ユーザーの user_id は暗号化クッキー由来の sha3-256（64桁hex）なので衝突しない。
     * 以前は管理 API キーそのものを user_id に入れていたため、公開用 SQLite(sqlapi.db) へ
     * 鍵が生のまま書き出されていた。鍵は user_id として一切保存しない。
     */
    const ADMIN_COMMENT_USER_ID = 'admin';

    /**
     * 言語別のデフォルトOGP画像（トップ等の og:image・動的OGカード生成失敗時のフォールバック）。
     * 画像は SiteOgpImageGenerator で生成してコミットする（再生成: batch/exec/generate_default_ogp.php）
     */
    const DEFAULT_OGP_IMAGE_FILE_PATHS = [
        '' => 'assets/ogp.png',
        '/tw' => 'assets/ogp_tw.png',
        '/th' => 'assets/ogp_th.png',
    ];

    /**
     * 通用口ページ（/admin/disable-ads）専用のOGP画像。
     * 再生成: batch/exec/generate_premium_ogp.php（PremiumOgpImageGenerator）
     */
    const OGP_PREMIUM_IMAGE_FILE_PATH = 'assets/ogp-premium.png';

    /**
     * 現在ロケールのデフォルトOGP画像パスを解決する（未知の urlRoot は日本語版へフォールバック）。
     * og:image メタ（Metadata）とOGカード生成失敗時の送出（OgCardHttpResponder）が同じ解決を共有する。
     */
    public static function defaultOgpImagePath(): string
    {
        return self::DEFAULT_OGP_IMAGE_FILE_PATHS[\Shared\MimimalCmsConfig::$urlRoot]
            ?? self::DEFAULT_OGP_IMAGE_FILE_PATHS[''];
    }

    /** Organization 構造化データの sameAs（公式ブランドの外部プロフィール。エンティティ連携・知識パネル用）。 */
    const BRAND_SAME_AS = [
        'https://x.com/openchat_graph',
        'https://qiita.com/pikachu0203',
    ];

    // Google Tag Manager ID
    static string $gtmId = 'GTM-NTK2GPTF';

    const LINE_APP_URL = 'https://line.me/ti/g2/';
    const LINE_APP_SUFFIX = '?utm_source=openchat-graph&utm_medium=referral&utm_campaign=default';

    const LINE_APP_URL_SP = 'https://liff.line.me/1573545970-LlNdaE20?to=squareCover&id=';
    const LINE_APP_SUFFIX_SP = '&isJoinImmediately=1&utm_source=openchat-graph&utm_medium=referral&utm_campaign=default';

    static string $lineImageUrl = 'https://obs.line-scdn.net/';
    const LINE_IMG_URL_PREVIEW_PATH = '/preview';

    const OPENCHAT_IMG_PREVIEW_PATH = 'preview';
    const OPENCHAT_IMG_PREVIEW_SUFFIX = '_p';

    const LINE_OPEN_URL = [
        '' =>    'https://openchat.line.me/jp/cover/',
        '/tw' => 'https://openchat.line.me/tw/cover/',
        '/th' => 'https://openchat.line.me/th/cover/',
    ];
    const LINE_OPEN_URL_SUFFIX = '?utm_source=openchat-graph&utm_medium=referral&utm_campaign=default';

    static int $listLimitTopRanking = 10;
    static int $tagListLimit = 3;
    const LIST_LIMIT_MY_LIST = 50;
    const LIST_LIMIT_RECENT_COMMENT = 50;
    const LIST_LIMIT_RECENTLY_REGISTERED = 100;
    const LIST_LIMIT_RECOMMEND = 30;

    // データAPI（/database/{username}/query）のユーザー単位レートリミット。
    // この秒数の間に取得できる最大レコード数を超えると 429 を返す。
    const API_RATE_LIMIT_WINDOW_SECONDS = 300;
    const API_RATE_LIMIT_MAX_RECORDS = 1000;

    // 利用者が書いた SQL（/database API・公開 MCP）の実行時間の上限（秒）。
    // 再帰CTEや直積など終わらないクエリはキーワードでは防ぎきれないため、時間で打ち切る。
    // SQLite の実行中でも、上限を過ぎると PHP がプロセスごと終了する（NTS ビルドの hard_timeout。既定 2 秒）。
    const USER_SQL_TIME_LIMIT_SECONDS = 10;

    // 利用者が書いた SQL で拒否するキーワード（前方一致。pragma_database_list 等の関数形も弾く）。
    // 別 DB ファイルへの接続・内部設定・拡張ロード・生ページ読み出しと、CPU をほぼ使わずに巨大な値を
    // 作る関数（巨大な値そのものは USER_SQL_MEMORY_HEADROOM_BYTES のメモリ上限で止まる）。
    const USER_SQL_BLOCKED_KEYWORDS = ['attach', 'pragma', 'load_extension', 'sqlite_dbpage', 'dbstat', 'zeroblob', 'randomblob'];

    // 利用者が書いた SQL の実行中に、プロセスが追加で使えるメモリの上限（UserSqlMemoryLimit）。
    // SQLite のメモリは PHP の memory_limit の外なので、OS の上限（RLIMIT_AS）で抑える
    // （本番の SQLite 3.26 にはメモリ上限 hard_heap_limit が無い）。値を PHP に渡すときは SQLite 3.26 と
    // PDO で値の約 3 倍を使う（stg 実測: 90MB の値で +258MB）。この 1/3〜1/2（85〜128MB）の値だと PHP 自身の
    // 確保が上限で失敗し、エラーも出せずにプロセスが終わる（サーバーの 500 ページ・ログなし・プロセスは作り直される）。
    const USER_SQL_MEMORY_HEADROOM_BYTES = 256 * 1024 * 1024;

    // 利用者が書いた SQL の結果（値の合計）の、1 リクエストあたりの上限（MCP の一括リクエストは合計）。
    // JSON 化で PHP のメモリが尽きない・小さなリクエストで巨大な応答を返させないため。MCP は結果を 2 回
    // JSON にするので、エスケープされる文字（\ や制御文字）だと応答は値の数倍になる（普通の結果は 100 行で数十 KB）。
    const USER_SQL_MAX_RESULT_BYTES = 1024 * 1024;

    // recommend静的キャッシュ(.dat)が保持する「人数降順の裾(member)」の件数。
    // 表示は従来どおり LIST_LIMIT_RECOMMEND 件のまま（mergedElements はコンストラクタで30件キャップ）。
    // 残りは /oc の関連ルームで「メンバー数が近い部屋」を人数レンジで絞り込むための母集団
    // （部屋ごとの MySQL クエリを使わずキャッシュ流用で取りこぼしを防ぐ）。
    const LIST_LIMIT_RECOMMEND_POOL = 300;

    const RECOMMEND_MIN_MEMBER_DIFF_HOUR = 3;
    const RECOMMEND_MIN_MEMBER_DIFF_H24 = 8;
    const RECOMMEND_MIN_MEMBER_DIFF_WEEK = 10;
    // おすすめランキング 母集団下限（増減実績が無い部屋を拾う際の最小メンバー数）。
    const RECOMMEND_MIN_MEMBER_TIER4 = 15;

    const COMMENT_FLAG_LABELS = [
        0 => '復元',
        1 => 'シャドウ削除',
        2 => '通報',
        3 => '完全削除',
        4 => '画像削除',
        5 => '通常削除',
    ];

    const OFFICIAL_EMBLEMS = [
        '' => [
            1 => 'スペシャルオープンチャット',
            2 => '公式認証バッジ',
            3 => 'すべて',
        ],
        '/tw' => [
            1 => 'Special Open Chat',
            2 => '官方認證徽章',
            3 => 'All',
        ],
        '/th' => [
            1 => 'Super OpenChat',
            2 => 'Official Badge',
            3 => 'All',
        ],
    ];

    const OPEN_CHAT_CATEGORY = [
        '' => [
            'ゲーム' => 17,
            'スポーツ' => 16,
            '芸能人・有名人' => 26,
            '同世代' => 7,
            'アニメ・漫画' => 22,
            '金融・ビジネス' => 40,
            '音楽' => 33,
            '地域・暮らし' => 8,
            'ファッション・美容' => 20,
            'イラスト' => 41,
            '研究・学習' => 11,
            '働き方・仕事' => 5,
            '学校・同窓会' => 2,
            '料理・グルメ' => 12,
            '健康' => 23,
            '団体' => 6,
            '妊活・子育て' => 28,
            '乗り物' => 19,
            '写真' => 37,
            '旅行' => 18,
            '動物・ペット' => 27,
            'TV・VOD' => 24,
            '本' => 29,
            '映画・舞台' => 30,
            'すべて' => 0,
        ],
        '/tw' => [
            '流行／美妝' => 20,
            '金融／商業' => 40,
            '美食' => 12,
            '團體／組織' => 6,
            '旅遊' => 18,
            '娛樂' => 42,
            '家庭／親子' => 4,
            '工作' => 44,
            '學習' => 11,
            '遊戲' => 17,
            '興趣' => 14,
            '運動／健身' => 16,
            '寵物' => 27,
            '公司／企業' => 5,
            '心情' => 43,
            '科技' => 34,
            '健康' => 23,
            '學校／校友' => 2,
            '動畫／漫畫' => 22,
            '其他' => 35,
            '全部' => 0,
        ],
        '/th' => [
            'แฟนคลับ' => 10,
            'การศึกษา' => 11,
            'การเงิน & ธุรกิจ' => 40,
            'งานอดิเรก' => 14,
            'ท่องเที่ยว' => 18,
            'เทคโนโลยี' => 34,
            'เกม' => 17,
            'ท้องถิ่น' => 8,
            'สัตว์เลี้ยง' => 27,
            'รถยนต์' => 19,
            'เพลง' => 33,
            'แฟชั่น & บิวตี้' => 20,
            'กีฬา' => 16,
            'อาหาร' => 12,
            'อนิเมะ & การ์ตูน' => 22,
            'ภาพยนตร์' => 30,
            'โรงเรียน' => 2,
            'การถ่ายภาพ' => 37,
            'รายการทีวี' => 24,
            'เด็ก' => 28,
            'อื่นๆ' => 35,
            'ทั้งหมด' => 0,
        ]
    ];

    static bool $isDevlopment = false;
    static bool $isMockEnvironment = false;
    static bool $isStaging = false;
    static bool $disableStaticDataFile = false;
    static bool $verboseCronLog = true;
    static bool $enableCloudflare = false;

    /** GitHubリポジトリ（ログのソースコードリンク用） */
    static string $githubRepo = 'Open-Chat-Graph/Open-Chat-Graph';
    static string $githubBranch = 'main';

    // 重複通報の受付をスキップ（管理者が既に対応している通報をさらに通報されるのを防止）
    static bool $skipDuplicateReport = false;

    /** @var array<string,int> */
    static array $developmentEnvUpdateLimit = [
        'OpenChatHourlyInvitationTicketUpdater' => 10,
        'DailyUpdateCronService' => 10,
        'RankingBanTableUpdater' => 10,
    ];

    const CRON_START_MINUTE = [
        '' =>    30,
        '/tw' => 35,
        '/th' => 40,
    ];

    const CRON_MERGER_HOUR_RANGE_START = [
        '' =>    23,
        '/tw' => 0,
        '/th' => 1,
    ];

    // 毎時処理の途中経過チェックをスキップ
    static bool $skipHandleHalfHourCheck = true;

    const DATE_TIME_ZONE = [
        '' =>   'Asia/Tokyo',
        '/tw' => 'Asia/Taipei',
        '/th' => 'Asia/Bangkok',
    ];

    const ROOT_PATH =   __DIR__ . '/../../';
    const SITEMAP_DIR = __DIR__ . '/../../public/sitemap.xml';
    const TRANSLATION_FILE = __DIR__ . '/../../storage/translation.json';

    /** SQLite ocgraph_sqlapi database path (Japanese only, not multi-language) */
    const SQLITE_OCGRAPH_SQLAPI_DB_PATH = __DIR__ . '/../../storage/ja/SQLite/ocgraph_sqlapi/sqlapi.db';

    /** SQLite schema files */
    const SQLITE_SCHEMA_STATISTICS = __DIR__ . '/../../setup/schema/sqlite/statistics.sql';
    const SQLITE_SCHEMA_RANKING_POSITION = __DIR__ . '/../../setup/schema/sqlite/ranking_position.sql';
    const SQLITE_SCHEMA_SQLAPI = __DIR__ . '/../../setup/schema/sqlite/sqlapi.sql';

    /** @var array<string,string> */
    static array $dbName = [
        '' =>    'ocgraph_ocreview',
        '/tw' => 'ocgraph_ocreviewtw',
        '/th' => 'ocgraph_ocreviewth',
    ];
    /**
     * 削除保留（open_chat_delete_pending）の件数がこの値を超えたら、削除せず保留のままにする。
     * LINE側の仕様変更・障害で404が大量発生しても、全ルームを誤って消さないための安全弁。
     * 通常の削除は1日あたり平均約150件・最大約213件（JA）。
     */
    const OPEN_CHAT_DELETE_PENDING_LIMIT = 1000;

    const RANKING_HOUR_TABLE_NAME = 'statistics_ranking_hour';
    const RANKING_DAY_TABLE_NAME =  'statistics_ranking_hour24';
    const RANKING_WEEK_TABLE_NAME = 'statistics_ranking_week';

    /** @var array<string,string> */
    static array $rankingPositionDbName = [
        '' =>    'ocgraph_ranking',
        '/tw' => 'ocgraph_rankingtw',
        '/th' => 'ocgraph_rankingth',
    ];

    // TODO:多言語対応
    /** @var array<string,string> */
    static array $userLogDbName = [
        '' =>    'ocgraph_userlog',
        '/tw' => 'ocgraph_userlog',
        '/th' => 'ocgraph_userlog',
    ];

    // TODO:多言語対応
    /** @var array<string,string> */
    static array $commentDbName = [
        '' =>    'ocgraph_comment',
        '/tw' => 'ocgraph_commenttw',
        '/th' => 'ocgraph_commentth',
    ];

    const DEFAULT_OPENCHAT_IMG_URL = [
        '0h6tJf0hQsaVt3H0eLAsAWDFheczgHd3wTCTx2eApNKSoefHNVGRdwfgxbdgUMLi8MSngnPFMeNmpbLi8MSngnPFMeNmpbLi8MSngnOA',
        '0h6tJf8QWOaVt3H0eLAsEWDFheczgHd3wTCTx2eApNKSoefHNVGRdwfgxbdgUMLi8MSngnPFMeNmpbLi8MSngnPFMeNmpbLi8MSngnOQ',
        '0h6tJfJfGJaVt3H0eLAsAWDFheczgHd3wTCTx2eApNKSoefHNVGRdwfgxbdgUMLi8MSngnPFMeNmpbLi8MSngnPFMeNmpbLi8MSngnPg',
        '0h6tJfahRYaVt3H0eLAsAWDFheczgHd3wTCTx2eApNKSoefHNVGRdwfgxbdgUMLi8MSngnPFMeNmpbLi8MSngnPFMeNmpbLi8MSngnPQ',
        '0h6tJfzfJQaVt3H0eLAsAWDFheczgHd3wTCTx2eApNKSoefHNVGRdwfgxbdgUMLi8MSngnPFMeNmpbLi8MSngnPFMeNmpbLi8MSngnPw',
    ];
    const DEFAULT_OPENCHAT_IMG_URL_HASH = [
        '2AtTNcODU67',
        '3SXDWf2OXqcY',
        '2pPOKy2ldZWl',
        '3y6jWliwCg1',
        '4DceVI1KwU1k',
    ];
    const ADD_OPEN_CHAT_DEFAULT_OPENCHAT_IMG_URL_HASH = '2AtTNcODU67';
}
