<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Helpers/test/isLineSiteRobotsAllowedTest.php
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class isLineSiteRobotsAllowedTest extends TestCase
{
    public function testCurrentLineRobotsIsAllowed()
    {
        // 2026-12 時点の実際の内容（User-Agent が大文字A）
        $robots = "User-Agent: *\nAllow: /\n\nSitemap: https://openchat.line.me/sitemap_index.xml\n";
        $this->assertTrue(isLineSiteRobotsAllowed($robots));
    }

    public function testOldFormatIsAllowed()
    {
        $this->assertTrue(isLineSiteRobotsAllowed("User-agent: *\nAllow: /\n"));
        $this->assertTrue(isLineSiteRobotsAllowed("user-agent:*\r\nDisallow:\r\n"));
    }

    public function testPartialDisallowIsAllowed()
    {
        $this->assertTrue(isLineSiteRobotsAllowed("User-agent: *\nDisallow: /admin/\n"));
    }

    public function testDisallowAllIsDenied()
    {
        $this->assertFalse(isLineSiteRobotsAllowed("User-agent: *\nDisallow: /\n"));
        $this->assertFalse(isLineSiteRobotsAllowed("USER-AGENT: *\nDISALLOW: / # all\n"));
    }

    public function testNoWildcardGroupIsDenied()
    {
        $this->assertFalse(isLineSiteRobotsAllowed("User-agent: Googlebot\nAllow: /\n"));
        $this->assertFalse(isLineSiteRobotsAllowed(''));
        $this->assertFalse(isLineSiteRobotsAllowed('<html>error</html>'));
    }

    public function testDisallowForOtherAgentOnlyIsAllowed()
    {
        $robots = "User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
        $this->assertTrue(isLineSiteRobotsAllowed($robots));
    }

    public function testGroupedUserAgentsShareRules()
    {
        $robots = "User-agent: Googlebot\nUser-agent: *\nDisallow: /\n";
        $this->assertFalse(isLineSiteRobotsAllowed($robots));
    }
}
