<?php if (isset($adSlot) && $adSlot) \App\Views\Ads\GoogleAdsense::output($adSlot) ?>
<?php // 罫線(hr)レス: 区切りは余白のみ。値は tokens.css の --sp-* で一元管理 ?>
<footer class="footer-elem-outer" style="padding: var(--sp-section-gap) 0 0 0;">
    <nav class="footer-link-box-outer">
        <?php // フッターの定型文をGoogle検索スニペットに出さない。data-nosnippetはnavに付けられない(div/section/spanのみ)ためdivで包む ?>
        <div data-nosnippet>
        <?php if (\Shared\MimimalCmsConfig::$urlRoot === ''): ?>
        <div class="footer-tools-row">
            <a class="footer-tool-chip unset" href="<?php echo url('labs') ?>">
                <svg viewBox="0 -960 960 960" aria-hidden="true"><path d="M209-120q-42 0-70.5-28.5T110-217q0-14 3-25.5t9-21.5l228-341q10-14 15-31t5-34v-110h-20q-13 0-21.5-8.5T320-810q0-13 8.5-21.5T350-840h260q13 0 21.5 8.5T640-810q0 13-8.5 21.5T610-780h-20v110q0 17 5 34t15 31l227 341q6 9 9.5 20.5T850-217q0 41-28 69t-69 28H209Z"/></svg>
                <span><b>分析Labs</b><small>全体統計・掲載分析</small></span>
            </a>
            <a class="footer-tool-chip unset" href="<?php echo url('mcp') ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2l1.9 6.1L20 10l-6.1 1.9L12 18l-1.9-6.1L4 10l6.1-1.9L12 2zm7 11l1 3.2 3.2 1-3.2 1-1 3.2-1-3.2-3.2-1 3.2-1 1-3.2z"/></svg>
                <span><b>AI連携 (MCP)</b><small>Claude・ChatGPT</small></span>
            </a>
        </div>
        <?php endif ?>
        <section class="unset footer-link-box" style="padding: 0 1rem;">
            <ul class="footer-link-inner">
                <li><a class="unset" href="<?php echo url('') ?>"><?php echo t('トップ') ?></a></li>
                <li><a class="unset" href="<?php echo url('policy') ?>"><?php echo t('オプチャグラフとは？') ?></a></li>
                <?php // 運営者の X。全言語に出す（ラベルは日本語版だけ「運営者」を付け、他言語は ID のみで翻訳不要にする） ?>
                <li><a class="unset footer-x-link" href="https://x.com/pika_0203" target="_blank" rel="noopener"><svg class="footer-x-icon" viewBox="0 0 240 240" aria-hidden="true"><path d="M88.2 60.66L169.46 178.81H151.42L70.16 60.66H88.2ZM92.93 51.66H53.04L146.68 187.81H186.57L92.93 51.66Z"/><path d="M132.54 109.25L182.24 51.66H170.99L127.55 101.99L132.54 109.25Z"/><path d="M105.36 127.72L53.04 188.34H64.3L110.35 134.98L105.36 127.72Z"/></svg><?php echo \Shared\MimimalCmsConfig::$urlRoot === '' ? '運営者 ' : '' ?>@pika_0203<span class="line-link-icon777"></span></a></li>
            </ul>
            <ul class="footer-link-inner">
                <li><a class="unset" href="<?php echo url('policy/privacy') ?>"><?php echo t('プライバシーポリシー') ?></a></li>
                <?php if (\Shared\MimimalCmsConfig::$urlRoot === ''): ?>
                    <li><a class="unset" href="<?php echo url('policy/term') ?>">利用規約</a></li>
                    <li><a class="unset" href="<?php echo url('mcp') ?>">AI連携・データAPI</a></li>
                <?php endif ?>
            </ul>
        </section>
        <aside class="open-btn2" style="padding: 0 1rem; margin-top: var(--sp-section-gap-sm);">
            <a href="<?php echo t('https://openchat.line.me/jp') ?>" class="app_link app-dl" target="_blank">
                <span class="text"><?php echo t('【公式】LINEオープンチャット') ?><span class="line-link-icon777"></span></span>
            </a>
            <a href="<?php echo t('https://openchat-jp.line.me/other/beginners_guide') ?>" class="app_link app-dl" target="_blank">
                <span class="text"><?php echo t('はじめてのLINEオープンチャットガイド（LINE公式）') ?><span class="line-link-icon777"></span></span>
            </a>
            <a href="https://line.me/D" class="app_link app-dl" target="_blank">
                <span class="text"><?php echo t('LINEアプリをダウンロード（LINE公式）') ?><span class="line-link-icon777"></span></span>
            </a>
        </aside>
        <?php // テーマ切替（3状態）。アイコン出し分けは site_header.css の [data-theme-pref] 規則を共用 ?>
            <div class="footer-theme-toggle-row">
                <button class="footer-theme-toggle theme-toggle-btn unset" type="button" aria-label="<?php echo t('ダークモード切替') ?>">
                    <svg class="theme-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                    <svg class="theme-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
                    <svg class="theme-icon-auto" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 3a9 9 0 0 0 0 18z" fill="currentColor" stroke="none"/></svg>
                    <span class="footer-theme-toggle-label"><?php echo t('テーマ') ?>: <span class="theme-label-light"><?php echo t('ライト') ?></span><span class="theme-label-dark"><?php echo t('ダーク') ?></span><span class="theme-label-auto"><?php echo t('自動') ?></span></span>
                </button>
            </div>
            <?php // 言語切り替え（トップのヒーローから移設）。各言語のブランド名をアンカーにする ?>
            <div class="footer-lang-row" aria-label="Language">
                <?php // 地球アイコンは絵文字だと色が固定で浮くため、文字色に追従する SVG（currentColor） ?>
                <svg class="footer-lang-globe" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                <?php foreach (array_keys(\App\Config\AppConfig::LINE_OPEN_URL) as $lang): ?>
                    <?php if ($lang === \Shared\MimimalCmsConfig::$urlRoot): ?>
                        <span class="footer-lang-current"><?php echo t('オプチャグラフ', $lang) ?></span>
                    <?php else: ?>
                        <a class="unset" href="<?php echo url(["urlRoot" => "", "paths" => [$lang]]) ?>"><?php echo t('オプチャグラフ', $lang) ?></a>
                    <?php endif ?>
                <?php endforeach ?>
            </div>
            <div class="copyright">© <?php echo t('オプチャグラフ') ?><span><a class="unset" style="cursor: pointer;" href="https://github.com/Open-Chat-Graph" target="_blank">Project on GitHub @Open-Chat-Graph</a><span class="line-link-icon777"></span></span></div>
        </div>
    </nav>
</footer>