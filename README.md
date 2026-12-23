# EC RELATE BLOCKS

## EC連携設定から作成するPlayground体験

「ツール → EC連携設定 → Playground」で、EC用体験の作成・更新・起動を行います。商品一覧のパターンまたはテンプレートを選び、カートが作品外にある場合だけダイアログの取得元テンプレートを指定します。「ログイン用テンプレート」「会員登録用テンプレート」で、それぞれ対応するフォームブロックを1つ含むテンプレートを選択します。フォーム部分だけを同梱し、元のヘッダーと背景アニメーションは除外します。選択内容は作成・更新の成功時に保存され、次回も表示されます。旧設定では会員画面の取得元が未選択になるので、更新時に指定してください。未選択・不適切な指定で更新が失敗しても、既存の体験データは変更しません。作成操作はローカル環境の管理者専用です。

EC用の生成・商品コピー・会員画面の同梱・起動入口は本プラグインが担当します。ZIP生成、必要なプラグインや画像の梱包、作品の取り込みにはITMAR Showroom Kitの共通機能を使うため、同プラグインも有効にします。ITMARショールーム画面でのEC専用操作は不要です。既存の体験URLと作成済みのデータはそのまま利用できます。

Kitが起動前に`ITMAR_EC_DEMO_MODE=true`を定義したPlaygroundだけでは、同期済み商品から作ったローカル商品・WordPressの体験用会員・会員ごとのローカルカートを使用します。通常のShopifyコントローラー、商品同期キュー、顧客登録、Webhookは起動しません。外部HTTP・メールを遮断し、購入手続きは体験内の注文確認で終了します。実ストアの認証情報・実ID・顧客は配布しません。環境を初期化すると変更も消えます。

この定数は通常のサイトには定義しません。通常サイトのShopify連携は従来どおりです。体験用モードはリクエストやブロック属性から有効にできません。Kitの一般配布Bundleには公式ZIPと開発中コードの一致が必要なので、製品の公式リリース前はローカルの開発確認用Bundleで検証します。

WordPress の商品ページを Shopify（在庫＋決済）と連携する Gutenberg ブロックプラグイン。

---

## 概要

EC RELATE BLOCKS は、WordPress サイトに Shopify のヘッドレス購買フローを組み込むための **2つの Gutenberg ブロック**を提供します。

- **`itmar/product-block`**
  - WordPress の投稿タイプを Shopify 商品と連携します。
  - 連携対象の投稿が公開／更新されると、（設定と権限に応じて）Shopify 側の商品データの作成／更新を行います。
  - WordPress を **コンテンツ（商品紹介ページ）層**、Shopify を **コマース（在庫＋決済）層**として運用する設計です。

- **`itmar/cart-block`**
  - Shopify Storefront API の Cart を利用したカート UI を提供します。
  - 購入手続きは Shopify Checkout へ遷移して完了します。

### 商品投稿からの登録・更新

