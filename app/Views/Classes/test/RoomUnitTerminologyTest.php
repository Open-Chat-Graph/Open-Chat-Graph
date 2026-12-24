<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Views/Classes/test/RoomUnitTerminologyTest.php
 */

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * リポジトリ規約（AGENTS.md 不変条件 #6）:
 * オープンチャットの単位・呼称として「室」（N室・万室・全室・一室 等）を使用禁止とし、
 * 原則「ルーム」または平易な地の文での「部屋」に統一されていることを検査する。
 */
class RoomUnitTerminologyTest extends TestCase
{
    /**
     * オープンチャットの件数単位・呼称としての「室」を検出する正規表現。
     * （「入室」「美容室」「教室」「相談室」等の一般語は対象外）
     */
    private const FORBIDDEN_ROOM_UNIT_PATTERN =
        '/(?:[0-9０-９]|%[sd]|\}|\'|\"|万|千|百|十|数|何|全|各|一|単発|未生成|未掲載|新規|小規模|中規模|大規模|巨大|暴騰|伸び|無し)\s*室/u';

    public function testPatternDetectsForbiddenUnitsAndAllowsNormalWords(): void
    {
        $unit = '室';
        $forbiddenSamples = [
            "1,238{$unit}",
            "約26万{$unit}",
            "%s{$unit}",
            "number_format(\$n) . '{$unit}）'",
            "全{$unit}",
            "目的に合う一{$unit}が",
            "新規{$unit}",
            "未掲載{$unit}",
        ];
        foreach ($forbiddenSamples as $sample) {
            $this->assertMatchesRegularExpression(
                self::FORBIDDEN_ROOM_UNIT_PATTERN,
                $sample,
                "禁止表記が検出されるべき: {$sample}"
            );
        }

        $allowedSamples = [
            '入室確認ページ',
            '入室ボタン',
            '美容室に関する話題のルーム',
            '暗殺教室',
            '恋愛相談室',
            '1,238ルーム',
            '約26万ルーム',
            '目的に合う部屋がきっと見つかります',
        ];
        foreach ($allowedSamples as $sample) {
            $this->assertDoesNotMatchRegularExpression(
                self::FORBIDDEN_ROOM_UNIT_PATTERN,
                $sample,
                "一般語や正規表記が誤検出されないこと: {$sample}"
            );
        }
    }

    public function testCodebaseDoesNotUseShitsuAsRoomUnit(): void
    {
        $root = dirname(__DIR__, 4);

        $scanDirs = [
            $root . '/app/Controllers',
            $root . '/app/Views',
            $root . '/app/Services/Api',
            $root . '/app/Services/Narrative',
            $root . '/app/Services/OgImage',
            $root . '/frontend/oc-app/src',
            $root . '/frontend/ranking/src',
            $root . '/frontend/all-room-stats/src',
        ];

        $scanFiles = [
            $root . '/public/llms.txt',
            $root . '/API_README.md',
            $root . '/README.md',
        ];

        $violations = [];

        foreach ($scanDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                /** @var SplFileInfo $file */
                if (!$file->isFile()) {
                    continue;
                }
                $path = $file->getPathname();
                if (str_contains($path, '/test/') || !preg_match('/\.(php|ts|tsx|js|jsx|md|txt)$/', $path)) {
                    continue;
                }
                $this->collectViolations($path, (string)file_get_contents($path), $root, $violations);
            }
        }

        foreach ($scanFiles as $path) {
            if (is_file($path)) {
                $this->collectViolations($path, (string)file_get_contents($path), $root, $violations);
            }
        }

        // ja.json のタグ紹介文（descriptions）も検査
        $jaJsonPath = $root . '/app/Services/Recommend/TagDefinition/data/ja.json';
        $jaData = json_decode((string)file_get_contents($jaJsonPath), true);
        $this->assertIsArray($jaData);
        foreach (($jaData['descriptions'] ?? []) as $tag => $desc) {
            if (preg_match(self::FORBIDDEN_ROOM_UNIT_PATTERN, (string)$desc, $m)) {
                $violations[] = "ja.json descriptions[{$tag}]: matched '{$m[0]}'";
            }
        }

        $this->assertSame(
            [],
            $violations,
            "オープンチャットの単位に「室」が使われています（「ルーム」または「部屋」を使用してください）:\n" . implode("\n", $violations)
        );
    }

    /**
     * @param string[] $violations
     */
    private function collectViolations(string $path, string $contents, string $root, array &$violations): void
    {
        $rel = ltrim(substr($path, strlen($root)), '/');
        foreach (explode("\n", $contents) as $idx => $line) {
            if (preg_match(self::FORBIDDEN_ROOM_UNIT_PATTERN, $line, $m)) {
                $lineNo = $idx + 1;
                $violations[] = "{$rel}:{$lineNo}: matched '{$m[0]}' in " . trim($line);
            }
        }
    }
}
