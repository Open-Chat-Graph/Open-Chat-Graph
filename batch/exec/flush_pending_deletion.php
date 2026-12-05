<?php

/**
 * 削除保留（open_chat_delete_pending）を処理する。
 *
 * 使い方: php batch/exec/flush_pending_deletion.php [urlRoot] [--force]
 *   urlRoot: '' (JA, 省略可) / '/tw' / '/th'
 *   --force: 件数が上限を超えていても削除する（正当な削除だと確認できた場合のみ）
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use App\Config\AppConfig;
use App\Models\Repositories\OpenChatDeletePendingRepositoryInterface;
use App\ServiceProvider\ApiOpenChatDeleterServiceProvider;
use App\Services\Cron\Utility\BatchScriptLauncher;
use App\Services\OpenChat\Updater\OpenChatPendingDeletionFlusher;
use Shared\MimimalCmsConfig;

set_time_limit(3600 * 2);

(new BatchScriptLauncher)->run(function () use ($argv) {
    $args = array_values(array_filter(array_slice($argv, 1), fn($a) => $a !== '--force'));
    $force = in_array('--force', $argv, true);

    $urlRoot = $args[0] ?? '';
    if (!array_key_exists($urlRoot, AppConfig::$dbName)) {
        echo "Invalid urlRoot: {$urlRoot} (use '', '/tw' or '/th')\n";
        exit(1);
    }
    MimimalCmsConfig::$urlRoot = $urlRoot;

    if (!MimimalCmsConfig::$urlRoot) {
        app(ApiOpenChatDeleterServiceProvider::class)->register();
    }

    $repo = app(OpenChatDeletePendingRepositoryInterface::class);
    $before = $repo->count();
    echo "locale=" . ($urlRoot ?: '/ja') . " pending(before)={$before} force=" . ($force ? 'yes' : 'no') . "\n";

    app(OpenChatPendingDeletionFlusher::class)->flush($force);

    echo "pending(after)=" . $repo->count() . "\n";
});
