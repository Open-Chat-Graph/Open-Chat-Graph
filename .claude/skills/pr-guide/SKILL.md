---
name: pr-guide
description: PR・コミット作法の詳細。タイトル/本文の書き方（一般人向け・用語の言い換え）、stg 確認から本番昇格までの進め方、skip-ci/skip-post の挙動と例外、本番デプロイの確認手順、環境署名フォーマット。PR 作成・コミット・マージ・デプロイ確認の前に読む。
---

# PR・コミットガイド

> 前提: CLAUDE.md の必守ルール（本番リリースまで通しで進める・署名・skip-ci / skip-post デフォルト方針）に従う。本ガイドはその具体的な手順と書き方。

## UI を変えた PR にスクリーンショットは貼らない

CLI から GitHub の画像 CDN へ直接アップロードできず、人手のドラッグ&ドロップが必要になって手が止まるため、
**PR 本文へのスクショ添付は求めない**（2026-07-26 ユーザー指示）。見た目の確認は stg の URL を提示して
ブラウザで見てもらう形に一本化する。スクショホスティング用のブランチも作らない。

見た目を自分で確認したいときは headless Chrome で実環境（`.env` の `HTTPS_PORT`）を開いて撮ればよいが、
それは自分の検証用であって PR に貼るものではない。

## stg で自分で検証してから本番へ（ユーザーに OK は聞かない）

1. 作業ブランチ → **base=stg** で PR を出し、CI(test) が pass したらマージする
2. stg の Deploy job が success になったら、**自分で stg を検証する**（ユーザーに確認を求めて止まらない。画面が変わるなら完了報告に URL を添える）
   - 確認はハードリロードか `?v=<短縮SHA>` 付き URL で行う。stg の Deploy は Cloudflare パージ用の secrets（`STG_CLOUDFLARE_*`）が未設定だとパージをスキップし（ログに warning）、HTML の `Last-Modified` も毎時 cron まで変わらないため、古い HTML がエッジ/ブラウザに残り得る。必要なら oc-infra の手順で stg ゾーンを手動パージする
   （stg は Basic 認証あり。`SecretsConfig::$stagingBasicAuthUser` / `$stagingBasicAuthPassword`）
3. 検証が済んだら stg→main の昇格 PR を作り、**test が success になってからマージ**する
   （待たずにマージすると本番デプロイの CI ゲートが落ちる）
4. 本番 Deploy job が success になるまで見届けてから「完了」と報告する

マージ＝デプロイ成功ではない（別 PR が `deploy.yml` 等に残した不整合で本番デプロイだけが落ちることがある）。

- main マージ後、`gh run list --workflow=deploy.yml --limit 4` で該当 Deploy run を特定し、`gh run view <id> --json status,conclusion` を completed/success までポーリングする。本番かどうかの確実な見分け方は env `IS_STG: false`（run タイトルの `[PROD]` は `pr-title-prefix.yml` が main 向け PR タイトルに自動付与したもの）。
- 失敗したら原因を直して再デプロイし、success を確認してから報告する。

## 環境署名（全コミット・全 GitHub 投稿）

GitHub に投稿する本文（PR 本文・issue・PR/issue コメント等）の**末尾**に、区切り線を入れて以下の署名ブロックを付ける。どのマシン・ディレクトリから投稿されたかを残すため。

```markdown
---
🤖 Generated with Claude Code
Posted from: `<hostname>:<作業ディレクトリ>`
```

- `<hostname>` は `hostname`、`<作業ディレクトリ>` は `pwd` の値だが**ホームディレクトリは `~` に短縮**する（例: `/home/user/repos/Open-Chat-Graph` → `user-B550M-Pro4:~/repos/Open-Chat-Graph`）
- モデル ID は書かない（Claude Code 側の方針でリポジトリへ残す成果物にモデル識別子を入れられないため。以前の署名には入っていたが現在は不可）
- **コミットメッセージにも毎回 環境署名を入れる**（PR/issue/コメント本文だけでなく、全コミット）。末尾に署名2行を付ける。`Co-Authored-By: Claude ...` は 🤖 行と重複するので**付けない**（全廃）:

  ```
  <コミット本文>

  🤖 Generated with Claude Code
  Committed from: user-B550M-Pro4:~/repos/Open-Chat-Graph
  ```

  - hostname・ディレクトリの書き方は上記と同じ（ホームは `~` 短縮、リポごとに実ディレクトリを書く）。
  - **このルールは infra リポ(oc-infra)など他リポのコミットにも全て適用する**。

## タイトルの書き方

**IMPORTANT**: PR タイトルは SNS に自動投稿されるため、一般人に伝わる書き方にする。

❌ BAD:

```
perf: dailyTask処理時間の大幅短縮とタイムアウト問題の解決
fix: getMemberChangeWithinLastWeekCacheArray()の重複実行を防止
```

✅ GOOD:

```
perf: 日次データ更新処理のタイムアウト問題を解決（9〜11時間→1〜2時間）
fix: 統計データ抽出クエリの重複実行を防止してDB負荷を軽減
```

ガイドライン:

- コード用語（クラス名・メソッド名・変数名）を避ける
- 具体的な数値を入れる（処理時間・データ量）
- 技術詳細ではなく業務影響を説明する

## 本文の書き方

構成:

1. 業務・ユーザーへの影響から始める
2. 技術的な問題を平易な言葉で説明する
3. 該当コード箇所へリンクする
4. 実装の詳細を書く

例:

