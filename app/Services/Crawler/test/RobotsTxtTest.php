<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/Crawler/test/RobotsTxtTest.php
 */

declare(strict_types=1);

use App\Services\Crawler\RobotsTxt;
use PHPUnit\Framework\TestCase;

class RobotsTxtTest extends TestCase
{
    private const BOT = 'OpenChatStatsbot';
    private const PATH = '/api/square/abc?limit=1';

    private function allowed(string $robots, string $path = self::PATH): bool
    {
        return RobotsTxt::isAllowed($robots, self::BOT, $path);
    }

    public function testCurrentLineRobotsIsAllowed()
    {
        // 2026-12 時点の実際の内容（User-Agent の A が大文字）
        $robots = "User-Agent: *\nAllow: /\n\nSitemap: https://openchat.line.me/sitemap_index.xml\n";
        $this->assertTrue($this->allowed($robots));
    }

    public function testFieldNamesAreCaseInsensitive()
    {
        $this->assertFalse($this->allowed("user-agent: *\ndisallow: /\n"));
        $this->assertFalse($this->allowed("USER-AGENT: *\r\nDISALLOW: / # all\r\n"));
        $this->assertFalse($this->allowed("User-agent: openchatstatsbot\nDisallow: /api/\n"));
    }

    public function testEmptyOrNoMatchingGroupIsAllowed()
    {
        $this->assertTrue($this->allowed(''));
        $this->assertTrue($this->allowed("User-agent: Googlebot\nDisallow: /\n"));
        $this->assertTrue($this->allowed("User-agent: *\nDisallow:\n"));
    }

    public function testDisallowAllIsDenied()
    {
        $this->assertFalse($this->allowed("User-agent: *\nDisallow: /\n"));
    }

    public function testPathRules()
    {
        $robots = "User-agent: *\nDisallow: /api/\n";
        $this->assertFalse($this->allowed($robots, '/api/category/0?sort=RANKING'));
        $this->assertTrue($this->allowed($robots, '/jp/cover/abc'));
    }

    public function testLongestMatchAndAllowWinsTie()
    {
        $robots = "User-agent: *\nDisallow: /api/\nAllow: /api/square/\n";
        $this->assertTrue($this->allowed($robots, '/api/square/abc'));
        $this->assertFalse($this->allowed($robots, '/api/category/0'));

        $this->assertTrue($this->allowed("User-agent: *\nDisallow: /\nAllow: /\n"));
    }

    public function testWildcardAndEndAnchor()
    {
        $this->assertFalse($this->allowed("User-agent: *\nDisallow: /*?limit=\n"));
        $this->assertTrue($this->allowed("User-agent: *\nDisallow: /api/square/$\n"));
        $this->assertFalse($this->allowed("User-agent: *\nDisallow: /api/square/$\n", '/api/square/'));
    }

    public function testSpecificBotGroupTakesPrecedenceOverWildcard()
    {
        $robots = "User-agent: *\nDisallow: /\n\nUser-agent: OpenChatStatsbot\nAllow: /\n";
        $this->assertTrue($this->allowed($robots));

        $robots = "User-agent: *\nAllow: /\n\nUser-agent: OpenChatStatsbot\nDisallow: /\n";
        $this->assertFalse($this->allowed($robots));
    }

    public function testGroupedUserAgentsShareRules()
    {
        $this->assertFalse($this->allowed("User-agent: Googlebot\nUser-agent: *\nDisallow: /\n"));
        $this->assertTrue($this->allowed("User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n"));
    }
}