- 連携対象の投稿を公開すると、未接続ならShopify商品を新規作成し、接続済みなら商品名と説明（WordPressの抜粋）を更新します。連続保存は同じ投稿のキューへ集約し、通常は約1分後に処理します。WP-Cronが動くためのアクセスまたは外部Cronが必要です。
- 価格・定価・在庫はShopifyを正とし、既存商品の更新では送りません。新規作成時のみ、`prices_sales_price`・`prices_list_price`・`quantity` に入力済みの値を初期値に使います。価格未入力の商品はShopifyの下書きとして作成します。
- 新規作成時のチャネル公開後は、Shopify側の公開状態・公開先を維持します。WordPressを下書きやゴミ箱に戻しても、Shopify商品を削除・非公開にはしません。
- アイキャッチと管理画面で選択したACF/SCFの画像・ギャラリーフィールドをShopifyへ送信します。アイキャッチを先頭に、重複する画像IDを除いて送信します。ローカル画像が未設定ならShopifyの既存画像を保持し、画像がある場合は新画像のアップロード成功後に既存画像を置き換えます。設定保存前は従来の`gallery`を使用します。
- Shopifyからの取り込みでは、画像を順番にメディアへ登録し、先頭をアイキャッチ、残りをACFの`gallery`へ設定します。同じ画像は再利用し、全画像の取得成功後に設定を切り替えます。手動設定の画像や、前回の取り込み後にWordPress側で変更した画像は自動で上書きしません。既存の添付ファイルは削除しません。
- Shopifyの商品説明には、明示的に入力した抜粋と、ブロックをHTMLへ展開した本文をこの順で結合して送信します。抜粋が空なら本文だけを送ります。新規取り込み時はShopifyの商品説明を本文へ保存し、抜粋の自動複製は行いません。
- 「ツール → EC連携設定」の手動同期は方向別です。「Shopify → WordPress」はカタログの取り込み、「WordPress → Shopify」は対象投稿タイプの保存済み・公開済み投稿すべての作成・更新をキューへ追加します（下書き・非公開は対象外）。送信する画像フィールドはこの画面で複数選択し、投稿タイプごとに保存します。設定だけの保存も可能で、自動同期にも同じ選択を適用します。送信には通常の待機時間（原則1分）とWP-Cron処理を適用し、同じ商品の未処理ジョブは統合します。キューの状態に同期方向別の件数と最終実行日時を表示します。成功・失敗は直近の同期実行分、待機中・処理中は全件です。詳細は同期ログCSVで確認できます。画像フィールド選択は送信用であり、取り込み先は従来どおり`gallery`です。
- Shopifyからの同期は価格・在庫などの販売情報を更新し、既存のWordPress本文・タイトル・画像を上書きしません。
- 接続先ストアや商品IDが待機中に変わったジョブは実行しません。接続設定と対応付けを確認し、投稿を保存し直してください。

必要権限は、商品登録・更新の`write_products`、新規商品の販売チャネル公開の`read_publications`／`write_publications`、初期在庫を送る場合の`read_inventory`／`write_inventory`／`read_locations`です。同期結果とエラーは「ツール → EC連携設定」で確認できます。

開発時の送信テストは `php tests/product-sync.php` で実行できます。WordPressやShopifyへ接続せず、実際のコントローラーをインメモリの送受信先で検証します。

### 重要な考え方（推奨運用）

- 在庫と決済は **Shopify を正（source of truth）**として扱います。
- WordPress は **マーケティング／商品紹介コンテンツ**を正として扱います。
- 本プラグインは WordPress のページから Shopify Checkout へスムーズに誘導することに重点を置きます。

---

## セキュリティ／データ取り扱い（重要）

- **Admin API Token** と **Storefront API Token** は REST 経由で WordPress の **options にサーバーサイド保存**されます。  
  投稿コンテンツ（`post_content`）へ埋め込まれず、フロントエンド HTML へも出力されません。
- エディタ UI でも秘密情報トークンを **ブロック属性として永続化しない設計**です。トークンは `post_content` に保存されるべきではありません。

---

## ブロック概要

### itmar/product-block

サイトエディタ（テンプレート）に配置し、Shopify 接続と投稿タイプ連携を有効化します。

**サイト共通設定（ツール → EC連携設定 → サイト共通の接続設定）**

商品投稿タイプ・Shopifyドメイン・アプリの認証情報・ショップID・顧客認証用Client IDは、この管理画面で設定します。シークレット・トークンは再表示せず、入力欄を空のまま保存すると既存の値を維持します。明示的に削除を選んだ場合のみ削除します。