```markdown
## 問題の概要

オープンチャットの日次データ更新処理が9〜11時間かかり完了しない

### 具体的な問題

全statisticsテーブル（8700万行）から「メンバー数が変動している部屋」を抽出する処理が、
以下の2箇所で重複実行されている:

- クローリング対象の絞り込み処理 ([`DailyUpdateCronService::getTargetOpenChatIdArray()`](link))
- ランキング用キャッシュ保存処理 ([`UpdateHourlyMemberRankingService::saveFiltersCacheAfterDailyTask()`](link))

## 対処内容

クエリ結果をプロパティに保存し、2回目で再利用
```

### 用語の言い換え

- dailyTask → オープンチャットの日次データ更新処理（毎日23:30実行）
- hourlyTask → オープンチャットの毎時ランキング更新処理（毎時30分実行）
- getMemberChangeWithinLastWeekCacheArray → 統計データ抽出処理（メンバー数が変動している部屋を取得）

## skip-ci / skip-post

### skip-ci

CI Test (`ci.yml`) は Mock 環境のクローリング＋URLテストのみで、**phpunit は実行しない**。
これらが意味を持たない変更（typo・ドキュメント・デプロイ時にだけ動くロジック等）では CI を飛ばせる:

- PR に `skip-ci` ラベルを付ける
- または PR タイトルを `skip-ci:` 始まりにする（例: `skip-ci: Fix typo in README`）

**デフォルト方針（stg 向けは基本 skip-ci・本番前に手動 CI）:**

CI(`ci.yml`)がやっているのは Mock 環境のクローリングと URL テストだけ。つまり **cron のクローリング処理に
影響しない変更では、CI の完走を待つ意味がない**。そのため:

- **stg 向け PR は、クローリング周りに影響しない変更なら常に skip-ci にする**（View/CSS/JS・ドキュメント・
  管理画面・クローリングを経由しないページ追加など）。確実に効かせるため **PR タイトルを `skip-ci:` 始まりにする**
  （ラベルだけは PR 作成時にレースして効かないことがある。既存 PR に後付けする場合は、ラベルを
  付けてから次の push をすると `synchronize` で再評価されて効く）
- **本番へ上げる直前に CI を手動実行し、success を確認してから昇格 PR をマージする**:

  ```bash
  gh workflow run ci.yml --ref stg
  gh run list --workflow=ci.yml --limit 1   # run id を取って completed/success までポーリング
  ```

  手動実行（`workflow_dispatch`）では skip 判定が効かず、必ず本体のテストが走る（skip 判定は
  `github.event_name == 'pull_request'` のときだけ）。

**なぜ本番前の手動実行が要るか（重要）:**
`ci.yml` は **head が `stg` の PR を無条件で skip する**（`[ "$HEAD" = "stg" ]`）。つまり stg→main の昇格 PR では
CI が実質走らない。さらに `deploy.yml` の「Check CI status」ゲートは `success` だけでなく **`skipped` も通す**。
結果として、手動実行しない限り一度もテストされないまま本番へ出てしまう。

注意: stg/main 向け PR はタイトル先頭に `[STG]`/`[PROD]` が自動付与される（`pr-title-prefix.yml`）ため、
付与後の push ではタイトル判定が効かなくなる。確実なのは「タイトル `skip-ci:` 始まり（opened 時に判定される）
＋ `skip-ci` ラベル（deploy ゲート用）」の併用。

**例外（PHP を触っていなくても skip-ci を付けない）:**

- ルーティング・ページ表示に影響しうる View テンプレート/JS の変更（URLテストで表示崩れ・500 を拾える）
- mock 環境・クローラ設定・依存（composer/npm）・CI 設定(`ci.yml`/`docker-compose.ci.yml`)自体の変更
- 挙動への影響に少しでも不安がある変更

**skip-ci 使用時の挙動:**

- CI テスト（`ci.yml` の Mock クローリング＋URLテスト）がスキップされる
- `deploy.yml` の「Check CI status」ゲートも飛ばされる（CI 成功を要求しなくなる）
- **デプロイは止まらない**。PR がマージされれば deploy job は通常どおり走り、stg/本番へ反映される
  （deploy job の発火条件はマージ/手動実行だけで、skip-ci はデプロイを止めない）
- 補足: `stg` を head にした PR は skip-ci 無しでも CI が自動スキップされる（`ci.yml`）

### skip-post

マージ後の X (Twitter) 自動投稿だけをスキップする（CI とデプロイは走る）:

- PR に `skip-post` ラベルを付ける
- または PR タイトルを `skip-post:` 始まりにする（例: `skip-post: Internal configuration update`）

**デフォルト方針: 全 PR に `skip-post` を付ける（X 自動投稿はしない）。**
投稿したいときはユーザーがそう言うので、毎回確認する必要はない。ユーザーから投稿指示があった PR でだけ
`skip-post` を外す。

`skip-ci` と併用するときの付け方（タイトル先頭は 1 つしか使えない）:

- タイトルは `skip-ci:` 始まりにする（CI の判定は PR opened 時のタイトルで行われるため、こちらを優先）
- `skip-post` は**ラベルで付ける**（X 投稿の判定はマージ時に評価されるのでラベルで確実に効く）
- 両方ラベルも付けておくと、`[STG]`/`[PROD]` の自動プレフィックス付与後もゲートが確実に効く

### 任意テキストのX投稿（PRマージ形式ではない普通の投稿）

`.github/workflows/x-post.yml`（workflow_dispatch）に `text` を渡して実行すると、
@openchat_graph に任意の本文をそのまま投稿できる（`\n` は改行に変換される）。
告知・紹介など「PRマージのお知らせ」形式にしたくない投稿はこちらを使う。
URL を含めると X API の従量課金が上がる（URL 無し $0.015 / 有り $0.20）。投稿はユーザー指示があるときだけ。
