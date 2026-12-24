<!DOCTYPE html>
<html lang="ja">
<?php viewComponent('head', compact('_css', '_meta')) ?>

<body>
    <?php viewComponent('site_header') ?>
    <main class="no-pad blog-main">
        <article class="blog blog-article">
            <nav class="blog-crumb">
                <a href="<?php echo url('') ?>">トップ</a><span class="sep">›</span>AI連携（MCP）
            </nav>

            <h1 class="blog-title">AIにオプチャグラフを接続する｜Claude・ChatGPTでオープンチャットのデータを調べる</h1>

            <div class="blog-meta">
                <span class="author">オプチャグラフ</span>
                <span>公開 2026-07-17</span>
                <span>更新 2026-12-18</span>
                <span class="cat">使い方</span>
            </div>

            <div class="blog-body">
                <p>オプチャグラフが毎時記録しているオープンチャットの統計データを、ClaudeやChatGPTなどのAIアシスタントから<b>直接</b>使えます。「いま伸びてる部屋は？」「このテーマで活発な部屋を探して」とAIに聞くだけで、AIが自分でオプチャグラフのデータを調べて答えてくれます。</p>
                <p>仕組みはMCP（Model Context Protocol）という、AIに外部のデータを接続するための共通規格です。<b>登録・申請・料金は一切不要</b>。AIアプリの設定画面に、次のURLを1行貼るだけです。</p>

                <div class="mcp-url-box">
                    <code id="mcp-endpoint-url">https://openchat-review.me/mcp</code>
                    <button type="button" class="mcp-copy-btn" id="mcp-copy-btn" aria-label="MCPサーバーのURLをコピー">URLをコピー</button>
                </div>

                <div class="blog-point">
                    <p class="blog-point__label">結論</p>
                    <ul>
                        <li><b>設定はURLを1行貼るだけ。</b>登録・申請・追加料金なし。</li>
                        <li><b>Claudeなら無料プラン・スマホだけでも利用OK。</b>ChatGPT（Plus以上）や各種開発AIにも対応。</li>
                        <li>対象は<b>現在掲載中の約26万ルーム</b>。2023年10月からのメンバー数推移1.4億件以上・毎時更新。</li>
                    </ul>
                </div>

                <h2>なにができる？</h2>
                <p>接続すると、AIに次の4つの機能（キーワード検索・個別部屋の推移取得・テーブル定義確認・読み取り専用SQL集計）が渡り、質問に合わせてAIが自動でデータを引いて答えてくれます。</p>
                <ul>
                    <li>「いま<b>24時間で一番伸びてる</b>オープンチャットを教えて」</li>
                    <li>「『ポケカ』や『29卒』の部屋を<b>人数順</b>に並べて、それぞれの特徴をまとめて」</li>
                    <li>「この部屋の<b>直近24時間のメンバー数と公式ランキング順位</b>の動きを分析して」（部屋のURLやIDを渡す）</li>
                    <li>「LINE公式ランキングから<b>掲載が消えた部屋</b>にはどんな傾向がある？」</li>
                </ul>
                <p>データは<a href="<?php echo url('ranking') ?>">ランキング</a>や各部屋のグラフと同じもので、毎時更新。返ってくるのは現在掲載中の部屋だけなので、AIがすでに消えた部屋をすすめてしまう心配もありません。</p>

                <h2>どのアプリで使える？</h2>
                <p>リモートMCP（Streamable HTTP）に対応したAIアプリならどれでも使えます。2026年12月時点の主な対応アプリです。</p>
                <ul>
                    <li><b>Claude</b>（クロード）… <b>無料プラン（Free）でもカスタムコネクタを1枠まで無料で追加できます</b>（Pro以上は複数追加可）。スマホのブラウザやアプリからも登録でき、<b>無料かつスマホだけで完結</b>します。</li>
                    <li><b>ChatGPT</b> … 有料プラン（Plus / Pro など）の「アプリ（Apps）／コネクタ」機能から追加できます。一度設定すればスマホアプリからもそのまま使えます。</li>
                    <li><b>Claude Code・OpenAI Codex・Google Antigravity</b> … ターミナルのコマンド1行、またはデスクトップアプリ（Antigravity App / IDE など）の設定画面からすぐに追加できます（Antigravity は Googleアカウントの無料枠でも利用可）。</li>
                    <li><b>Cursor・VS Code（GitHub Copilot）など</b> … AI対応エディタも標準対応しています（VS Code の GitHub Copilot は無料枠でもMCPが使えます）。</li>
                </ul>
                <p>対応アプリは増え続けているので、「このアプリでも使えた」という情報は<a href="<?php echo url('policy') ?>#comments">サイトのコメント欄</a>で教えてもらえると嬉しいです。</p>

                <h2>つなぎ方（1分）</h2>

                <h3>Claudeの場合（無料プラン・スマホ対応）</h3>
                <ol>
                    <li>スマホまたはPCで <code>claude.ai</code>（または Claude アプリ）を開き、メニューの<b>カスタマイズ（Customize）→ コネクタ（Connectors）</b>を開く</li>
                    <li><b>「＋（カスタムコネクタを追加）」</b>を選ぶ</li>
                    <li>名前に「オプチャグラフ」、URLに <code>https://openchat-review.me/mcp</code> を貼って追加する（認証設定は不要）</li>
                    <li>そのままチャットでオープンチャットについて質問する</li>
                </ol>
                <p>※ 無料プランはカスタムコネクタを同時に1つまで登録できます（Proプラン以上は制限なし）。</p>

                <h3>ChatGPTの場合（Plus / Pro 以上）</h3>
                <ol>
                    <li>ブラウザで ChatGPT の<b>設定 → アプリ（またはコネクタ）</b>を開く（追加ボタンが見当たらない場合は設定内の「開発者モード」を有効にする）</li>
                    <li>カスタムMCPサーバーの作成画面で、名前に「オプチャグラフ」、URLに <code>https://openchat-review.me/mcp</code>、認証方式に<b>「なし（No Auth）」</b>を選んで保存する</li>
                    <li>チャット入力欄の「＋」（ツール選択）や <code>@</code> から呼び出して質問する</li>
                </ol>

                <h3>Claude Code / Codex / Google Antigravity の場合（1行コマンド）</h3>
                <p>コーディングAIやCLIツールをお使いの場合は、ターミナルで次の1行を実行するだけで登録できます。</p>
                <pre><code># Claude Code
