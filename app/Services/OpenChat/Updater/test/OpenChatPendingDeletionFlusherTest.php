<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/OpenChat/Updater/test/OpenChatPendingDeletionFlusherTest.php
 */

declare(strict_types=1);

use App\Config\AppConfig;
use App\Config\SecretsConfig;
use App\Exceptions\InvalidMemberCountException;
use App\Models\Repositories\Log\LogRepositoryInterface;
use App\Models\Repositories\OpenChatDataForUpdaterWithCacheRepositoryInterface;
use App\Models\Repositories\OpenChatDeletePendingRepositoryInterface;
use App\Services\OpenChat\Crawler\OpenChatApiFromEmidDownloader;
use App\Services\OpenChat\Dto\OpenChatDto;
use App\Services\OpenChat\Dto\OpenChatRepositoryDto;
use App\Services\OpenChat\Updater\OpenChatDeleterInterface;
use App\Services\OpenChat\Updater\OpenChatPendingDeletionFlusher;
use PHPUnit\Framework\TestCase;

class OpenChatPendingDeletionFlusherTest extends TestCase
{
    private array $pending = [];
    private array $deleted = [];
    private string $origWebhook;

    protected function setUp(): void
    {
        $this->origWebhook = (string)(SecretsConfig::$discordWebhookUrl ?? '');
        // テストで実際に Discord へ通知しない
        SecretsConfig::$discordWebhookUrl = 'http://127.0.0.1:1/';
        $this->deleted = [];
    }

    protected function tearDown(): void
    {
        SecretsConfig::$discordWebhookUrl = $this->origWebhook;
    }

    private function repoDto(int $id): OpenChatRepositoryDto
    {
        return new OpenChatRepositoryDto($id, [
            'emid' => "emid{$id}", 'name' => 'n', 'description' => 'd', 'img_url' => 'i',
            'member' => 1, 'api_created_at' => null, 'category' => null, 'emblem' => null, 'join_method_type' => 0, 'url' => null,
        ]);
    }

    /**
     * @param int[] $ids
     * @param array<string,mixed> $fetchResults emid => OpenChatDto|false|Throwable
     * @param int[] $missingIds DB に存在しない id
     */
    private function makeFlusher(array $ids, array $fetchResults, array $missingIds = []): OpenChatPendingDeletionFlusher
    {
        $this->pending = $ids;

        $pendingRepo = $this->createMock(OpenChatDeletePendingRepositoryInterface::class);
        $pendingRepo->method('count')->willReturnCallback(fn() => count($this->pending));
        $pendingRepo->method('getAll')->willReturnCallback(fn() => $this->pending);
        $pendingRepo->method('remove')->willReturnCallback(function (int $id) {
            $this->pending = array_values(array_diff($this->pending, [$id]));
        });

        $ocRepo = $this->createMock(OpenChatDataForUpdaterWithCacheRepositoryInterface::class);
        $ocRepo->method('getOpenChatDataById')->willReturnCallback(
            fn(int $id) => in_array($id, $missingIds, true) ? false : $this->repoDto($id)
        );

        $downloader = $this->createMock(OpenChatApiFromEmidDownloader::class);
        $downloader->method('fetchOpenChatDto')->willReturnCallback(function (string $emid) use ($fetchResults) {
            $r = $fetchResults[$emid];
            if ($r instanceof \Throwable) throw $r;
            return $r;
        });

        $deleter = $this->createMock(OpenChatDeleterInterface::class);
        $deleter->method('deleteOpenChat')->willReturnCallback(function (OpenChatRepositoryDto $dto) {
            $this->deleted[] = $dto->open_chat_id;
        });

        return new OpenChatPendingDeletionFlusher(
            $pendingRepo,
            $ocRepo,
            $downloader,
            $deleter,
            $this->createMock(LogRepositoryInterface::class),
        );
    }

    public function testUnderThresholdDeletesGoneAndDropsAlive(): void
    {
        $flusher = $this->makeFlusher(
            [1, 2, 3, 4, 5],
            [
                'emid1' => false,
                'emid2' => new OpenChatDto(),
                'emid3' => new InvalidMemberCountException('bad'),
                'emid5' => false,
            ],
            [4]
        );

        $flusher->flush();

        $this->assertSame([1, 3, 5], $this->deleted);
        $this->assertSame([], $this->pending);
    }

    public function testOverThresholdHoldsAndDeletesNothing(): void
    {
        $ids = range(1, AppConfig::OPEN_CHAT_DELETE_PENDING_LIMIT + 1);
        $results = [];
        foreach ($ids as $id) $results["emid{$id}"] = false;

        $this->makeFlusher($ids, $results)->flush();

        $this->assertSame([], $this->deleted);
        $this->assertCount(count($ids), $this->pending);
    }

    public function testForceBypassesThreshold(): void
    {
        $ids = range(1, AppConfig::OPEN_CHAT_DELETE_PENDING_LIMIT + 1);
        $results = [];
        foreach ($ids as $id) $results["emid{$id}"] = false;

        $this->makeFlusher($ids, $results)->flush(true);

        $this->assertCount(count($ids), $this->deleted);
        $this->assertSame([], $this->pending);
    }

    public function testRuntimeExceptionKeepsPending(): void
    {
        $this->makeFlusher(
            [1, 2],
            ['emid1' => new \RuntimeException('network'), 'emid2' => false]
        )->flush();

        $this->assertSame([2], $this->deleted);
        $this->assertSame([1], $this->pending);
    }

    public function testEmptyPendingDoesNothing(): void
    {
        $this->makeFlusher([], [])->flush();
        $this->assertSame([], $this->deleted);
    }
}
