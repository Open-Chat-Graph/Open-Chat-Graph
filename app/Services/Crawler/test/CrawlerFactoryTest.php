<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/Crawler/test/CrawlerFactoryTest.php
 */

use PHPUnit\Framework\TestCase;
use App\Services\Crawler\CrawlerFactory;

class CrawlerFactoryTest extends TestCase
{
    public function testOpenChatApiFromEmidDownloader()
    {
        /**
         * @var CrawlerFactory $crawlerFactory
         */
        $crawlerFactory = app(CrawlerFactory::class);

        // ターゲットのURL
        $url = 'https://openchat.line.me/jp/cover/Qb7N-f2JfvD6eTQinZ_hWFsLFBMKoPpY1WO6_0WFSoss5iufuTTaY5p0FBw';

        // ヘッダー情報を設定
        $headers = [
            "X-Line-Seo-User: xeef6bb40587e35dc62588c6a75759069",
        ];

        $res = $crawlerFactory->createCrawler($url, 'ua', customHeaders: $headers, getCrawler: false);
        var_dump($res);

        $this->assertIsInt(0);
    }
}