ブロックインスペクターには表示件数・表示項目・連動ID・デザインを残し、接続先は読み取り表示と管理画面へのリンクだけを表示します。エディターを開いてもサイト設定を保存しません。旧ブロックのHTML形式・属性は互換性のため保持しますが、実際の接続と認証にはサイト設定を使用します。既存サイトでは、現在のドメインに一致する旧ブロックのショップID・顧客認証用Client IDを、一意に決まる場合だけサイト設定へ移します。競合する場合は管理画面で確認します。

- Select Product Post Type（連携する投稿タイプ）
- Store Site URL（Shopify ドメイン）
- Shop ID（Customer Account API 用）
- Channel Name（販売チャネル／公開先名）
- Headless Client ID（Customer Account API の `client_id`）
- Admin API Token（サーバーサイド保存。投稿には保存しません）
- Storefront API Token（サーバーサイド保存。投稿には保存しません）
- 表示関連（表示フィールド選択、表示数、カートアイコンのメディアID 等）

---

### itmar/cart-block

カート UI を表示します。Shopify Storefront API の Cart を利用して以下を行います。

- カート作成／更新（行の追加・数量変更・削除）
- 合計金額の表示
- Shopify Checkout URL を取得し、決済へ遷移

---

## Shopify 側の準備（必須）

Shopify ストアと API 資格情報が必要です。

### 1) Admin API Access Token（商品／顧客の管理）

- Shopify アプリ（Custom app）を作成し、Admin API アクセストークンを発行します。
- 必要最小限の権限のみ付与してください。

### 2) Storefront API Access Token（商品／カート／Checkout）

- Shopify 側で Storefront アクセストークンを作成します。

### 3) Customer Accounts（Headless）（任意。ただし顧客ログインを使う場合は推奨）

- Shopify の新しい Customer Accounts / Customer Account API を有効化します。
- Shopify の “Headless”（販売チャネル）をインストールし、Customer Account API 用 OAuth の **Client ID** を取得します。
- **Shop ID** も必要です。

**Shop ID 取得のヒント**

`https://{your-shop-domain}/.well-known/openid-configuration` の `issuer` が  
`https://shopify.com/authentication/{shopId}` 形式なので、末尾が Shop ID です。

---

## インストール

### WordPress 管理画面から

1. 管理画面 →「プラグイン」→「新規追加」へ移動
2. “EC RELATE BLOCKS” を検索
3. インストールして有効化

### ZIP から

1. プラグインの `.zip` をダウンロード
2. 管理画面 →「プラグイン」→「新規追加」
3. 「プラグインのアップロード」をクリックし `.zip` を選択 →「今すぐインストール」
4. 有効化

---

## クイックスタート（推奨手順）

### 1) 接続設定を行う

- サイトエディタを開きます。
- グローバルテンプレート（例：ヘッダー、またはサイト全体で使うテンプレート）に `itmar/product-block` を配置します。
- 「ツール → EC連携設定 → サイト共通の接続設定」で以下を入力します:
  - Shopify ドメイン（Store Site URL）
  - Channel Name（例：Online Store）
  - Headless Client ID / Shop ID（顧客ログイン利用時）
  - Admin API Token / Storefront API Token（WordPress options に保存）

### 2) 連携する投稿タイプを選ぶ

- 「ツール → EC連携設定」で商品投稿タイプ（例：`goods`）を選択します。

### 3) カートを追加する

- カート UI を表示したいテンプレート／ページに `itmar/cart-block` を配置します。

### 4) 商品投稿を公開する

- 選択した投稿タイプの投稿を作成／編集し、公開／更新します。
- これにより（設定に応じて）Shopify 側の商品作成／更新が行われます。

---

## FAQ

### このプラグインは WordPress 上でカード情報を処理しますか？

いいえ。決済は Shopify Checkout で行われます。本プラグインはカード情報を処理・保存しません。

### API トークンはどこに保存され、閲覧者に露出しますか？

トークンは WordPress の options にサーバーサイド保存されます。投稿コンテンツに埋め込まれず、フロントエンド HTML にも出力されません。

### Shopify Webhook は必要ですか？

