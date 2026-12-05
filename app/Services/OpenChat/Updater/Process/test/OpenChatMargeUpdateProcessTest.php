<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/OpenChat/Updater/Process/test/OpenChatMargeUpdateProcessTest.php
 */

declare(strict_types=1);

use App\Models\Repositories\OpenChatDeletePendingRepositoryInterface;
use App\Models\Repositories\UpdateOpenChatRepositoryInterface;
use App\Services\OpenChat\Dto\OpenChatRepositoryDto;
use App\Services\OpenChat\Dto\OpenChatUpdaterDtoFactory;
use App\Services\OpenChat\Updater\OpenChatDeleterInterface;
use App\Services\OpenChat\Updater\Process\OpenChatMargeUpdateProcess;
use PHPUnit\Framework\TestCase;

class OpenChatMargeUpdateProcessTest extends TestCase
{
    public function testFalseEnqueuesPendingWithoutDeleting(): void
    {
        $repoDto = new OpenChatRepositoryDto(123, [
            'emid' => 'emid123', 'name' => 'n', 'description' => 'd', 'img_url' => 'i',
            'member' => 1, 'api_created_at' => null, 'category' => null, 'emblem' => null, 'join_method_type' => 0, 'url' => null,
        ]);

        $pending = $this->createMock(OpenChatDeletePendingRepositoryInterface::class);
        $pending->expects($this->once())->method('add')->with(123);

        $deleter = $this->createMock(OpenChatDeleterInterface::class);
        $deleter->expects($this->never())->method('deleteOpenChat');

        $update = $this->createMock(UpdateOpenChatRepositoryInterface::class);
        $update->expects($this->never())->method('updateOpenChatRecord');

        $process = new OpenChatMargeUpdateProcess(
            $this->createMock(OpenChatUpdaterDtoFactory::class),
            $update,
            $deleter,
            $pending,
        );

        $this->assertFalse($process->mergeUpdateOpenChat($repoDto, false));
    }
}
