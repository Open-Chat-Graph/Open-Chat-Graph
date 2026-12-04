<?php

declare(strict_types=1);

namespace App\Services\Crawler;

/**
 * robots.txt を構文どおりに解釈して、あるボットがあるパスを取得してよいか判定する（RFC 9309）
 *
 * - 項目名（User-agent / Allow / Disallow）とボット名は大文字小文字を区別しない
 * - ボット名に一致するグループがあればそれ、無ければ `*` のグループのルールを使う（どちらも無ければ許可）
 * - ルールは最長一致。同じ長さなら Allow が勝つ。`*`（任意の文字列）と末尾の `$`（終端）に対応
 * - パスの比較は仕様どおり大文字小文字を区別する（URL のパスは区別されるため）
 */
final class RobotsTxt
{
    public static function isAllowed(string $robotsTxt, string $botName, string $path): bool
    {
        $best = null; // [パターン長, allow]
        foreach (self::rulesFor($robotsTxt, $botName) as [$allow, $pattern]) {
            // 空の Disallow は「何も禁止しない」
            if ($pattern === '' || !self::matches($pattern, $path)) {
                continue;
            }

            $length = strlen($pattern);
            if ($best === null || $length > $best[0] || ($length === $best[0] && $allow)) {
                $best = [$length, $allow];
            }
        }

        return $best === null || $best[1];
    }

    /** @return array{0: bool, 1: string}[] [allow, パターン] */
    private static function rulesFor(string $robotsTxt, string $botName): array
    {
        $groups = [];
        $lastWasUserAgent = false;

        foreach (preg_split('/\R/', $robotsTxt) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (!preg_match('/^([A-Za-z-]+)\s*:\s*(.*)$/', $line, $m)) {
                continue;
            }

            $field = strtolower($m[1]);
            $value = trim($m[2]);

            if ($field === 'user-agent') {
                // 連続する User-agent 行は1つのグループ。ルール行の後に来たら新しいグループ
                if (!$lastWasUserAgent) {
                    $groups[] = ['agents' => [], 'rules' => []];
                }
                $groups[array_key_last($groups)]['agents'][] = strtolower($value);
                $lastWasUserAgent = true;
                continue;
            }

            // Sitemap などグループに属さない行は無視（グループも区切らない）
            if ($field !== 'allow' && $field !== 'disallow') {
                continue;
            }

            $lastWasUserAgent = false;
            if ($groups !== []) {
                $groups[array_key_last($groups)]['rules'][] = [$field === 'allow', $value];
            }
        }

        $bot = strtolower($botName);
        $matched = array_filter($groups, fn($g) => in_array($bot, $g['agents'], true));
        if ($matched === []) {
            $matched = array_filter($groups, fn($g) => in_array('*', $g['agents'], true));
        }

        return array_merge([], ...array_column($matched, 'rules'));
    }

    private static function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        if ($anchored) {
            $pattern = substr($pattern, 0, -1);
        }

        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . ($anchored ? '$' : '') . '#';
        return preg_match($regex, $path) === 1;
    }
}
