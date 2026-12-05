<?php

declare(strict_types=1);

namespace App\Services\OpenChat\Updater\Process;

use App\Services\OpenChat\Dto\OpenChatUpdaterDtoFactory;
use App\Models\Repositories\OpenChatDeletePendingRepositoryInterface;
use App\Models\Repositories\UpdateOpenChatRepositoryInterface;
use App\Services\OpenChat\Dto\OpenChatDto;
use App\Services\OpenChat\Dto\OpenChatRepositoryDto;
use App\Services\OpenChat\Dto\OpenChatUpdaterDto;
use App\Services\OpenChat\Updater\OpenChatDeleterInterface;
use App\Services\OpenChat\Utility\OpenChatServicesUtility;

class OpenChatMargeUpdateProcess
{
    function __construct(
        private OpenChatUpdaterDtoFactory $openChatUpdaterDtoFactory,
        private UpdateOpenChatRepositoryInterface $updateRepository,
        private OpenChatDeleterInterface $openChatDeleter,
        private OpenChatDeletePendingRepositoryInterface $deletePendingRepository,
    ) {
    }

    function mergeUpdateOpenChat(OpenChatRepositoryDto $repoDto, OpenChatDto|false $ocDto, bool $updateMember = true): OpenChatUpdaterDto|false
    {
        if ($ocDto === false) {
            // 即時削除せず削除保留に積む（件数ガード付きで OpenChatPendingDeletionFlusher がまとめて削除する）
            $this->deletePendingRepository->add($repoDto->open_chat_id);
            return false;
        }

        // 運営者による収集オプトアウト（ハッシュタグ）は即時削除
        if (OpenChatServicesUtility::containsHashtagNolog($ocDto)) {
            $this->openChatDeleter->deleteOpenChat($repoDto);
            return false;
        }

        $updaterDto = $this->openChatUpdaterDtoFactory->mapToDto($repoDto, $ocDto, $updateMember);
        $this->updateRepository->updateOpenChatRecord($updaterDto);

        return $updaterDto;
    }
}
