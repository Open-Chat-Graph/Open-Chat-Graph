<?php

namespace App\Config;

class GoogleAdsenseConfig
{
    // Google AdSense設定
    static string $googleAdsenseClient = 'ca-pub-2330982526015125'; // 広告クライアントID

    /**
     * display広告ユニット（<ins> 枠・loadAdsTag）の有効/無効。
     *
     * 2026-07 に一旦 false（全停止）にし、2026-09-18 に手動ディスプレイ枠を復活（true）。
     * false にすると各 View の GoogleAdsense::output() / loadAdsTag() はクラス側の冒頭ガードで
     * 何も出力しなくなる（呼び出しは残る）。ads.txt はアカウント維持のため常に出力する。
     *
     * 現在の枠（アンカー・全画面広告は不使用、ヘッダー/フッター直前には置かずコンテンツ中間に集約）:
     *   - トップ: 1時間ランキングと24時間ランキングの間の1枠（オファーウォール抑止、下部0クリック2枠は撤去）
     *   - 部屋 /oc/{id}: グラフ直後の1枠 ＋ 日本語版のみ関連ルーム直後（コメント欄の前）の1枠
     *   - 参加 /oc/{id}/jump: 説明文と禁止事項の間 と 禁止事項と入室ボタンの間 の2枠
     *   - おすすめ /recommend/{tag}: 上位5件直後 と 15件目直後 の最大2枠（レスポンシブ auto）
     */
    static bool $enableAds = true;

    /**
     * オファーウォール等のページ単位メッセージ用に adsbygoogle.js タグ（gTag）を出力するか。
     *
     * display広告停止中（$enableAds=false）もオファーウォールは収益源として継続するため
     * true。トップページだけはオファーウォールを出さない方針のため、top_content.php 側で
     * gTag の呼び出し自体を外してある（このフラグはトップ以外の gTag 呼び出しに効く）。
     * 全部止めたいときはこれも false にする。
     */
    static bool $enableOfferwallTag = true;

    /**
     * アンチアドブロック（ad_guard: 未表示検出→全画面オーバーレイ）の有効/無効。
     *
     * 運用方針転換により一旦 false（無効）。各 View の viewComponent('ad_guard') 呼び出しは
     * 残すが、false の間 ad_guard.php は冒頭で return し何も出力しない。復活させたいときは
     * true に戻すだけでよい。
     */
    static bool $enableAdBlockGuard = false;

    /**
     * 広告を一切出さないオープンチャット（open_chat.id のリスト）
     *
     * ここに ID を書いた部屋では、その部屋のページ（`/oc/{id}` と `/oc/{id}/jump`）から
     * AdSense 関連の出力が全て消える:
     *   - adsbygoogle.js の読み込み（GoogleAdsense::gTag）→ 自動広告・オファーウォールも出ない
     *   - 広告枠 <ins>（GoogleAdsense::output）と push スクリプト（loadAdsTag）
     *   - アンチアドブロックのオーバーレイ（ad_guard）
     *
     * 後から増やすときはこの配列に ID を1行足すだけ（他のファイルは触らなくてよい）:
     *   123456, // 追加理由をコメントで残す
     *
     * ※ ここに書くのは URL の `/oc/` に続く数値 ID（open_chat.id）。LINE の emid ではない。
     */
    static array $adDisabledOpenChatIds = [
        137181,
        149382,
        473106,
        453823,
    ];

    /**
     * 指定の部屋が「広告を一切出さない部屋」かどうか
     */
    public static function isAdDisabledOpenChat(int $openChatId): bool
    {
        return in_array($openChatId, self::$adDisabledOpenChatIds, true);
    }

