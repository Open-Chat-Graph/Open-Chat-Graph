# AGENTS.md

このリポジトリで作業するすべてのコーディングエージェント（Claude Code / Codex / Antigravity）向けの正本定義（`CLAUDE.md` は本ファイルへのシンボリックリンク）。

## プロジェクト概要

オプチャグラフ（OpenChat Graph / https://openchat-review.me・日本語 / `/tw` / `/th`・MIT ライセンス）
LINE オープンチャットの統計を毎時クロールし、ランキング・検索・成長グラフ・公開データ API（`/database`）・公開 MCP（`/mcp`）を提供する Web サービス。

- 技術構成: PHP 8.5 + [MimimalCMS](https://github.com/pika-02-03/MimimalCMS)（軽量 MVC・DI・生 SQL）+ MySQL/MariaDB（主データ）+ SQLite（ランキング・OHLC・`sqlapi.db`）+ React/TypeScript（`frontend/`）
- 主要構成: `app/`（MVC・サービス）・`shadow/`（フレームワーク同期コピー）・`shared/`（設定・DI）・`batch/`（cron・管理バッチ）・`frontend/`（Vite + React）・`public/`（公開 root・`style/tokens.css`）・`setup/schema/`（DB スキーマ）・`storage/`（SQLite・キャッシュ・ログ・翻訳）

## デフォルト実行モード

- **継続実行**: タスクを受けたら調査 → 実装 → 検証 → リリース（コミット・マージ・必要に応じたデプロイ確認）まで確認待ちで止まらず一気通貫で完遂する。
- **自律エラー修正**: 静的解析・単体テスト・ビルド・CI・デプロイが失敗したら、ログと差分から原因を特定し修正・再検証してグリーンにする。
- **結果の検証**: 変更区分に応じた受け入れ基準を満たしたことを実証してから完了報告する。

## スキル構成

詳細な技術仕様と運用手順は `.agents/skills/`（`.claude/skills/` からも参照可）およびグローバルスキル `oc-infra` に分離している:

- **`dev-env`** — ローカル環境（`.env` ポート解決・Docker/Makefile・Mock / Shared mode / 本番ミラー同期・検証コマンド・CI 実仕様）
- **`coding-guide`** — アーキテクチャ契約と実装仕様（DI / Repository・MySQL スキーマ加算同期・MimimalCMS 拡張点・LINE カバーページクローラと削除保留安全弁・公開 MCP / データ API・React / CSS トークン・広告オプトアウト・ページキャッシュと `genetop` 対同期）
- **`pr-guide`** — 変更区分別のリリース・マージ基準、PR タイトル/本文規約、`skip-ci` / `skip-deploy` / `skip-post`、環境署名
- **`oc-infra`**（`~/repos/oc-infra`・オーナー専用グローバルスキル） — Google API（GA4/GTM/GSC/AdSense）・Cloudflare・本番/stg サーバ SSH/MySQL/`.htaccess`・本番 SQLite API

## タスク区分・成果物・受け入れ基準

変更の実態に合わせて最短経路で反映する（非ランタイム変更で不要な CI や再デプロイ・CF キャッシュパージを回さない）:

| 変更区分 | 目標と成果物 | 受け入れ基準・反映フロー |
|---|---|---|
| **非ランタイム変更**<br>（`*.md`・`.agents/`・`.claude/`・ローカル Docker/Makefile・ワークフロー定義等） | リポジトリ定義・開発基盤の即時反映（サーバデプロイ・CF キャッシュパージ不要） | 構文・リンク・対象ツールの検証通過後、CI・デプロイを走らせずに `stg` / `main` へ反映する（直接 fast-forward push、または `skip-ci` + `skip-deploy` + `skip-post` でマージ） |
| **ランタイム変更（UI / API / 個別ロジック）** | 本番稼働コード＋対になる成果物（翻訳・トークン・ドキュメント）の反映 | `make phpstan`・`make css-check`・関連 `phpunit`・ローカル（`.env` の `HTTPS_PORT`）検証 → `stg` 反映＆実機検証 → `main` 昇格＆本番 `deploy.yml` `success` 確認（画面変更時は `stg`・本番 URL を報告に添付） |
| **ランタイム変更（クローラ / ルーティング / フレームワーク同期 / スキーマ / 依存更新）** | 上記に加え、全体クローリング・全 URL 疎通の無回帰保証 | 上記に加え、`main` 昇格前に `gh workflow run ci.yml --ref stg` の `success` を確認してから本番昇格・デプロイ完了を見届ける |

## システム不変条件（アーキテクチャ契約）

1. **ローカル実データ保護**: `.env` が `DATA_PROTECTION=true` の環境は本番ミラー DB を保持しているため、DB を初期化する `make init*` / `make up-mock` / `make ci-test` は明示指示があるときのみ実行する（`phpunit`・`phpstan`・`css-check`・ローカル `curl` は常時実行可）。
2. **接続ポートの動的解決**: ローカル疎通確認の前に必ず `.env` の `HTTPS_PORT` / `WEB_PORT` を参照する（Shared mode 等の並列環境では `8443` 以外で稼働する）。
3. **MimimalCMS 同期境界**: `shadow/`・`shared/MimimalCMS_{Enums,ExceptionHandler,HelperFunctions}.php`・`shared/Exceptions/` は `pika-02-03/mimimalcms` パッケージの同期コピー（`composer mimimalcms-check` で検査）。横断機能は `shared/MimimalCmsConfig.php`・`app/` 側の拡張点で実装し、本体変更は `MimimalCMS` リポ更新 → `composer update pika-02-03/mimimalcms` で同期する。
4. **DI と加算スキーマ同期**: 新規 Repository は必ず `XxxRepositoryInterface` と対で `shared/MimimalCmsConfig.php`（または `app/ServiceProvider/`）にバインドする。MySQL スキーマ追加は `setup/schema/mysql/*.sql` の編集のみでデプロイ時に自動加算反映される。
5. **対になる成果物の同時更新**:
   - 毎時/日次 cron へのキャッシュ追加時 → `batch/exec/admin/genetop_exec.php` の全ルーム再生成にも対応させる
   - ページ系キャッシュ（`oc_page_cache`・おすすめ `.dat`・cron フロー）変更時 → `README.md` の Mermaid 図と `app/Views/admin/log_index.php` を同一変更で更新する
   - コマンド・構成・ワークフロー変更時 → `AGENTS.md` と `.agents/skills/` を同一変更で更新する
6. **用語・単位規約（「室」の使用禁止）**: オープンチャットの単位や呼称に「〜室」（`1,238室`・`約26万室`・`全室`・`一室` 等）をサイト全体（UI・`<title>`・meta・構造化データ・紹介文・記事・MCP/API・ドキュメント）で一切使わない。原則として**「ルーム」**（`1,238ルーム`・`約26万ルーム` 等）を使い、くだけた地の文で言い換えるときは**「部屋」**を使う（「入室」「美容室」「教室」等の一般語は除く）。
7. **環境署名と投稿設定**: 全コミット・全 GitHub 投稿末尾に実行エージェント名の署名を付ける（モデル ID・`Co-Authored-By` 無し、PR は X 投稿指示がない限り `skip-post`）:
   ```text
   🤖 Generated with <Claude Code | Codex | Antigravity>
   Committed from: <hostname>:<作業ディレクトリ(~短縮)>
   ```
   （GitHub 投稿は `---` 区切りのうえ `Posted from:`）
