# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## プロジェクト概要

オプチャグラフ (OpenChat Graph) — LINE オープンチャットの統計を毎時クロールし、ランキング・検索・成長グラフを提供する Web アプリ。

- 本番: https://openchat-review.me（日本語・MIT ライセンス）
- PHP 8.5 + 自作 MimimalCMS（軽量MVC・DI・生SQL）+ MySQL/MariaDB（主データ）+ SQLite（ランキング・統計）+ React（`frontend/`）
- 主要ディレクトリ: `app/`（MVC）・`shadow/`（フレームワーク本体）・`batch/`（cron/バッチ）・`shared/`（設定・DIバインド）・`storage/`（SQLite・多言語データ）

## 詳細ガイド（プロジェクトスキル）

手順・コマンド・書き方の詳細は `.claude/skills/` のスキルに分離してある。該当する作業を始める前に読む:

- **dev-env** — 環境の起動・操作（Docker/Makefile・Mock・Shared mode・Codespaces・CI・ポート一覧）
- **coding-guide** — 実装（ページ追加MVC・DBアクセス・スキーマ変更・DI/ServiceProvider・クローラ設定・フロントビルド・キャッシュ生成/genetop の詳細）
- **pr-guide** — PR・コミット（タイトル/本文の書き方・skip-ci/skip-post・デプロイ確認手順・署名の詳細）

## インフラ操作（oc-infra スキル・本人のみ）

GA4/GTM/Search Console/AdSense・Cloudflare・本番/stg の SSH・MySQL など、このリポの外側のインフラは
private リポ `oc-infra` をスキルとして登録して操作する（本人 pika-02-03 のみアクセス可。詳細は oc-infra の `SKILL.md`）:

```bash
git clone https://github.com/pika-02-03/oc-infra.git ~/repos/oc-infra
ln -sfn ~/repos/oc-infra ~/.claude/skills/oc-infra   # /oc-infra スキルとして登録
```

`batch/sh/prod-sync` の機密(`secrets/`)もこのリポから取得する（Makefile の `PROD_SYNC_CONFIG_URL`）。

## 必守ルール（憲法）

### 環境保護（最重要）

`.env` の `DATA_PROTECTION=true` は本番データを載せた環境。このとき **`make up-mock` / `make ci-test` など
mock環境を作り直す操作だけ**は、明示の指示なしに実行してはいけない（本番DBが飛ぶ）。

禁止はそれだけで、phpunit（`docker compose exec app vendor/bin/phpunit <path>`）や curl でローカルを叩く
検証は普通にやってよい。`DATA_PROTECTION=false` なら mock環境の操作も含め自由。

### MimimalCMS フレームワーク本体はこのリポで直接書き換えない