    /**
     * Google AdSense広告スロット設定
     *
     * キー: スロット識別子（文字列）
     * 値: ['slotId' => 広告スロットID, 'cssClass' => CSSクラス名|null]
     *
     * 新しいスロットを追加する場合は、1行追加するだけ：
     * 'newSlotKey' => ['slotId' => '1234567890', 'cssClass' => 'rectangle3-ads'],
     */
    static array $googleAdsenseSlots = [
        // OCトップ-horizontal（方針転換で横長固定→幅いっぱいのレスポンシブ表示に変更・cssClass=null）
        'ocTopHorizontal' => ['slotId' => '9641198670', 'cssClass' => null],
        // OCトップ-rectangle
        'ocTopRectangle' => ['slotId' => '8037531176', 'cssClass' => 'rectangle3-ads'],
        // OCトップ2-rectangle
        'ocTop2Rectangle' => ['slotId' => '4585711910', 'cssClass' => 'rectangle3-ads'],
        // OC-third-rectangle
        'ocThirdRectangle' => ['slotId' => '8325497013', 'cssClass' => 'rectangle3-ads'],
        // OCトップ2-横長
        'ocTopWide2' => ['slotId' => '6469006397', 'cssClass' => 'rectangle2-ads'],
        // OC-third-横長
        'ocThirdWide' => ['slotId' => '4386252007', 'cssClass' => 'rectangle2-ads'],
        // OCセパレーター-レスポンシブ
        'ocSeparatorResponsive' => ['slotId' => '2542775305', 'cssClass' => null],
        // OCセパレーター-rectangle
        'ocSeparatorRectangle' => ['slotId' => '2078443048', 'cssClass' => 'rectangle3-ads'],
        // OC-リスト-bottom-横長
        'ocListBottomWide' => ['slotId' => '9996104663', 'cssClass' => 'rectangle2-ads'],
        // OC-bottom-wide
        'ocBottomWide' => ['slotId' => '9240027393', 'cssClass' => 'rectangle2-ads'],
        // OC-footer-rectangle
        'ocFooterRectangle' => ['slotId' => '2217617182', 'cssClass' => 'rectangle3-ads'],
        // OCセパレーター-横長
        'ocSeparatorWide' => ['slotId' => '1847273098', 'cssClass' => 'rectangle2-ads'],
        // サイトトップ-rectangle
        'siteTopRectangle' => ['slotId' => '4122044659', 'cssClass' => 'rectangle3-ads'],
        // サイトトップ2-横長
        'siteTopWide' => ['slotId' => '4015067592', 'cssClass' => 'horizontal-ads'],
        // サイトセパレーター-レスポンシブ
        'siteSeparatorResponsive' => ['slotId' => '4243068812', 'cssClass' => null],
        // サイトセパレーター-rectangle
        'siteSeparatorRectangle' => ['slotId' => '9793281538', 'cssClass' => 'rectangle-ads'],
        // サイトセパレーター-横長（jump ページの最高単価枠。固定→幅いっぱいのレスポンシブ表示に変更・cssClass=null）
        'siteSeparatorWide' => ['slotId' => '7150203685', 'cssClass' => null],
        // サイト-bottom-wide
        'siteBottomWide' => ['slotId' => '8637392164', 'cssClass' => 'rectangle2-ads'],
        // おすすめトップ-rectangle
        'recommendTopRectangle' => ['slotId' => '3109180036', 'cssClass' => 'rectangle3-ads'],
        // おすすめトップ-recommendTopHorizontal
        'recommendTopHorizontal' => ['slotId' => '5472515659', 'cssClass' => 'horizontal-ads'],
        // おすすめ-third-rectangle
        'recommendThirdRectangle' => ['slotId' => '3035874831', 'cssClass' => 'rectangle3-ads'],
        // おすすめトップ-横長（16:9 固定 rectangle2 では 300x250 等が配信除外され CTR 0.01% に落ちていたためレスポンシブ auto 化）
        'recommendTopWide' => ['slotId' => '9253567316', 'cssClass' => null],
        // おすすめトップ2-横長（15件目直後の中間枠・レスポンシブ auto）
        'recommendTopWide2' => ['slotId' => '1796098364', 'cssClass' => null],
        // おすすめ-third-横長
        'recommendThirdWide' => ['slotId' => '4136934018', 'cssClass' => 'rectangle2-ads'],
        // おすすめセパレーター-横長
        'recommendSeparatorWide' => ['slotId' => '7670645105', 'cssClass' => 'rectangle2-ads'],
        // おすすめ-リスト-bottom-横長
        'recommendListBottomWide' => ['slotId' => '3676170522', 'cssClass' => 'rectangle2-ads'],
        // おすすめセパレーター-レスポンシブ
        'recommendSeparatorResponsive' => ['slotId' => '7064673271', 'cssClass' => null],
        // おすすめセパレーター-Rectangle
        'recommendSeparatorRectangle' => ['slotId' => '8031174545', 'cssClass' => 'rectangle3-ads'],
        // おすすめ-footer-rectangle
        'recommendFooterRectangle' => ['slotId' => '1260592882', 'cssClass' => 'rectangle-ads'],
        // おすすめ-bottom-wide
        'recommendBottomWide' => ['slotId' => '7561513017', 'cssClass' => 'rectangle2-ads'],
        // コメントタイムライントップ-rectangle
        'recentCommentTopRectangle' => ['slotId' => '4440788981', 'cssClass' => 'rectangle3-ads'],
        // コメントタイムラインセパレーター-レスポンシブ
        'recentCommentSeparatorResponsive' => ['slotId' => '4852423347', 'cssClass' => null],
    ];
}
