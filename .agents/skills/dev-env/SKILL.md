---
name: dev-env
description: >-
  Open-Chat-Graph のローカル開発環境・Docker/Makefile・検証コマンド・CI 仕様スキル。
  .env ポート確認、基本/Mock/Shared mode、本番ミラー同期（prod-sync）、PHPUnit/PHPStan/CSS 検査、CI 構成を扱う。
---

# 開発環境・検証スキル

## 1. 環境状態の把握（最初に確認）

```bash
grep -E '^(HTTPS_PORT|WEB_PORT|PHP_MY_ADMIN_PORT|LINE_MOCK_PORT|MYSQL_PORT|DATA_PROTECTION)=' .env
make show
```

- **ポート契約**: ローカル `curl`・ブラウザ確認・フロント HMR プロキシは必ず `.env` の `HTTPS_PORT`（既定 `8443`、Shared mode 等では `9443` / `10443` 等）を使う。
- **データ保護契約**: `DATA_PROTECTION=true` は本番ミラー DB が載っている状態。DB を再作成する `make init*` / `make up-mock` / `make ci-test` は明示指示なしに実行しない。

## 2. コマンド早見表（`docker compose` 使用）

```bash
# 検証・ビルド（DATA_PROTECTION=true でも常時実行可）
make phpstan                                              # PHPStan (v2.1) 静的解析
make css-check                                            # tokens.css 外の色リテラル検査
docker compose exec app vendor/bin/phpunit <path>         # PHPUnit 単体テスト
docker compose exec app composer mimimalcms-check         # フレームワークコピー一致検査
make build-frontend                                       # frontend/* 全ビルド（個別: :ranking / :oc-app / :all-room-stats）

# 起動・運用（down / restart / rebuild / ssh は起動中モードを自動判定）
make up / up-cron               # 基本環境（実 LINE 接続。Xdebug は ENABLE_XDEBUG=1 make up）
make up-mock                    # Mock 環境（line-mock-api 同梱、DATA_PROTECTION=false 時）
make up-shared / down-shared    # Shared mode（別チェックアウトの MariaDB/storage を共有）
make down / restart / rebuild / ssh / cert
make cron / cron-stop           # 毎時クロール自動実行（:30 ja / :35 tw / :40 th）

# 初期化（DATA_PROTECTION=false 時のみ）・本番ミラー同期（要 oc-infra）
make init / init-y / init-y-n
make sync-setup / sync-update   # 本番データの初回フル同期 / rsync 差分同期 + sqlapi.db 再構築
```

## 3. 環境モード別の特性

- **Mock 環境（`docker-compose.mock.yml`）**: コンテナ間は `http://line-mock-api`、ホストからは `http://localhost:${LINE_MOCK_PORT}`。件数・遅延・時間進行は `.env`（`MOCK_*`）と `docker/line-mock-api/.env.mock` で制御。10万ルーム規模の連続クロール検証は `./test-cron.sh`。
- **Shared mode（`docker-compose.shared.yml` / `README.shared.md`）**: 別ディレクトリの本番ミラー済みリポの DB・`storage/`・`public/comment-img` を共有マウントし、`storage/translation.json` とコードだけを自ツリーで動かす並列検証モード（`.shared.local.mk` に参照先を保持、`DATA_PROTECTION=true`）。
- **Codespaces（`.devcontainer/`）**: Ubuntu + Docker-in-Docker + `mkcert`。初回 `make init-y && make up-mock` で起動。

## 4. CI / CD ワークフローの実仕様

- **`.github/workflows/ci.yml`**:
  - 非ランタイムファイル（`*.md`・`.agents/`・`.claude/` 等）のみの変更 PR、および `skip-ci` ラベル / `skip-ci:` タイトル / `head=stg` の PR は自動スキップされる。
  - 実行内容: `composer dump-autoload --optimize`（全クラスリンク検証）→ `composer mimimalcms-check` → 変更フロントエンドの Vite ビルド → `test-ci.sh -y`（Mock クロール）→ `test-urls.sh` → `check-error-log.sh`。
  - **注意**: `phpunit`・`phpstan`・`css-check` は CI に含まれないため、コード変更時は必ずローカルで実行して受け入れ基準を満たすこと。
- **`.github/workflows/deploy.yml`**:
  - 非ランタイムファイルのみの変更 PR、および `skip-deploy` ラベル / `skip-deploy:` タイトルの PR はデプロイと Cloudflare パージを自動スキップする。
  - ランタイム変更のマージ時は `git reset --hard` → `composer install --no-dev --optimize-autoloader` → SQLite 初期化 → `sync_mysql_schema.php` → フロント成果物転送 → Cloudflare 全パージ → `post-deploy-smoke.sh` → Discord 通知（＋`skip-post` 無しなら X 投稿）を実行する。