claude mcp add --transport http openchat-graph https://openchat-review.me/mcp

# OpenAI Codex CLI
codex mcp add openchat-graph --url https://openchat-review.me/mcp

# Google Antigravity CLI（無料枠あり）
agy mcp add openchat-graph https://openchat-review.me/mcp</code></pre>
                <p>デスクトップ版の <b>Google Antigravity App / IDE</b> では、左サイドバーの <b>Customizations → Installed → MCP Servers</b>（または設定ファイル <code>~/.gemini/config/mcp_config.json</code> に <code>"serverUrl": "https://openchat-review.me/mcp"</code> を追記）からも管理できます。</p>

                <h3>Cursor・VS Code・Claude Desktop など（JSON設定）</h3>
                <p>設定ファイル（<code>mcp.json</code> など）で追加するツールでは、次の形式で指定してください。</p>
                <pre><code>{
  "mcpServers": {
    "openchat-graph": {
      "type": "http",
      "url": "https://openchat-review.me/mcp"
    }
  }
}</code></pre>
                <p>詳細な技術仕様や読み取り専用SQL APIのドキュメントは<a href="https://github.com/Open-Chat-Graph/Open-Chat-Graph/blob/main/API_README.md" target="_blank" rel="noopener">データAPIドキュメント（GitHub）</a>にまとめてあります。</p>

                <h2>データの範囲と約束ごと</h2>
                <ul>
                    <li>対象は<b>現在オプチャグラフに掲載中のルーム（約26万ルーム・累計36万ルーム以上）</b>。メンバー数の日次推移は2023年10月から1.4億レコード以上、毎時更新。</li>
                    <li>LINE公式「ランキング」「急上昇」の順位履歴や、<a href="<?php echo url('labs/publication-analytics') ?>">ランキングから掲載が消えた記録</a>も分析できます。</li>
                    <li>サイト内のコメントや、個人情報を含むデータは<b>取得できません</b>（部屋の公開統計データのみ提供しています）。</li>
                    <li><b>利用回数の制限はありません</b>（何回でも無料で使えます）。アクセスが同じ瞬間に集中したときだけ「少し待って再試行して」という応答になることがありますが、AIが自動で再試行するので気にしなくて大丈夫です。</li>
                    <li>データを引用・紹介するときは、出典として「<b>オプチャグラフ (openchat-review.me)</b>」と部屋ページのURL（<code>https://openchat-review.me/oc/{部屋ID}</code>）を添えてもらえると嬉しいです。</li>
                </ul>
            </div>

            <?php viewComponent('share_buttons', [
                '_shareUrl' => url('mcp'),
                '_shareGa' => ['content_type' => 'mcp_guide', 'item_id' => 'mcp'],
            ]) ?>

            <div class="blog-cta">
                <div class="blog-cta-h">📈 オプチャグラフで<span class="em">実データ</span>を見る</div>
                <div class="blog-cta-row">
                    <a class="blog-btn blog-btn--primary" href="<?php echo url('ranking') ?>">人気ランキング</a>
                    <a class="blog-btn" href="<?php echo url('') ?>">急上昇テーマ</a>
                    <a class="blog-btn" href="<?php echo url('labs') ?>">分析Labs</a>
                </div>
            </div>
        </article>
    </main>
    <script>
        (function () {
            var btn = document.getElementById('mcp-copy-btn');
            var code = document.getElementById('mcp-endpoint-url');
            if (!btn || !code || !navigator.clipboard) return;
            btn.addEventListener('click', function () {
                navigator.clipboard.writeText(code.textContent.trim()).then(function () {
                    btn.textContent = 'コピーしました';
                    btn.classList.add('is-copied');
                    setTimeout(function () {
                        btn.textContent = 'URLをコピー';
                        btn.classList.remove('is-copied');
                    }, 2000);
                });
            });
        })();
    </script>
    <script defer src="<?php echo fileUrl("/js/site_header_footer.js", urlRoot: '') ?>"></script>
    <?php // トップ以外はオファーウォール継続の方針（display広告ユニットは全停止中） ?>
    <?php \App\Views\Ads\GoogleAdsense::gTag() ?>
    <?php viewComponent('footer_inner') ?>
    <?php echo $_breadcrumbsShema ?>
</body>

</html>