本体は composer パッケージ `pika-02-03/mimimalcms`（[MimimalCMS](https://github.com/pika-02-03/MimimalCMS)）で管理し、
このリポには同じ配置でコピーしてコミットしている（本番は vendor ではなくこのコピーで動く）。
ここで直接書き換えても、次の `composer update` でパッケージの内容に上書きされて消える。

- 同期で上書きされる（直接編集しない）: `shadow/` 配下すべて、`shared/MimimalCMS_ExceptionHandler.php` / `_HelperFunctions.php` / `_Enums.php`、`shared/Exceptions/`
- 編集可（アプリ側）: `shared/MimimalCmsConfig.php`（DIバインド・`$httpErrors` 等の拡張点）、`shared/MimimalCMS_Settings.php`、`shared/bootstrap.php`、`app/` 配下すべて
- 横断的な振る舞いはまずアプリ側の拡張点で実現する（拡張点の一覧は coding-guide）
- 本体を直す必要があるときは MimimalCMS リポで直してテスト・タグ push → このリポで
  `docker compose exec app composer update pika-02-03/mimimalcms` で同期し、`composer.lock` とコピーをまとめてコミットする（手順は coding-guide）

### Repository は必ず Interface とセットで作る

新規 Repository は必ず `XxxRepositoryInterface` を作り `/shared/MimimalCmsConfig.php` で DI バインドする。
具象クラスを直接 use／type-hint しない。ストレージ差し替え（SQLite↔MySQL 等）・テスト用モック化を容易に
するため（具象直結による影響拡大が実際に起きた）。

### 接続先ポート・URL は必ず .env を見る

curl・ブラウザ確認の前に `.env` の `HTTPS_PORT` / `WEB_PORT` 等を確認する。8443 はデフォルト値に
すぎず、shared mode や複数インスタンスでは別ポートになる。ハードコードされたポートを信用すると
別リポのインスタンスを見て「コードが効かない」と誤診する（実際に起きた）。

### スキーマ変更は setup/schema/mysql/*.sql の編集だけ

テーブル・カラムを追加したいときはスキーマ SQL を編集するだけ。デプロイ時に
`batch/exec/sync_mysql_schema.php` が不足分を「追加だけ」自動反映する（削除・型変更はしない）。
`deploy.yml` もコードも触らない。dry-run・注意点は coding-guide と `app/Services/Schema/README.md`。

### ドキュメント・スキルを実態と同期する

CLAUDE.md と `.claude/skills/` は実装・環境と対の正本ドキュメント。コマンド・ポート・ディレクトリ構成・
CI/デプロイの挙動など実態を変えたら、対応する記述も同じ PR で更新して齟齬を残さない。

### キャッシュ生成を足したら genetop・ドキュメントを同期する

- 毎時・日次 cron にキャッシュ生成を追加したら、必ず管理画面 genetop からも全ルーム一括再生成（全件）できるようにする（毎時/日次は一部の部屋しか回らず、genetop が無いとデプロイ後に全件バックフィルできない）
- ページ系キャッシュ（`oc_page_cache`・おすすめ `.dat`・毎時/日次 cron フロー）を変えたら、`README.md` の生成アーキテクチャ図と `app/Views/admin/log_index.php` を同時に対で更新する（正本ドキュメントの齟齬を残さない）

対象クラス・具体例は coding-guide。

### 依頼されたら本番リリースまで一気にやる

「やって」と言われたら、実装・PR・stg デプロイ・本番デプロイまで通しで進める。途中で止めて指示を待たない。
**stg に出たところで OK を聞かない**（「いちいち聞くな」と本人指示）。stg は自分で検証し、問題なければそのまま
本番（stg→main 昇格 PR）へ進む。画面が変わる変更なら、完了報告に stg と本番の確認用 URL を添える。

**X（SNS）への自動投稿はデフォルトで行わない**。PR には常に `skip-post` を付ける（ラベル＋可能ならタイトル）。
投稿したいときはユーザーがそう言うので、こちらから毎回聞く必要はない。

本番デプロイは Deploy job（`deploy.yml`）が success になるまで見届けてから完了と報告する。
本番・stg への SSH は、依頼された作業に必要なら行ってよい（自発的な調査目的では入らない）。

### PR・コミット

- `docker compose`（スペース区切り）を使う。`docker-compose` は不可
- PR タイトルは一般人に伝わる書き方（コード用語を避け、具体数値と業務影響。X 投稿するときそのまま本文になる）
- **stg 向け PR は、cron のクローリング処理に影響しない変更なら常に skip-ci**（CI は Mock クローリングのテストなので、
  そこに関係しない変更を待つ意味がない）。確実に効かせるため PR タイトルを `skip-ci:` 始まりにする
- **PR には常に `skip-post` ラベルを付ける**（X 自動投稿はデフォルト無効。投稿するのはユーザーが明示したときだけ）
- **本番へ上げる前に CI を手動実行して success を確認してからマージする**（`gh workflow run ci.yml --ref stg`）。
  昇格 PR（head=stg）は CI が自動 skip され、デプロイ側のゲートも skipped を通すので、手動実行しないと
  一度もテストされないまま本番へ出てしまう
- 全コミット・全 GitHub 投稿（PR本文・issue・コメント）の末尾に環境署名を付ける（`Co-Authored-By` は付けない。他リポにも適用）:

  ```
  🤖 Generated with Claude Code
  Committed from: <hostname>:<作業ディレクトリ(~短縮)>
  ```

  GitHub 投稿では `Committed from:` を `Posted from:` にし、本文と `---` で区切る。

撮り方・skip-ci の例外・デプロイ確認手順など詳細はすべて pr-guide。
