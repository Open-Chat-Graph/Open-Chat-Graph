<?php

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Models\Repositories\SyncOpenChatStateRepositoryInterface;
use App\Services\Admin\AdminTool;
use App\Services\Cron\Enum\SyncOpenChatStateType as StateType;
use App\Services\Cron\OcreviewApiDataImporter;
use App\Services\Cron\Utility\BatchScriptLauncher;
use App\Services\Cron\Utility\ClassPreloader;
use App\Services\Cron\Utility\CronUtility;
use Shared\MimimalCmsConfig;

set_time_limit(3600 * 2);

/**
 * 引数なし: 毎時の取り込み（SyncOpenChat の毎時処理の最後に起動される）
 * --resync-master-all-columns: openchat_master を open_chat と全列で照合して取り直す（管理画面 /admin/apidb_resync_master から一度だけ）
 */
const RESYNC_MASTER_ALL_COLUMNS = '--resync-master-all-columns';

(new BatchScriptLauncher)->run(function () use ($argv) {
    MimimalCmsConfig::$urlRoot = '';
    $resyncMasterAllColumns = ($argv[1] ?? '') === RESYNC_MASTER_ALL_COLUMNS;

    // 実行中にデプロイが重なっても新旧クラスが混在しないよう、開始時に全クラスを先読み
    ClassPreloader::preload();

    /**
     * @var SyncOpenChatStateRepositoryInterface $state
     */
    $state = app(SyncOpenChatStateRepositoryInterface::class);

    // 二重実行チェック
    $bgState = $state->getArray(StateType::ocreviewApiDataImportBackground);
    $existingPid = $bgState['pid'] ?? null;

    // 全列照合は実行中の毎時取り込みを止めず、終わるのを待ってから始める（最大1時間）
    if ($resyncMasterAllColumns && $existingPid) {
        for ($i = 0; $i < 360 && posix_getpgid((int)$existingPid) !== false; $i++) {
            sleep(10);
        }

        if (posix_getpgid((int)$existingPid) !== false) {
            AdminTool::sendDiscordNotify('アーカイブ用DB 部屋情報の全列照合: 取り込みプロセスが終わらないため中止しました');
            return;
        }

        $existingPid = null;
    }

    if ($existingPid) {
        // 既存のプロセスが生きているか確認
        if (posix_getpgid((int)$existingPid) !== false) {
            CronUtility::addCronLog("既存のアーカイブ用DBインポートプロセス (PID: {$existingPid}) を強制終了します");
            exec("kill {$existingPid}");
            sleep(1); // プロセスが終了するまで少し待機
            CronUtility::addVerboseCronLog("新しいアーカイブ用DBインポートプロセスを開始します");
        } else {
            // プロセスが死んでいる場合は古い状態をクリア
            CronUtility::addVerboseCronLog("古いアーカイブ用DBインポートプロセス (PID: {$existingPid}) の状態をクリア");
        }
    }

    // PID、開始時刻を記録
    $state->setArray(StateType::ocreviewApiDataImportBackground, [
        'pid' => getmypid(),
        'startTime' => time(),
    ]);

    /**
     * @var OcreviewApiDataImporter $importer
     */
    $importer = app(OcreviewApiDataImporter::class);

    if ($resyncMasterAllColumns) {
        // 取りこぼした部屋情報の一括埋め直し（冪等・何度実行してもよい）
        AdminTool::sendDiscordNotify('アーカイブ用DB 部屋情報の全列照合を開始');
        $syncedCount = $importer->resyncOpenChatMasterAllColumns();

        $state->setArray(StateType::ocreviewApiDataImportBackground, []);

        $message = "アーカイブ用DB 部屋情報の全列照合が完了: {$syncedCount}件を取り直しました";
        CronUtility::addCronLog($message);
        AdminTool::sendDiscordNotify($message);
        return;
    }

    // アーカイブ用データベースにデータをインポート
    $importer->execute();

    // 正常終了：状態をクリア
    $state->setArray(StateType::ocreviewApiDataImportBackground, []);

    CronUtility::addVerboseCronLog('アーカイブ用DBインポートプロセスが正常終了しました');
});
