<?php

namespace App\Services\Crawler\Config;

use Shared\MimimalCmsConfig;

class OpenChatCrawlerConfig implements OpenChatCrawlerConfigInterface
{
    protected const LINE_INTERNAL_URL = 'https://line.me/ti/g2/';

    /** robots.txt の User-agent で照合するボット名 */
    public const BOT_NAME = 'OpenChatStatsbot';

    /** OpenChatStatsbot 名義のUA（正本）。クローラー本体のほか、OGP画像のアイコン取得も同一名義で使う */
    public const USER_AGENT = 'Mozilla/5.0 (Linux; Android 11; Pixel 5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/111.0.0.0 Mobile Safari/537.36 (compatible; ' . self::BOT_NAME . '; +https://github.com/Open-Chat-Graph/Open-Chat-Graph)';

    /** openchat.line.me で実際に取得するパス（robots.txt で拒否されていないか確認する対象。下の generate*Url と対） */
    public const LINE_CRAWL_PATHS = [
        '/jp/cover/',
        '/tw/cover/',
        '/th/cover/',
        '/api/category/',
    ];

    /** カバーページ URL のロケール（MimimalCmsConfig::$urlRoot → パス） */
    public const COVER_PAGE_LOCALE = [
        '' => 'jp',
        '/tw' => 'tw',
        '/th' => 'th',
    ];

    public const LINE_URL_MATCH_PATTERN = [
        '' =>    '{(?<=https:\/\/openchat\.line\.me\/jp\/cover\/).+?(?=\?|$)}',
        '/tw' => '{(?<=https:\/\/openchat\.line\.me\/tw\/cover\/).+?(?=\?|$)}',
        '/th' => '{(?<=https:\/\/openchat\.line\.me\/th\/cover\/).+?(?=\?|$)}',
    ];
    protected const LINE_IMG_URL = 'https://obs.line-scdn.net/';
    protected const LINE_IMG_PREVIEW_PATH = '/preview';
    protected const IMG_MIME_TYPE = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];

    protected const LINE_INTERNAL_URL_MATCH_PATTERN = '{(?<=https:\/\/line\.me\/ti\/g2\/).+?(?=\?|$)}';
    protected const DOM_CLASS_NAME = '.MdMN04Txt';
    protected const DOM_CLASS_MEMBER = '.MdMN05Txt';
    protected const DOM_CLASS_DESCRIPTION = '.MdMN06Desc';
    protected const DOM_CLASS_IMG = '.mdMN01Img';
    protected const STORE_IMG_QUALITY = 50;

    protected const OPEN_CHAT_API_OC_DATA_FROM_EMID_DOWNLOADER_HEADER =
    [
        '' =>    [
            "x-line-seo-user: xc5c0f67600885ce88324a52e74ff6923",
        ],
        '/tw' => [
            "x-lal: tw",
            "x-line-seo-user: xc5c0f67600885ce88324a52e74ff6923",
        ],
        '/th' => [
            "x-lal: th",
            "x-line-seo-user: xc5c0f67600885ce88324a52e74ff6923",
        ],
    ];

    public function getLineInternalUrl(): string
    {
        return self::LINE_INTERNAL_URL;
    }

    public function getUserAgent(): string
    {
        return self::USER_AGENT;
    }

    public function getLineUrlMatchPattern(): array
    {
        return self::LINE_URL_MATCH_PATTERN;
    }

    public function getLineImgUrl(): string
    {
        return self::LINE_IMG_URL;
    }

    public function getLineImgPreviewPath(): string
    {
        return self::LINE_IMG_PREVIEW_PATH;
    }

    public function getImgMimeType(): array
    {
        return self::IMG_MIME_TYPE;
    }

    public function getLineInternalUrlMatchPattern(): string
    {
        return self::LINE_INTERNAL_URL_MATCH_PATTERN;
    }

    public function getDomClassName(): string
    {
        return self::DOM_CLASS_NAME;
    }

    public function getDomClassMember(): string
    {
        return self::DOM_CLASS_MEMBER;
    }

    public function getDomClassDescription(): string
    {
        return self::DOM_CLASS_DESCRIPTION;
    }

    public function getDomClassImg(): string
    {
        return self::DOM_CLASS_IMG;
    }

    public function getStoreImgQuality(): int
    {
        return self::STORE_IMG_QUALITY;
    }

    /** ルームのカバーページ（2026-12 に /api/square/{emid} が廃止されたため、ここに埋め込まれたデータから取る） */
    public function generateOpenChatApiOcDataFromEmidUrl(string $emid): string
    {
        $locale = self::COVER_PAGE_LOCALE[MimimalCmsConfig::$urlRoot] ?? 'jp';
        return "https://openchat.line.me/{$locale}/cover/{$emid}";
    }

    public function generateOpenChatApiRankingDataUrl(string $category, string $ct): string
    {
        return "https://openchat.line.me/api/category/{$category}?sort=RANKING&limit=40&ct={$ct}";
    }

    public function generateOpenChatApiRisingDataUrl(string $category, string $ct): string
    {
        return "https://openchat.line.me/api/category/{$category}?sort=RISING&limit=40&ct={$ct}";
    }

    public function getOpenChatApiOcDataFromEmidDownloaderHeader(): array
    {
        return self::OPEN_CHAT_API_OC_DATA_FROM_EMID_DOWNLOADER_HEADER;
    }
}
