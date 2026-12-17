<?php

namespace App\Views\Meta;

use Shared\MimimalCmsConfig;

class OcPageMeta
{
    /**
     * @param array<string,mixed> $oc       オープンチャット情報 (name / description / member 等)
     * @param array<string,mixed>|null $narrative narrative service の戻り値。
     *   形式: ['meta_description' => string, 'summary' => string, 'detail' => string, ...]
     */
    function generateMetadata(int $open_chat_id, array $oc, ?array $narrative = null): Metadata
    {
        $name = trim((string)($oc['name'] ?? ''));
        $member = (int)($oc['member'] ?? 0);
        $urlRoot = MimimalCmsConfig::$urlRoot;

        $title = $this->buildTitle($name, $member, $urlRoot);
        $desc = $this->buildDescription($name, $member, (string)($oc['description'] ?? ''), $narrative, $urlRoot);

        return meta()
            ->setTitle($title)
            ->setDescription($desc)
            ->setOgpDescription($desc);
    }

    private function buildTitle(string $name, int $member, string $urlRoot): string
    {
        if ($urlRoot === '/tw') {
            return $member > 0 ? ($name . '（' . number_format($member) . '人）') : $name;
        }

        if ($urlRoot === '/th') {
            return $member > 0 ? ($name . ' (' . number_format($member) . ' คน)') : $name;
        }

        $withMember = $member > 0 ? ($name . '（' . number_format($member) . '人）') : $name;
        if (preg_match('/オープンチャット|オプチャ/u', $name) === 1) {
            return $withMember;
        }

        $label = mb_strlen($name) <= 22 ? 'LINEオープンチャット' : 'LINEオプチャ';
        return $withMember . '｜' . $label;
    }

    /**
     * @param array<string,mixed>|null $narrative
     */
    private function buildDescription(string $name, int $member, string $rawDescription, ?array $narrative, string $urlRoot): string
    {
        if (!empty($narrative['meta_description']) && str_starts_with((string)$narrative['meta_description'], 'LINE')) {
            return (string)$narrative['meta_description'];
        }

        $cleanDesc = trim(preg_replace('/\s+/u', ' ', $rawDescription) ?? '');

        if ($urlRoot === '/tw') {
            $shortName = $this->truncate($name !== '' ? $name : 'LINE社群', 28);
            $memberPart = $member > 0 ? ('（目前 ' . number_format($member) . ' 人）') : '';
            if ($cleanDesc !== '') {
                return $this->truncate("LINE社群「{$shortName}」{$memberPart}的社群介紹與人數趨勢。{$cleanDesc}", 155);
            }
            return "LINE社群「{$shortName}」{$memberPart}的成員人數變化與活躍度統計。";
        }

        if ($urlRoot === '/th') {
            $shortName = $this->truncate($name !== '' ? $name : 'LINE OpenChat', 35);
            $memberPart = $member > 0 ? (' (สมาชิก ' . number_format($member) . ' คน)') : '';
            if ($cleanDesc !== '') {
                return $this->truncate("LINE OpenChat \"{$shortName}\"{$memberPart} ข้อมูลห้องและแนวโน้มสมาชิก {$cleanDesc}", 160);
            }
            return "LINE OpenChat \"{$shortName}\"{$memberPart} สถิติจำนวนสมาชิกและแนวโน้มการเติบโต";
        }

        $shortName = $this->truncate($name !== '' ? $name : 'オープンチャット', 28);
        $memberPart = $member > 0 ? ('（メンバー' . number_format($member) . '人）') : '';
        if ($cleanDesc !== '') {
            return $this->truncate("LINEオープンチャット「{$shortName}」{$memberPart}の紹介・人数推移・口コミ。{$cleanDesc}", 155);
        }

        return "LINEオープンチャット「{$shortName}」{$memberPart}のメンバー数推移・活発度・口コミをグラフで確認できます。";
    }

    private function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, $limit)) . '…';
    }
}
