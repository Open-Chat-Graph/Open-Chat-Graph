<?php

namespace App\Views\Ads;

use App\Config\AppConfig;
use App\Config\GoogleAdsenseConfig;

class GoogleAdsense
{
    /**
     * このリクエストで広告出力を全面停止するか（部屋単位の広告非表示）
     *
     * View の呼び出し側（oc_content / oc_jump_page など）を書き換えるのではなく、
     * このクラスの出口（output / loadAdsTag / gTag）と ad_guard で一括して止める。
     * こうしておけば新しい広告枠や新しいページを足しても、対象の部屋では自動的に
     * 「広告タグを一切読み込まない」状態が保たれる（消し忘れが起きない）。
     */
    private static bool $suppressed = false;

    /**
     * 部屋ページのコントローラから呼ぶ。対象の部屋なら以降このリクエストの広告出力を全て止める。
     *
     * 対象の判定は GoogleAdsenseConfig::$adDisabledOpenChatIds（ID を足すだけで増やせる）。
     */
    public static function suppressForOpenChat(int $openChatId): void
    {
        if (GoogleAdsenseConfig::isAdDisabledOpenChat($openChatId)) {
            self::$suppressed = true;
        }
    }

    /**
     * このリクエストが広告全面停止かどうか（ad_guard など View 側の分岐用）
     */
    public static function isSuppressed(): bool
    {
        return self::$suppressed;
    }

    /**
     * 広告を出力
     *
     * @param string $slotKey スロット識別子（例: 'ocTopRectangle'）
     * @param bool $fullWidthResponsive レスポンシブ枠を端末幅いっぱいに広げるか（既定 true）。
     *                                  リスト内など横インデントされた文脈では false にすると、
     *                                  画面幅への「はみ出し」をやめてコンテナ幅（＝周囲の行と同じ位置）に収まる。
     *                                  固定サイズ（cssClass 有り）の枠には影響しない。
     */
    public static function output(string $slotKey, bool $fullWidthResponsive = true)
    {
        if (self::$suppressed) return;
        if (!GoogleAdsenseConfig::$enableAds) return;
        if (AppConfig::$isStaging) return;

        // 設定を取得
        $config = GoogleAdsenseConfig::$googleAdsenseSlots[$slotKey] ?? null;
        if (!$config) return;

        $slotId = $config['slotId'];
        $cssClass = $config['cssClass'] ?? null;

        // 広告オプトアウト（合言葉）のガードを先に出す。枠を畳む CSS がここで入る。
        AdOptOutGuard::render();

        // レスポンシブ広告（CSSクラスがnull）
        if ($cssClass === null) {
            self::responsive($slotId, 'responsive-google', $fullWidthResponsive);
        } else {
            self::rectangle($slotId, $cssClass);
        }
    }

    private static function rectangle(string $adSlot, string $cssClass)
    {
        $adClient = GoogleAdsenseConfig::$googleAdsenseClient;

        echo <<<EOT
        <div class="{$cssClass}-parent">
        EOT;

        echo <<<EOT
            <ins class="adsbygoogle manual {$cssClass}" data-ad-client="{$adClient}" data-ad-slot="{$adSlot}" data-full-width-responsive="false"></ins>
        EOT;

        echo <<<EOT
        </div>
        EOT;
    }

    private static function responsive(string $adSlot, string $cssClass, bool $fullWidthResponsive = true)
    {
        $adClient = GoogleAdsenseConfig::$googleAdsenseClient;
        $fullWidth = $fullWidthResponsive ? 'true' : 'false';

        echo <<<EOT
        <div class="{$cssClass}-parent">
        EOT;

        echo <<<EOT
            <ins class="adsbygoogle manual {$cssClass}" data-ad-client="{$adClient}" data-ad-slot="{$adSlot}" data-ad-format="auto" data-full-width-responsive="{$fullWidth}"></ins>
        EOT;

        echo <<<EOT
        </div>
        EOT;
    }

