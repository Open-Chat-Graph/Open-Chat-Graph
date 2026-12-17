---
name: pr-guide
description: >-
  Open-Chat-Graph のリリース・マージ・PR 作成・環境署名スキル。
  変更区分（非ランタイム / ランタイム / クローラ等）に応じた最短反映フロー、skip-ci / skip-deploy / skip-post、
  一般向け PR タイトル/本文規約、3ツール共通の環境署名を扱う。
---

# PR・リリース・署名スキル

## 1. 変更区分別のリリース完遂フロー

変更の実態（ランタイムへの影響有無）に応じて、無駄な CI 待機や不要なデプロイ・キャッシュ全パージを省き、受け入れ基準を満たす最短経路で本番まで完遂する。

### A. 非ランタイム変更（`*.md`・`.agents/`・`.claude/`・ローカル Docker/Makefile・ワークフロー等）
- **目標**: サーバ再デプロイや Cloudflare キャッシュ全パージを起こさずに `stg` / `main` へ反映する。
- **手順**:
  - ローカルで構文・リンク・テストを検証したうえで、`stg` と `main` を fast-forward で直接 push するか、`skip-ci` + `skip-deploy` + `skip-post` ラベル付き PR でマージする（`ci.yml` / `deploy.yml` 側でも非ランタイム変更は自動スキップされる）。

### B. ランタイム変更（UI / API / バッチ / スキーマ / 依存パッケージ）
- **目標**: `stg` 実機検証を経て本番（`https://openchat-review.me`）へのデプロイ成功と正常応答まで自律完走する。
- **手順**:
  1. **ローカル検証**: 変更領域に応じた静的解析（`make phpstan`・`make css-check`）・単体テスト（`phpunit`）・ローカル動作確認を通す。
  2. **`stg` 反映と実機検証**:
     - 作業ブランチ → `base=stg` で PR 作成・マージ（クローリングや全体ルーティングに影響しない変更は `skip-ci:` タイトル先頭＋`skip-ci` ラベルで CI を省略し、`skip-post` ラベルを付与）。
     - `deploy.yml`（`IS_STG: true`）の `success` を確認後、`https://openchat-review-dev.me`（Basic 認証は `SecretsConfig::$stagingBasicAuth*`）で実機検証する（エッジキャッシュ残存時は `?v=<短縮SHA>` または `oc-infra` で stg パージ）。
  3. **統合 CI 検証（クローラ・ルーティング・フレームワーク同期・スキーマ・依存変更を含む場合）**:
     - `gh workflow run ci.yml --ref stg` を実行し、`completed` / `success` を確認する（`head=stg` の昇格 PR は自動 skip されるため、該当変更では昇格前に実行する）。
  4. **本番昇格とデプロイ完了確認**:
     - `stg` → `base=main` の昇格 PR を作成・マージ（X 投稿指示がない限り `skip-post` ラベル付与）。
     - `gh run list --workflow=deploy.yml --limit 4` → `gh run view <id> --json status,conclusion` で本番デプロイ（`IS_STG: false`）の `success` を見届ける。失敗時は原因を修正し再デプロイ成功まで自律復旧する。画面変更を伴う場合は完了報告に `stg` と本番の URL を添える（PR 本文へのスクショ添付は不要）。

---

## 2. ラベル・スキップ制御の仕様

| 指定 | 効果 | 運用基準 |
|---|---|---|
| `skip-post` ラベル | マージ後の X 自動投稿を抑止 | **全 PR デフォルト付与**（ユーザーから X 投稿指示があるときのみ外す。任意文面投稿は `x-post.yml`） |
| `skip-ci:` タイトル先頭 ＋ `skip-ci` ラベル | Mock クローリング CI（`ci.yml`）とデプロイ前 CI ゲートを省略 | 非ランタイム変更（自動判定あり）、またはクローリング・全体 URL 疎通に影響しない `stg` 向け PR で使用 |
| `skip-deploy` ラベル（または `skip-deploy:` タイトル） | サーバへの SSH デプロイと Cloudflare キャッシュパージを省略 | 非ランタイム変更（自動判定あり）、またはデプロイ不要の管理変更 PR で使用 |

※ `pr-title-prefix.yml` が `[STG]` / `[PROD]` をタイトル先頭に自動付与するため、再 push 時にも確実に効かせるにはラベル併用が最も確実。

---

## 3. PR タイトル・本文規約（一般ユーザー向け表現）

X 投稿時にそのまま告知文として読めるよう、**クラス名・メソッド名・変数名をタイトルに入れず、具体的な数値とユーザー/業務への影響で表現する**。

- Good: `perf: 日次データ更新処理の重複クエリを解消し処理時間を短縮（9〜11時間→1〜2時間）`
- Good: `fix: LINE側の仕様変更で実在ルームが誤削除される不具合を修正し、大量404時の安全弁を追加`
- 本文構成: (1) ユーザー・業務影響 → (2) 原因と仕組みの平易な説明 → (3) 主要変更箇所へのリンクと対処内容

---

## 4. 環境署名（全コミット・全 GitHub 投稿で必須）

関連する全リポジトリ（`Open-Chat-Graph`・`oc-infra` 等）のコミットと GitHub 投稿末尾に付与する（モデル ID・`Co-Authored-By` 不記載、ホームパスは `~` 短縮）:

**コミット末尾**:
```text
🤖 Generated with <Claude Code | Codex | Antigravity>
Committed from: <hostname>:<作業ディレクトリ>
```

**GitHub 投稿（PR 本文・issue・コメント）末尾**:
```markdown
---
🤖 Generated with <Claude Code | Codex | Antigravity>
Posted from: `<hostname>:<作業ディレクトリ>`
```
