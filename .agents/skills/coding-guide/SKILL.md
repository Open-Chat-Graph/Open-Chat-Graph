---
name: coding-guide
description: >-
  Open-Chat-Graph のアーキテクチャ契約・実装・検証スキル。
  MVC/DI、MySQL スキーマ加算同期、MimimalCMS 拡張点と更新手順、LINE カバーページクローラと削除保留安全弁、
  公開 MCP/データ API、React/CSS トークン、広告オプトアウト、ページキャッシュと genetop 同期を扱う。
---

# 実装・アーキテクチャスキル

## 1. 成果物と検証の受け入れ基準

コード変更時は、変更対象に対応する検証をすべて通過させてから完了・コミットする:

| 変更領域 | 必須成果物 | 受け入れ基準（検証コマンド） |
|---|---|---|
| PHP ロジック / DI / MVC | Interface + DI バインド、単体テスト | `make phpstan` 通過 ＋ `docker compose exec app vendor/bin/phpunit <path>` 通過 |
| CSS / View テンプレート | `public/style/tokens.css` 変数利用 | `make css-check` 通過 ＋ ローカル `.env` `HTTPS_PORT` での応答/描画確認 |
| MySQL スキーマ | `setup/schema/mysql/*.sql`（多言語は ja/tw/th 全対象） | `docker compose exec app php batch/exec/sync_mysql_schema.php --dry-run` で期待 DDL のみ出力 |
| フロントエンド（`frontend/*`） | TS 実装 ＋ PHP/TS 両方の翻訳更新 | `make build-frontend:<name>` ビルド成功（`public/js/` 成果物は gitignore のため未コミット） |
| ページ系キャッシュ / cron フロー | `genetop_exec.php` 全件対応 ＋ `README.md` 図 ＋ `log_index.php` | 増分実行と `genetop` 全件実行の双方で整合し、ドキュメント2点と記述一致 |
| MimimalCMS パッケージ同期 | `composer.lock` ＋ `shadow/`・`shared/MimimalCMS_*` | `docker compose exec app composer mimimalcms-check` 差分ゼロ |

---

## 2. ディレクトリ境界・DI・DB

- **編集可**: `app/`・`batch/`・`frontend/`・`public/`・`setup/`・`shared/MimimalCmsConfig.php`・`shared/MimimalCMS_Settings.php`・`shared/bootstrap.php`
- **直接編集不可（パッケージ同期コピー）**: `shadow/`・`shared/MimimalCMS_{Enums,ExceptionHandler,HelperFunctions}.php`・`shared/Exceptions/`
  - 本体変更が必要な場合は `pika-02-03/MimimalCMS` リポで修正＆タグ push → 開発コンテナ（dev 依存あり）で `docker compose exec app composer update pika-02-03/mimimalcms` → `composer mimimalcms-check` 確認後にコミット。
- **DI 契約**: 新規 Repository は必ず `XxxRepositoryInterface` を作成し `shared/MimimalCmsConfig::$constructorInjectionMap`（動的切替は `app/ServiceProvider/`）に登録する。具象 Repository を直接 type-hint しない。
- **DB 構成**: 主データは MySQL/MariaDB（`Shadow\DB::connect()` → `DB::$pdo` プリペアド生 SQL）。ランキング・統計・OHLC・公開 SQL API は `storage/<ja|tw|th>/SQLite/` 配下の SQLite（WAL）。MySQL スキーマ変更は `setup/schema/mysql/*.sql` への加算記述のみ（デプロイ時に `sync_mysql_schema.php` が自動反映、`DROP`/`MODIFY` は非実行）。

---

## 3. アプリ側拡張点と通知設計

- **例外・エラー応答**: `MimimalCmsConfig::$httpErrors` ＋ `app/Exceptions/Handlers/ApplicationExceptionHandler`（未処理 500 例外のみ本番・stg で Discord 通知）。
- **Discord 通知契約**: `AdminTool::sendDiscordNotify` は**エラーと人手の対処が必要な異常のみ**に使う。バッチや管理ジョブの開始・進捗・完了は `CronUtility::addCronLog` に記録する。
- **IP 信頼境界と CSRF**: `MimimalCmsConfig::$trustedIpHeaders = ['HTTP_CF_CONNECTING_IP']`（オリジン `.htaccess` の CF IP 限定と対）。`VerifyCsrfToken` 適用ルートはフォーム `<?php csrfField() ?>` または `X-CSRF-Token` ヘッダ（`CSRF-Token` クッキー値、`oc-app` の `fetchApi` は自動付与）を検証する。

---

## 4. LINE クローラと削除保留安全弁

