<?php

declare(strict_types=1);

namespace App\Services\OpenChat\Crawler;

use App\Services\Crawler\CrawlerFactory;
use App\Services\Crawler\Config\OpenChatCrawlerConfigInterface;
use App\Services\OpenChat\Dto\OpenChatApiFromEmidDtoFactory;
use App\Services\OpenChat\Dto\OpenChatDto;
use Shared\MimimalCmsConfig;

class OpenChatApiFromEmidDownloader
{
    function __construct(
        private CrawlerFactory $crawlerFactory,
        private OpenChatApiFromEmidDtoFactory $openChatApiFromEmidDtoFactory,
        private OpenChatCrawlerConfigInterface $config,
        private LineCoverPageParser $coverPageParser,
    ) {
    }

    /**
     * ルームのカバーページを取得してルーム情報を取り出す。
     * （LINE が 2026-12 に /api/square/{emid} を廃止したため、カバーページに埋め込まれたデータから取る）
     *
     * @return array|false 取得したオープンチャット。404/400（ルームが存在しない）の場合は false
     *
     * @throws \RuntimeException 通信エラー、またはページの構造が想定と違う場合（削除扱いにはしない）
     */
    private function fetchFromEmid(string $emid): array|false
    {
        $url = $this->config->generateOpenChatApiOcDataFromEmidUrl($emid);
        $headers = $this->config->getOpenChatApiOcDataFromEmidDownloaderHeader()[MimimalCmsConfig::$urlRoot];
        $ua = $this->config->getUserAgent();

        $response = $this->crawlerFactory->createCrawler($url, $ua, customHeaders: $headers, getCrawler: false);

        if ($response === false) {
            return false;
        }

        return $this->coverPageParser->parse((string)$response, $emid);
    }

    /**
     *@throws \RuntimeException
     */
    function fetchOpenChatDto(string $emid): OpenChatDto|false
    {
        $data = $this->fetchFromEmid($emid);
        if (!$data) {
            return false;
        }

        return $this->openChatApiFromEmidDtoFactory->validateAndMapToOpenChatApiFromEmidDto($data);
    }
}