現行バージョンでは不要です。  
在庫・決済は Shopify を正として扱い、必要に応じて Shopify から最新情報を取得する設計です。  
Webhook は将来的にキャッシュ無効化等の用途でオプション機能として追加される可能性があります。

### Shopify 側の在庫／価格変更は WordPress に即時反映されますか？

デフォルトでは Shopify を正として扱います。WordPress 側へ即時反映が必要な場合、短いキャッシュ設計や Webhook の導入（上級者向け）が一般的です。

### 顧客ログイン（Headless）には Shopify 側で何が必要ですか？

新しい Customer Accounts と Headless Client ID が必要です。ログインは OAuth 2.0 Authorization Code + PKCE を利用します。

---

## スクリーンショット（例）

1. サイト共通のEC接続設定とブロックの表示設定
2. 商品一覧／商品カードの出力例
3. カートブロック UI
4. Shopify Checkout への遷移例
5. （任意）顧客ログイン（Headless）フロー

---

## 更新履歴

### 0.1.0

- 初回リリース
- 商品ブロック（投稿タイプ連携＋Shopify連携）
- カートブロック（Storefront Cart＋Checkout 遷移）
- Customer Accounts（Headless）連携サポート

---

## 関連リンク

- ec-relate-blocks: GitHub  
  https://github.com/itmaroon/ec-relate-bloks
- block-class-package: GitHub  
  https://github.com/itmaroon/block-class-package
- block-class-package: Packagist  
  https://packagist.org/packages/itmar/block-class-package
- itmar-block-packages: npm  
  https://www.npmjs.com/package/itmar-block-packages
- itmar-block-packages: GitHub  
  https://github.com/itmaroon/itmar-block-packages

---

## 開発者向けメモ

1. PHP クラス管理は Composer を利用しています。  
2. 共通の関数／コンポーネントは npm パッケージとして公開し、他プラグインでも再利用しています。

---

## 外部サービス（External Services）

本プラグインは EC 機能提供のため、Shopify（外部サービス）へ通信します。

### サービス提供者

- Shopify

### 利用する API（有効化した機能／設定により異なります）

- Shopify Admin API（商品／顧客の管理）
- Shopify Storefront API（商品／カート／Checkout）
- Shopify Customer Account API / OAuth エンドポイント（任意：顧客ログイン）

### Shopify へ送信されるデータ

- ストアドメイン、チャネル名、API 資格情報（サーバーサイド）
- 商品作成／更新に必要な商品データ（タイトル、説明、画像、販売価格、定価、在庫数）
  - タイトルは投稿データのタイトルが送信される
  - 説明は投稿データの明示的な抜粋と本文を結合して送信する（空の抜粋から自動生成した文章は加えない）
  - 画像はアイキャッチと、EC連携設定で選択した画像・ギャラリーフィールドの画像を送信する。設定保存前は従来のgalleryフィールドを使用する。
  - 販売価格はACFカスタムフィールドでprcesグループが設定され、そのメンバーとしてsales_priceが設定されているときはその価格
  - 定価は上記のグループにlist_priceが設定されている場合はその価格
  - 在庫数はACFカスタムフィールドでquantityが設定されているときは、その数量が初期値として設定されるが、Shopifyでの販売履歴は反映されないので、初期設定以外では使用しないようにすること
- カート行情報（バリアントID、数量）
- 顧客認証・本人性連携（OAuth のコード交換、customer access token 等：有効化時）

### 送信タイミング

- 設定保存時（管理者のみ）
- 商品／カート機能の表示やカート操作時
- WordPress 投稿の変更に基づいて Shopify 商品を作成／更新する時
- 顧客認証（有効化時）

### 重要

- 決済処理は Shopify が担当します。
- Shopify の利用規約・プライバシーポリシーをご確認ください:  
  https://www.shopify.com/legal/terms  
  https://www.shopify.com/legal/privacy
