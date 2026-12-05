<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/RankingBan/test/RankingBanTableUpdaterIncompleteDataTest.php
 */

declare(strict_types=1);

use App\Models\Repositories\RankingPosition\RankingPositionHourRepositoryInterface;
use App\Services\RankingBan\RankingBanTableUpdater;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RankingBanTableUpdaterIncompleteDataTest extends TestCase
{
    public static function totalsProvider(): array
    {
        $prev = ['2026-12-02 19:30:00' => 148600, '2026-12-02 20:30:00' => 148400];
        $now = '2026-12-02 21:30:00';

        return [
            '平常の揺れ' => [$prev + [$now => 148100], false],
            '少しの取得欠け' => [$prev + [$now => 145000], true],
            '大きな取得欠け' => [$prev + [$now => 115000], true],
            '今回の総数がない' => [$prev, true],
            '比較対象がない' => [[$now => 100], false],
        ];
    }

    #[DataProvider('totalsProvider')]
    public function test_isRankingDataIncomplete(array $totals, bool $expected)
    {
        $repository = $this->createStub(RankingPositionHourRepositoryInterface::class);
        $repository->method('getRankingTotalCounts')->willReturn($totals);

        $inst = app(RankingBanTableUpdater::class, [
            'rankingPositionHourRepository' => $repository,
            'time' => new \DateTime('2026-12-02 21:30:00'),
        ]);

        $this->assertSame($expected, $inst->isRankingDataIncomplete());
    }
}
