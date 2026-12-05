<?php

/**
 * テスト実行コマンド:
 * docker compose exec app vendor/bin/phpunit app/Services/OpenChat/Crawler/test/LineCoverPageParserTest.php
 */

use App\Services\OpenChat\Crawler\LineCoverPageParser;
use PHPUnit\Framework\TestCase;

class LineCoverPageParserTest extends TestCase
{
    private const EMID = 'Qb7N-f2JfvD6eTQinZ_hWFsLFBMKoPpY1WO6_0WFSoss5iufuTTaY5p0FBw';

    /** 実ページと同じ書式のHTMLを組み立てる（フライトデータを任意の位置で複数の push() に分割する） */
    private function buildHtml(string $flight, int $chunks = 3): string
    {
        $html = '<html><body><script>(self.__next_f=self.__next_f||[]).push([0])</script>';
        $length = mb_strlen($flight);
        $size = (int)ceil($length / $chunks);
        for ($i = 0; $i < $length; $i += $size) {
            $chunk = mb_substr($flight, $i, $size);
            $html .= '<script>self.__next_f.push([1,' . json_encode($chunk, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '])</script>';
        }
        return $html . '</body></html>';
    }

    private function roomRow(array $square, string $ticket = 'MJOZD0K6H2'): string
    {
        $props = [
            'emid' => self::EMID,
            'invitationTicket' => $ticket,
            'locale' => 'jp',
            'noteCount' => 8,
            'qrCode' => '$44',
            'shareUrl' => 'https://openchat.line.me/jp/cover/' . self::EMID,
            'square' => $square + [
                'squareEmid' => self::EMID,
                'name' => 'テスト部屋',
                'desc' => "説明\n2行目",
                'profileImageObsHash' => '0hNdaMa3QkEUtcNA3v1S5uHGJiTGUnRwhZIUwcL301HyskB1EVZAVWenhmSnpyUwIUMgJcLSlgSnt2DFQ',
                'memberCount' => 87,
                'joinMethodType' => 0,
            ],
            'children' => ['$L45', '$L46'],
        ];

        return '10:' . json_encode([['$', '$L43', null, $props], '$L47'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    private function prefixRows(): string
    {
        // ID無しのヒント行・import行・改行で終わらないテキスト行（QRコード画像）を含める
        return "1:\"\$Sreact.fragment\"\n"
            . "6:I[76726,[],\"\"]\n"
            . ":HL[\"https://static.line-scdn.net/x.css\",\"style\"]\n"
            . '44:T10,' . str_repeat('A', 16);
    }

    public function testParsesRoomData(): void
    {
        $html = $this->buildHtml($this->prefixRows() . $this->roomRow([]));

        $result = (new LineCoverPageParser)->parse($html, self::EMID);

        $this->assertSame('MJOZD0K6H2', $result['invitationTicket']);
        $this->assertSame(self::EMID, $result['square']['squareEmid']);
        $this->assertSame('テスト部屋', $result['square']['name']);
        $this->assertSame("説明\n2行目", $result['square']['desc']);
        $this->assertSame(87, $result['square']['memberCount']);
        $this->assertSame(0, $result['square']['joinMethodType']);
    }

    public function testResolvesOutlinedLongTextAndDollarEscape(): void
    {
        $longDesc = str_repeat('長い説明🪄', 300) . "\n\$末尾";
        $textRow = '56:T' . dechex(strlen($longDesc)) . ',' . $longDesc;

        $flight = $this->prefixRows()
            . $this->roomRow(['name' => '$$LYの部屋', 'desc' => '$56', 'joinMethodType' => 2])
            . $textRow
            . "57:[\"\$\",\"div\",null,{}]\n";

        $result = (new LineCoverPageParser)->parse($this->buildHtml($flight, 5), self::EMID);

        $this->assertSame('$LYの部屋', $result['square']['name']);
        $this->assertSame($longDesc, $result['square']['desc']);
        $this->assertSame(2, $result['square']['joinMethodType']);
    }

    public function testIgnoresOtherRooms(): void
    {
        $other = str_replace(self::EMID, 'OTHER', $this->roomRow([], 'XXXXXXXXXX'));
        $html = $this->buildHtml($this->prefixRows() . $other . str_replace('10:', '11:', $this->roomRow([])));

        $result = (new LineCoverPageParser)->parse($html, self::EMID);

        $this->assertSame('MJOZD0K6H2', $result['invitationTicket']);
    }

    public function testThrowsWhenRoomDataMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        (new LineCoverPageParser)->parse($this->buildHtml($this->prefixRows()), self::EMID);
    }

    public function testThrowsOnUnresolvableReference(): void
    {
        $this->expectException(\RuntimeException::class);
        $html = $this->buildHtml($this->prefixRows() . $this->roomRow(['desc' => '$99']));
        (new LineCoverPageParser)->parse($html, self::EMID);
    }

    public function testThrowsWhenNotNextPage(): void
    {
        $this->expectException(\RuntimeException::class);
        (new LineCoverPageParser)->parse('<html><body>not found</body></html>', self::EMID);
    }
}
