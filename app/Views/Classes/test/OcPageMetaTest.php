<?php

declare(strict_types=1);

use App\Views\Meta\OcPageMeta;
use PHPUnit\Framework\TestCase;
use Shared\MimimalCmsConfig;

class OcPageMetaTest extends TestCase
{
    private string $origUrlRoot = '';

    protected function setUp(): void
    {
        $this->origUrlRoot = MimimalCmsConfig::$urlRoot;
        MimimalCmsConfig::$urlRoot = '';
    }

    protected function tearDown(): void
    {
        MimimalCmsConfig::$urlRoot = $this->origUrlRoot;
    }

    public function testJaTitleIncludesLineOpenChatAndMemberCount(): void
    {
        $meta = (new OcPageMeta())->generateMetadata(1, [
            'name' => '福岡市雑談ルーム',
            'description' => '福岡のグルメや地域情報を話す部屋です。',
            'member' => 1234,
        ]);

        $this->assertStringContainsString('福岡市雑談ルーム（1,234人）｜LINEオープンチャット｜', $meta->title);
        $this->assertStringContainsString('LINEオープンチャット「福岡市雑談ルーム」（メンバー1,234人）', $meta->description);
        $this->assertStringContainsString('福岡のグルメや地域情報を話す部屋です。', $meta->description);
    }

    public function testJaTitleDoesNotDuplicateOpenChatWordWhenAlreadyInRoomName(): void
    {
        $meta = (new OcPageMeta())->generateMetadata(2, [
            'name' => 'スプラ3攻略オープンチャット',
            'description' => '初心者歓迎',
            'member' => 500,
        ]);

        $this->assertStringContainsString('スプラ3攻略オープンチャット（500人）｜オプチャグラフ', $meta->title);
        $this->assertStringNotContainsString('LINEオープンチャット｜オプチャグラフ', $meta->title);
    }

    public function testJaUpgradesLegacyNarrativeWithoutLineKeyword(): void
    {
        $legacyNarrative = [
            'meta_description' => 'テスト部屋 の統計・メンバー数推移。現在 300 人、過去 30 日 +5.0%。',
        ];
        $meta = (new OcPageMeta())->generateMetadata(3, [
            'name' => 'テスト部屋',
            'description' => '楽しく話しましょう',
            'member' => 300,
        ], $legacyNarrative);

        $this->assertStringStartsWith('LINEオープンチャット「テスト部屋」', $meta->description);
    }

    public function testJaUsesUpdatedNarrativeStartingWithLine(): void
    {
        $modernNarrative = [
            'meta_description' => 'LINEオープンチャット「テスト部屋」の人数推移・紹介。現在 300 人、過去 30 日 +5.0%。楽しく話しましょう',
        ];
        $meta = (new OcPageMeta())->generateMetadata(4, [
            'name' => 'テスト部屋',
            'description' => '楽しく話しましょう',
            'member' => 300,
        ], $modernNarrative);

        $this->assertSame($modernNarrative['meta_description'], $meta->description);
    }

    public function testTwAndThFormatting(): void
    {
        MimimalCmsConfig::$urlRoot = '/tw';
        $twMeta = (new OcPageMeta())->generateMetadata(10, [
            'name' => '台中美食交流',
            'description' => '分享台中好吃餐廳',
            'member' => 2500,
        ]);
        $this->assertStringContainsString('台中美食交流（2,500人）｜', $twMeta->title);
        $this->assertStringStartsWith('LINE社群「台中美食交流」（目前 2,500 人）', $twMeta->description);

        MimimalCmsConfig::$urlRoot = '/th';
        $thMeta = (new OcPageMeta())->generateMetadata(11, [
            'name' => 'คุยเรื่องหุ้น',
            'description' => 'แลกเปลี่ยนความรู้',
            'member' => 890,
        ]);
        $this->assertStringContainsString('คุยเรื่องหุ้น (890 คน)｜', $thMeta->title);
        $this->assertStringStartsWith('LINE OpenChat &quot;คุยเรื่องหุ้น&quot; (สมาชิก 890 คน)', $thMeta->description);
    }
}