- `OpenChatCrawlerConfig`（本番）と `MockOpenChatCrawlerConfig`（Mock）を `AppConfig::$isMockEnvironment` で自動切替（UA は `OpenChatStatsbot` 定数を OGP 取得とも共有）。
- **取得経路**: 個別ルーム情報はカバーページ（`/jp|tw|th/cover/{emid}`）の Next.js Flight データから `LineCoverPageParser` で抽出し、`RobotsTxt` で `LINE_CRAWL_PATHS` の許可を確認する。
- **削除保留（404 大量発生の安全弁）**:
  - 取得失敗（404 等）のルームは即削除せず `open_chat_delete_pending` に記録する（`#nolog` 除外のみ即時削除）。
  - 日次クロール後に `OpenChatPendingDeletionFlusher::flush()` が再確認して削除確定する。保留数が `AppConfig::OPEN_CHAT_DELETE_PENDING_LIMIT`（1000）超なら系統障害とみなし削除を中止して Discord 警告する（手動確定: `php batch/exec/flush_pending_deletion.php [''|/tw|/th] --force`）。
  - 公式ランキング取得に欠損があった回は `ranking_ban`（未掲載記録）を更新しない。

---

## 5. 公開 MCP（`/mcp`）・データ API（`/database`）・管理識別子

- `/mcp`（認証不要・ステートレス Streamable HTTP MCP、掲載中ルームのみ対象）と `/database/{username}/{query,schema}`（Basic 認証＋SHA256 パスワード、`admin` のみレート制限除外。仕様は `API_README.md` / `API_OWNER_NOTES.md`）が `sqlapi.db` を公開する。
- **安全境界**: `SELECT`/`WITH` 限定、危険関数/PRAGMA 禁止、実行時間ハードタイムアウト、メモリ上限ガード、1レスポンス合計 1MB 上限（利用者 SQL の時間/メモリ超過は Discord 非通知）。非公開テーブル（`ban_user`, `comment_log`, `ban_room`、さらに `/mcp` では `open_chat_deleted`, `comment`, `comment_like`）を厳守。
- **管理キー保護**: 管理者によるコメント・いいね等の `user_id` には必ず `AppConfig::ADMIN_COMMENT_USER_ID`（`'admin'`）を使い、`$adminApiKey` を DB に書き込まない。

---

## 6. 文言規約・フロントエンド・翻訳・広告オプトアウト・キャッシュ

- **用語・単位規約（「室」の使用禁止）**: オープンチャットの件数単位や呼称として「室」（`1,238室`・`約26万室`・`全室`・`一室` 等）はサイト全体（画面表示・`<title>`・meta description・構造化データ・タグ紹介文・MCP/API 案内・README）で使用禁止。基本表記・数値単位は**「ルーム」**（`1,238ルーム`・`約26万ルーム`）、平易な地の文での言い換えは**「部屋」**を使う（「入室」「美容室」「教室」等の一般語を除く）。
- **React（`frontend/{ranking,oc-app,all-room-stats}`）**: `npm run dev` で `.env` の `HTTPS_PORT` へ API プロキシ付き HMR 開発可。本番バンドルは `deploy.yml` が自動ビルドし PHP の `getFilePath()` がハッシュ解決する。文言変更時はフロント側の `translation.ts` と PHP 側の `storage/translation.json` を**両方更新**する。
- **広告出力とオプトアウト（`GoogleAdsense` / `AdOptOutService` / `AdOptOutGuard`）**:
  - 広告出力の制御は `GoogleAdsense` の 3 出口（`gTag()`, `loadAdsTag()`, `output()`）に一元化する。
  - Cloudflare `Cache Everything` 下で全訪問者に同一 HTML を返すため、オプトアウト判定はクライアント同期 JS で行う（`/admin/disable-ads` 合言葉クッキーで全広告停止、`/x` の 3時間クッキー［`noStore()` + CF `/x` バイパス、セッションクッキー不可、UA/Referer 不問、別クッキー名］でオファーウォールのみ停止）。
  - **フェイルオープン契約**: フラグは「広告オフ時に `true`」とし、昇格スクリプトはガード IIFE に依存しない自己完結型にする（エラー時に全訪問者の広告が消える事故を防ぐ）。枠畳み CSS の `:has()` は単独ルールで書く。
- **ページ系キャッシュと genetop**: 毎時/日次 cron にキャッシュ生成を追加したら `batch/exec/admin/genetop_exec.php` の全ルーム一括生成にも必ず組み込み、`oc_page_cache`・おすすめ `.dat`・cron フロー変更時は `README.md`（Mermaid 図）と `app/Views/admin/log_index.php` を同時更新する。