    public static function loadAdsTag()
    {
        if (self::$suppressed) return;
        if (!GoogleAdsenseConfig::$enableAds) return;
        if (AppConfig::$isStaging || AppConfig::$isDevlopment) return;

        AdOptOutGuard::render();
        $optOut = AdOptOutGuard::isEnabled()
            ? 'if (window.' . AdOptOutGuard::flagVar() . ') return;'
            : '';

        // ad_guard が有効な場合はページ表示時の即時ロードが必要だが、無効時（標準運用）は
        // IntersectionObserver（rootMargin 350px）で画面接近時に先行ロードする。
        // これによりスクロール到達しない下部枠の無駄な未視認インプレッションを防ぎ、
        // Active View 視認率と広告単価（Smart Pricing 評価）を維持しつつ初期描画も軽量化する。
        if (GoogleAdsenseConfig::$enableAdBlockGuard) {
            echo <<<EOT
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    {$optOut}
                    document.querySelectorAll('ins.manual').forEach(function() {
                        (adsbygoogle = window.adsbygoogle || []).push({});
                    });
                });
            </script>
            EOT;
            return;
        }

        echo <<<EOT
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                {$optOut}
                var slots = document.querySelectorAll('ins.manual');
                if (!slots.length) return;
                var pushSlot = function(el) {
                    if (el.dataset.ocAdLoaded) return;
                    el.dataset.ocAdLoaded = '1';
                    try { (adsbygoogle = window.adsbygoogle || []).push({}); } catch (e) {}
                };
                if (!('IntersectionObserver' in window)) {
                    slots.forEach(pushSlot);
                    return;
                }
                var io = new IntersectionObserver(function(entries) {
                    entries.forEach(function(entry) {
                        if (entry.isIntersecting) {
                            io.unobserve(entry.target);
                            pushSlot(entry.target);
                        }
                    });
                }, { rootMargin: '350px 0px' });
                slots.forEach(function(el) { io.observe(el); });
            });
        </script>
        EOT;
    }

    /**
     * @param bool $suppressOfferwall true でこのページの Offerwall（全画面メッセージ）のみ常時抑制する。
     *                                同意メッセージ・広告ブロック回復など他のメッセージ表示には影響しない。
     *                                （トップなど「絶対 Offerwall を出さない」ページ用）
     *                                これとは別に、X の通用口（/x）を踏んだ訪問者にはページを問わず
     *                                Offerwall だけを抑止する（ディスプレイ広告は出す）。
     */
    public static function gTag(?string $dataOverlays = null, bool $suppressOfferwall = false)
    {
        // 広告非表示の部屋では adsbygoogle.js 自体を読み込まない
        // （自動広告・オファーウォールも含めて一切出さないため）
        if (self::$suppressed) return;

        // display広告停止中もオファーウォール（全画面メッセージ）は継続するため、
        // タグ自体は $enableOfferwallTag が有効なら出力する
        if (!GoogleAdsenseConfig::$enableAds && !GoogleAdsenseConfig::$enableOfferwallTag) return;

        // 広告オプトアウト（合言葉）のガードは stg・ローカルでも出す。
        // stg/ローカルはそもそも広告タグを読み込まないので、ここで出しておかないと
        // 「クッキーが正しく認識されるか」を本番以外で一切確認できなくなるため
        // （ガードは html にクラスを付けるだけなので、広告が無い環境では無害）。
        AdOptOutGuard::render();

        if (AppConfig::$isStaging || AppConfig::$isDevlopment) return;

        // オファーウォール（全画面メッセージ）の抑止。次のどちらかで抑止する:
        //   - $suppressOfferwall（ページ単位・常時。トップ）
        //   - X の通用口（/x）のクッキーを持つ訪問者（AdOptOutGuard::xFlagVar() が true）
        // adsbygoogle.js のロードより前に定義される必要があるため、スクリプトタグの直前で出力する。
        // フラグが undefined（ガード未実行）なら抑止しない＝従来どおり出る（フェイルオープン）。
        // https://developers.google.com/funding-choices/fc-api-docs
        $staticSuppress = $suppressOfferwall ? 'true' : 'false';
        $xFlag = AdOptOutGuard::isEnabled() ? ('!!window.' . AdOptOutGuard::xFlagVar()) : 'false';
        echo <<<EOT
        <script>
            (function () {
                if (!({$staticSuppress} || {$xFlag})) return;
                window.googlefc = window.googlefc || {};
                googlefc.controlledMessagingFunction = function (message) {
                    message.proceed(false, [window.googlefc.MessageTypeEnum.OFFERWALL]);
                };
            })();
        </script>
        EOT;

        $adClient = GoogleAdsenseConfig::$googleAdsenseClient;
        $src = "https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={$adClient}";

        // 広告オプトアウト（合言葉）に対応するため、素の <script src> ではなく
        // 「JS が昇格させたときだけ本物になる」形で出力する。
        // オプトアウトしていない訪問者では従来と同じ async 読み込みになり、挙動は変わらない。
        echo AdOptOutGuard::scriptTag($src, 'ads-by-google-script', $dataOverlays);

        self::anchorGuard();
    }

    /**
     * オファーウォール（全画面メッセージ）が出た「セッション」では、以降アンカー広告を一切表示しない。
     *
     * 全画面のオファーウォールとアンカー広告（とくに背の高い大型タイプ）が重なるとページが二重に覆われて
     * 操作不能になるため、オファーウォールを一度でも見たセッションでは、そのページも以降のページも
     * アンカー広告（data-anchor-status を持つ ins ＝サイズ・タイプ問わず全部）を display:none にする。
     *
     *  - セッション判定は sessionStorage。オファーウォールを検知したら記録し、以降のページ読み込みでは
     *    最初からアンカーを抑制する（閉じても復帰しない）。
     *  - 判定は全てクライアント JS（MutationObserver を 30ms に集約）で行い、サーバが返す HTML は
     *    全訪問者で同一＝Cloudflare のエッジキャッシュ（Cache Everything）と無衝突。
     *  - 広告ブロック環境ではオファーウォール自体が出ないので何もしない（無害）。
     */
    private static function anchorGuard()
    {
        echo <<<'EOT'
        <style>html.oc-ow-anchor-off ins.adsbygoogle[data-anchor-status]{display:none !important;}</style>
        <script>
            (function () {
                var root = document.documentElement;
                var KEY = 'ocOwSeen'; // このセッションでオファーウォールを見たか
                function suppress() { root.classList.add('oc-ow-anchor-off'); }

                // 既にこのセッションでオファーウォールを見ていれば、最初からアンカーを抑制
                try { if (sessionStorage.getItem(KEY)) suppress(); } catch (e) {}

                // 画面を覆うサイズの Funding Choices オファーウォールが出ているか。
                // 実際のオファーウォールは .fc-monetization-dialog-container / .fc-dialog-overlay を
                // 全画面で描く（本番の実DOMを確認済み。.fc-message-root ではない）。将来のマークアップ
                // 変更に備え旧セレクタもフォールバックとして残す。
                function offerwallShown() {
                    var els = document.querySelectorAll('.fc-monetization-dialog-container, .fc-dialog-overlay, .fc-message-root, iframe[src*="fundingchoicesmessages"]');
                    for (var i = 0; i < els.length; i++) {
                        var r = els[i].getBoundingClientRect();
                        if (r.width >= window.innerWidth * 0.6 && r.height >= window.innerHeight * 0.6) return true;
                    }
                    return false;
                }
                var obs = null, scheduled = false;
                function check() {
                    scheduled = false;
                    if (offerwallShown()) {
                        try { sessionStorage.setItem(KEY, '1'); } catch (e) {}
                        suppress();
                        if (obs) obs.disconnect(); // 以後このセッションは抑制固定なので監視終了
                    }
                }
                function schedule() {
                    if (scheduled) return;
                    scheduled = true;
                    window.setTimeout(check, 30);
                }
                function start() {
                    obs = new MutationObserver(schedule);
                    obs.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style'] });
                    schedule();
                }
                if (document.body) start();
                else document.addEventListener('DOMContentLoaded', start);
            })();
        </script>
        EOT;
    }
}
