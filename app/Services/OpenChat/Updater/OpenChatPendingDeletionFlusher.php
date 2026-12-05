<?php

declare(strict_types=1);

namespace App\Services\OpenChat\Updater;

use App\Config\AppConfig;
use App\Exceptions\InvalidMemberCountException;
use App\Models\Repositories\Log\LogRepositoryInterface;
use App\Models\Repositories\OpenChatDataForUpdaterWithCacheRepositoryInterface;
use App\Models\Repositories\OpenChatDeletePendingRepositoryInterface;
use App\Services\Admin\AdminTool;
use App\Services\Cron\Utility\CronUtility;
use App\Services\OpenChat\Crawler\OpenChatApiFromEmidDownloader;
use Shared\MimimalCmsConfig;

/**
 * 削除保留（open_chat_delete_pending）をまとめて処理する。
 * 件数が閾値を超えていたら系統的な障害とみなし、何も削除しない。
 */
class OpenChatPendingDeletionFlusher
{
    function __construct(
        private OpenChatDeletePendingRepositoryInterface $pendingRepository,
        private OpenChatDataForUpdaterWithCacheRepositoryInterface $openChatRepository,
        private OpenChatApiFromEmidDownloader $downloader,
        private OpenChatDeleterInterface $deleter,
        private LogRepositoryInterface $logRepository,
    ) {
    }

    function flush(bool $force = false): void
    {
        $count = $this->pendingRepository->count();
        if ($count === 0) {
            return;
        }

        $limit = AppConfig::OPEN_CHAT_DELETE_PENDING_LIMIT;
        if ($count > $limit && !$force) {
            $locale = MimimalCmsConfig::$urlRoot ?: '/ja';
            CronUtility::addCronLog("【警告】削除保留が{$count}件で上限{$limit}件を超えたため、削除せず保留のままにしました（{$locale}）");
            AdminTool::sendDiscordNotify(
                "オープンチャット削除保留が{$count}件（上限{$limit}件）に達したため削除を保留しました（{$locale}）。"
                    . "LINE側の仕様変更や障害の可能性があるので調査してください。正当な削除なら "
                    . "`php batch/exec/flush_pending_deletion.php \"" . MimimalCmsConfig::$urlRoot . "\" --force` で実行できます。"
            );
            return;
        }

        $deleted = 0;
        $alive = 0;
        $kept = 0;

        foreach ($this->pendingRepository->getAll() as $id) {
            $repoDto = $this->openChatRepository->getOpenChatDataById($id);
            if ($repoDto === false) {
                $this->pendingRepository->remove($id);
                continue;
            }

            try {
                $ocDto = $this->downloader->fetchOpenChatDto($repoDto->emid);
            } catch (InvalidMemberCountException $e) {
                $this->logRepository->logUpdateOpenChatError($id, $e->getMessage());
                $ocDto = false;
            } catch (\RuntimeException $e) {
                $this->logRepository->logUpdateOpenChatError($id, $e->getMessage());
                $kept++;
                continue;
            }

            if ($ocDto === false) {
                $this->deleter->deleteOpenChat($repoDto);
                $deleted++;
            } else {
                $alive++;
            }

            $this->pendingRepository->remove($id);
        }

        CronUtility::addCronLog("削除保留の処理完了: 削除確定 {$deleted}件 / 生存 {$alive}件 / 保留 {$kept}件");
    }
}
