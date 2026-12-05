<?php

declare(strict_types=1);

namespace App\Services\OpenChat\Crawler;

/**
 * LINE オープンチャットのカバーページ（https://openchat.line.me/{jp|tw|th}/cover/{emid}）の HTML から、
 * ルーム情報（旧 /api/square/{emid} と同じ形）を取り出す。
 *
 * 2026-12 に LINE が /api/square/{emid} を廃止した（全ルームで 404）。カバーページは Next.js の
 * React Server Components で描画されており、HTML 内の `self.__next_f.push([1,"..."])` に
 * 「フライトデータ」としてルーム情報が埋め込まれている。
 *
 * フライトデータの書式（観測ベース）:
 * - push() の文字列を JSON 文字列としてデコードして連結したものが行の列になる（push の区切りは行境界と無関係）
 * - 通常行: `<16進ID>:<JSON>\n`
 * - テキスト行: `<16進ID>:T<16進バイト長>,<生テキスト>`（改行で終わらない。次の行がすぐ続く）
 * - 文字列値の先頭の "$" は "$$" にエスケープされる
 * - 長い文字列（長文の説明など）はテキスト行に切り出され、値は "$<16進ID>" の参照になる
 */
class LineCoverPageParser
{
    private const STRING_FIELDS = ['squareEmid', 'name', 'desc', 'profileImageObsHash'];

    /**
     * @return array{ invitationTicket: string, square: array{ squareEmid: string, name: string, desc: string, profileImageObsHash: string, memberCount: int, joinMethodType: int } }
     * @throws \RuntimeException ページの構造が想定と違い、ルーム情報が見つからない場合
     */
    function parse(string $html, string $emid): array
    {
        $rows = $this->parseRows($this->extractFlight($html));

        $props = null;
        foreach ($rows as $row) {
            if ($row['type'] !== 'json') continue;
            $props = $this->findRoomProps($row['value'], $emid);
            if ($props) break;
        }

        if (!$props) {
            throw new \RuntimeException("カバーページにルーム情報が見つかりません: {$emid}");
        }

        $square = $props['square'];
        foreach (self::STRING_FIELDS as $key) {
            $square[$key] = $this->resolveString($square[$key] ?? null, $rows, $key);
        }

        return [
            'invitationTicket' => $this->resolveString($props['invitationTicket'], $rows, 'invitationTicket'),
            'square' => $square,
        ];
    }

    /** push() に渡された文字列をデコードして連結する */
    private function extractFlight(string $html): string
    {
        // 巨大な文字列リテラルでもバックトラック上限に掛からないよう独占的量指定子を使う
        $count = preg_match_all('/self\.__next_f\.push\(\[1,("(?:[^"\\\\]++|\\\\.)*+")\]\)/s', $html, $matches);
        if (!$count) {
            throw new \RuntimeException('カバーページにフライトデータがありません');
        }

        $flight = '';
        foreach ($matches[1] as $literal) {
            $decoded = json_decode($literal);
            if (!is_string($decoded)) {
                throw new \RuntimeException('カバーページのフライトデータをデコードできません');
            }
            $flight .= $decoded;
        }

        return $flight;
    }

    /**
     * @return array<string, array{ type: 'json'|'text'|'other', value: mixed }>
     */
    private function parseRows(string $flight): array
    {
        $rows = [];
        $len = strlen($flight);
        $pos = 0;

        while ($pos < $len) {
            if (!preg_match('/\G([0-9a-f]*):/', $flight, $m, 0, $pos)) {
                // 想定外の書式。ここまでに読めた行で判断する
                break;
            }

            $id = $m[1];
            $pos += strlen($m[0]);

            if (preg_match('/\GT([0-9a-f]+),/', $flight, $t, 0, $pos)) {
                $byteLength = (int)hexdec($t[1]);
                $pos += strlen($t[0]);
                $rows[$id] = ['type' => 'text', 'value' => substr($flight, $pos, $byteLength)];
                $pos += $byteLength;
                continue;
            }

            $newline = strpos($flight, "\n", $pos);
            $end = $newline === false ? $len : $newline;
            $data = substr($flight, $pos, $end - $pos);
            $pos = $end + 1;

            $json = json_decode($data, true);
            $rows[$id] = $json === null && $data !== 'null'
                ? ['type' => 'other', 'value' => $data]
                : ['type' => 'json', 'value' => $json];
        }

        return $rows;
    }

    private function findRoomProps(mixed $value, string $emid): ?array
    {
        if (!is_array($value)) return null;

        if (
            isset($value['invitationTicket'], $value['square'])
            && is_array($value['square'])
            && ($value['square']['squareEmid'] ?? null) === $emid
        ) {
            return $value;
        }

        foreach ($value as $child) {
            $found = $this->findRoomProps($child, $emid);
            if ($found) return $found;
        }

        return null;
    }

    private function resolveString(mixed $value, array $rows, string $key): mixed
    {
        if (!is_string($value) || !str_starts_with($value, '$')) {
            return $value;
        }

        // "$$..." は先頭の "$" のエスケープ
        if (str_starts_with($value, '$$')) {
            return substr($value, 1);
        }

        // "$<16進ID>" はテキスト行への参照
        if (preg_match('/^\$([0-9a-f]+)$/', $value, $m) && ($rows[$m[1]]['type'] ?? null) === 'text') {
            return $rows[$m[1]]['value'];
        }

        throw new \RuntimeException("カバーページの {$key} を解決できません: {$value}");
    }
}
