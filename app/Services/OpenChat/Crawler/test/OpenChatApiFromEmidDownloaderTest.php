<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/OpenChat/Crawler/test/OpenChatApiFromEmidDownloaderTest.php
 */

use PHPUnit\Framework\TestCase;
use App\Services\OpenChat\Crawler\OpenChatApiFromEmidDownloader;

class OpenChatApiFromEmidDownloaderTest extends TestCase
{
    /** 実在するルーム（LINE のカバーページから取得する。ネットワークに接続する） */
    public function testOpenChatApiFromEmidDownloader()
    {
        /**
         * @var OpenChatApiFromEmidDownloader $openChatApiOcDataFromEmidDownloader
         */
        $openChatApiOcDataFromEmidDownloader = app(OpenChatApiFromEmidDownloader::class);

        $emid = "Qb7N-f2JfvD6eTQinZ_hWFsLFBMKoPpY1WO6_0WFSoss5iufuTTaY5p0FBw";

        $res = $openChatApiOcDataFromEmidDownloader->fetchOpenChatDto($emid);
        var_dump($res);

        $this->assertIsObject($res);
        $this->assertSame($emid, $res->emid);
        $this->assertNotEmpty($res->invitationTicket);
    }

    /** 存在しないルームは false（削除扱い） */
    public function testNotFound()
    {
        /**
         * @var OpenChatApiFromEmidDownloader $openChatApiOcDataFromEmidDownloader
         */
        $openChatApiOcDataFromEmidDownloader = app(OpenChatApiFromEmidDownloader::class);

        $res = $openChatApiOcDataFromEmidDownloader->fetchOpenChatDto(str_repeat('A', 59));

        $this->assertFalse($res);
    }
}
