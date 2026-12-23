=== ITMAROON EC RELATE BLOCKS ===
Contributors:      itmaroon
Tags:              shopify, ecommerce, checkout, inventory, cart
Requires at least: 6.4
Tested up to:      7.1
Stable tag:        3.1.1
Requires PHP:      8.2
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

Gutenberg blocks that connect WordPress product pages to Shopify (inventory + checkout) using Shopify APIs.

== Description ==
ITMAROON EC RELATE BLOCKS provides two Gutenberg blocks to integrate a headless Shopify commerce flow into a WordPress site:

* `itmar/product-block`
  - Links a WordPress post type to Shopify products.
  - Published posts without a Shopify product ID are queued for creation as new Shopify products.
  - Posts with an existing Shopify product ID are verified against Shopify without overwriting the shared product from an individual WordPress site.
  - Designed for WordPress as the content layer (product pages) while Shopify remains the commerce layer (inventory + checkout).

* `itmar/cart-block`
  - Provides a cart UI powered by Shopify Storefront API Cart.
  - Sends shoppers to Shopify Checkout to complete payment.

Important concept (recommended operation):
* Shopify is the source of truth for inventory and checkout.
* WordPress is the source of truth for marketing/product content.
* This plugin focuses on a smooth purchase flow from WordPress pages to Shopify Checkout.

=== Security / Data Handling (Important) ===
* Admin API Token and Storefront API Token are saved server-side in WordPress options via REST and are NOT embedded into post content or rendered into front-end HTML.
* The editor UI no longer persists secret tokens as block attributes. Tokens should never be stored in post_content.

== Block Overview ==
= itmar/product-block =
Use this block in the Site Editor (template) to enable Shopify connection and product linkage for a selected post type.

Site-wide connection settings (Tools → EC Integration Status):
* Select Product Post Type
* Store Site URL (Shopify domain)
* Shop ID (for Customer Account API)
* Channel Name (publication / sales channel display name)
* Headless Client ID (Customer Account API client_id)
* Admin API Token (saved server-side; not stored in post content)
* Storefront API Token (saved server-side; not stored in post content)
Display controls (fields selector, display count, cart icon media ID, etc.) remain in the block Inspector. Blocks read site settings and never save connection settings when opened. Existing serialized blocks stay compatible; runtime rendering and customer authentication use the site connection.

= itmar/cart-block =
Use this block to show the cart UI. It uses Shopify Storefront API Cart endpoints to:
* Create/update cart lines
* Show totals
* Provide a Checkout URL for completing purchase in Shopify Checkout

== Shopify Setup (Required) ==
You need a Shopify store and API credentials.

1) Admin API Access Token (for product/customer management)
* Create a Shopify app (Custom app) and generate an Admin API access token.
* Grant only the minimum required permissions.

2) Storefront API Access Token (for product/cart/checkout flow)
* Create a Storefront access token in Shopify.

3) Customer Accounts (Headless) (optional but recommended if you enable customer login)
* Enable the new Customer Accounts / Customer Account API in Shopify.
* Install Shopify “Headless” (sales channel) and obtain the “Client ID” used for OAuth (Customer Account API).
* You will also need the “Shop ID”.
  - Tip: You can derive Shop ID from the issuer value in:
    https://{your-shop-domain}/.well-known/openid-configuration

== Installation ==
1. From the WordPress admin panel, go to “Plugins” → “Add New”.
2. Search for “EC RELATE BLOCKS”.
3. Install and activate the plugin.

OR…

1. Download the plugin .zip.
2. In WordPress admin, go to “Plugins” → “Add New”.
3. Click “Upload Plugin”, select the .zip file, then “Install Now”.
4. Activate the plugin.

== Quick Start (Recommended Workflow) ==
1) Configure connection settings
* Open the Site Editor.
* Add `itmar/product-block` to a global template (e.g., Header, or a dedicated template used site-wide).
* In Tools → EC Integration Status → Site connection settings, enter:
  - Shopify domain (Store Site URL)
  - Channel Name (e.g., “Online Store”)
  - Headless Client ID / Shop ID (if using customer login)
  - Admin API Token and Storefront API Token (saved to WordPress options)

2) Choose the linked post type
* In Tools → EC Integration Status, select your product post type (e.g., “goods”).

3) Add the cart
* Add `itmar/cart-block` to a template/page where you want the cart UI to appear.

4) Publish product posts
* Create or edit posts in the selected post type.
* Publish/update them to trigger Shopify-side creation/update (based on your configuration).

== Frequently Asked Questions ==
= Does this plugin process credit card data on my WordPress site? =
No. Checkout is handled by Shopify Checkout. This plugin does not process or store card data.

= Where are API tokens stored? Are they exposed to visitors? =
Tokens are stored server-side in WordPress options. They are not embedded into post content and are not printed into front-end HTML.

= Do I need Shopify Webhooks? =
Not in the current version.
This plugin is designed so that Shopify remains the source of truth for inventory/checkout, and the site can fetch the latest values from Shopify when needed.
Webhooks may be added later as an optional feature (e.g., cache invalidation or advanced sync).

= Can Shopify changes (inventory/price) instantly update WordPress pages? =
By default, Shopify remains the source of truth. If you need near real-time reflection on WordPress pages, you typically use short-lived caching or add Webhooks (advanced setup).

= What do I need from Shopify to enable customer login (Headless)? =
You need the Customer Account API (new Customer Accounts) enabled and a Headless Client ID. The login flow uses OAuth 2.0 Authorization Code with PKCE.

== Screenshots ==
1. Site-wide EC connection settings and block display controls
2. Product listing / product card output (example)
3. Cart block UI
4. Checkout button redirecting to Shopify Checkout
5. (Optional) Customer login flow (Headless)

== Changelog ==
= 3.1.1 =
- Improved: rebuilt with the latest shared packages (itmar-block-packages 3.4.0). No configuration changes are required.

= 3.1.0 =
- Added support for Shopify apps created in the Dev Dashboard: the Admin API token is issued with the client credentials grant when no fixed token is saved. Client ID and client secret can be entered in the settings.
- Settings are saved even when a required field is missing (the missing fields are reported), a store domain typed with "https://" is accepted, and an empty token keeps the saved one.
- Carts are now created with the store's country code, so a cart made from a development machine is no longer treated as a US cart (which dropped the quantity to 0 for stores selling only in other markets).
- Customers: a Shopify customer is created with the WordPress first and last name before the identity check, an existing customer is linked by e-mail, and failures return clearer reasons.
- Product synchronization targets ACTIVE products instead of products published to the Online Store channel, so products published only to the Headless channel are no longer left out.
- Updated the Japanese translation.

= 3.0.2 =
- Cart and Products view scripts import from `itmar-block-packages/front`, so the block editor bundle is no longer served to visitors.

= 3.0.1 =
- Updated Shopify Storefront API and Customer Account API requests to version 2026-07.
- Added Customer Account API endpoint discovery while keeping the tested API version explicitly pinned.
- Added Shopify API response-version monitoring and status reporting to detect version fallback or mismatches.
- Updated Storefront cart cost queries for the current GraphQL schema while preserving the existing response format.
- Improved the EC integration status screen with clearer explanations of connected post types, queues, manual synchronization, API support periods, and log retention.
- Updated Japanese translations for authentication, synchronization, queue management, and API status messages.

= 3.0.0 =
- Updated Shopify Admin API requests to the supported 2026-04 version and centralized Admin API URL generation.
- Added a persistent WordPress database queue with WP-Cron processing, retries, recovery, deduplication, and bulk-import load control.
- Added scheduled Shopify catalog synchronization to import products and reconcile remote status, availability, prices, inventory, variants, and deleted products.
- Added queued Shopify product creation for published WordPress products that do not have a Shopify product ID, including price, inventory, images, and sales-channel publication.
- Stored Shopify product and variant IDs as registered post meta so migration and import tools can preserve existing product connections.
- Protected the shared Shopify catalog from WordPress trash and permanent-delete operations, supporting multiple WordPress sales sites connected to one Shopify store.
- Added Tools > EC Relate Sync for queue monitoring, product synchronization status, manual catalog synchronization, deleted-product restoration, and failed-job retries.

= 2.0.8 =
- Corrected the distributed Shopify GraphQL client filename casing so Composer PSR-4 autoloading works on Linux servers.

= 2.0.7 =
- Changed the Shopify authentication callback screen to use an editable WordPress page under normal conditions.
- Added default sign-in progress content for an empty callback page while preserving any existing page content.
- Kept the lightweight callback template as a fallback only when WordPress cannot resolve the page.

= 2.0.6 =
- Added a dedicated loading screen for the Shopify authentication callback and prevented the theme's 404 page from appearing during sign-in.
- Made callback request detection independent of the generated WordPress page so plugin updates do not rely on the activation hook.

= 2.0.5 =
- Fixed the Shopify GraphQL client filename casing so Composer PSR-4 autoloading works on case-sensitive Linux servers.

= 2.0.4 =
- Fixed Shopify Customer Account authentication to use a server-enforced callback URL and a separate post-login return URL.
- Added a dedicated callback script so authentication and logout callbacks work without a product block on the callback page.
- Fixed Shopify REST requests for WordPress installations running in a subdirectory.

= 2.0.3 =
- Moved Shopify customer OAuth tokens from browser storage to encrypted server-side sessions.
- Improved cart recovery, authentication error handling, checkout navigation, and empty-cart totals.
- Corrected Shopify credential storage and masked-field behavior in the block inspector.
- Updated the bundled `itmar-block-packages` dependency to version 3.2.2.

= 2.0.2 =
- Composer component fixed.

= 2.0.1 =
- Converted JavaScript to TypeScript.

= 1.0.0 =
* Initial release.
* Product block (post type linking + Shopify integration).
* Cart block (Storefront Cart + Checkout redirect).
* Customer Accounts (Headless) integration support.

== Upgrade Notice ==
= 3.1.1 =
Rebuilt with the latest shared packages. No configuration changes are required.

= 3.1.0 =
Adds Dev Dashboard app support and fixes product visibility and cart country handling for headless stores. No configuration changes are required.

= 3.0.2 =
Reduces the front-end JavaScript served to visitors. No configuration changes are required.

= 3.0.1 =
Updates Shopify Storefront and Customer Account API compatibility, adds API version monitoring, and improves synchronization status guidance.

= 3.0.0 =
Adds database-backed synchronization and automatic creation of Shopify products for published, unlinked product posts. Back up the site and confirm the Shopify Admin API credentials before upgrading.

= 1.0.0 =
Initial release.

== Related Links ==
* ec-relate-blocks: GitHub
  https://github.com/itmaroon/itmaroon-ec-relate-blocks
* block-class-package: GitHub
  https://github.com/itmaroon/block-class-package
* block-class-package: Packagist
  https://packagist.org/packages/itmar/block-class-package
* itmar-block-packages: npm
  https://www.npmjs.com/package/itmar-block-packages
* itmar-block-packages: GitHub
  https://github.com/itmaroon/itmar-block-packages

== Developer Notes ==
1. PHP class management is done using Composer.
2. Shared functions/components are published as an npm package and reused across plugins.

== External Services ==
This plugin connects to external services to provide e-commerce functionality.

= Shopify =
Service provider:
* Shopify

Domains contacted:
* The Shopify shop domain configured by the site administrator (e.g. *.myshopify.com or a custom Shopify domain) for Admin API / GraphQL Admin API requests.
* shopify.com for authentication / OAuth token exchange (when customer login is enabled).
* Shopify-operated domains used for checkout and storefront features (depending on configuration).

APIs used (depending on your configuration/features enabled):
* Shopify Admin API (product/customer management)
* Shopify GraphQL Admin API (graphql.json)
* Shopify Storefront API (product/cart/checkout flow)
* Shopify Customer Account API / OAuth endpoints (optional customer login)

Data that may be sent to Shopify:
* Store domain, channel name, and API credentials / access tokens (server-side)
* Product data required for creating/updating products (title, description, image, sales price, list price, quantity in stock)
- The title is the title of the post data sent.
- The description combines the explicitly entered excerpt and the rendered post body, in that order. An empty excerpt does not add an automatically generated summary.
- Images include the featured image followed by the ACF/SCF image and gallery fields selected in Tools → EC Integration Status. Selection is saved per product post type and also applies to automatic synchronization. Before settings are saved, the legacy "gallery" field is used. Manual outbound synchronization queues all published posts of the configured type.
- The sales price is the price set in the "prces" group set in the ACF custom field if "sales_price" is set as a member.
- The list price is the price set in the above group if "list_price" is set.
- The stock quantity is set as the default quantity if "quantity" is set in the ACF custom field. However, this does not reflect your sales history in Shopify, so do not use it outside of the initial setup.
* Cart line items (variant IDs and quantities)
* Customer authentication and identity linkage (OAuth code exchange, customer access tokens when enabled)
* When uploading product images via Admin API: image data (or image URLs) and related metadata for Shopify product images.
* For authentication / OAuth token exchange (when enabled): OAuth codes and token exchange parameters.

When data is sent:
* When saving settings (admin only)
* When rendering product/cart features or performing cart actions
* When creating/updating Shopify products based on WordPress post changes
* When performing customer authentication (if enabled)
* When exchanging OAuth tokens (e.g. https://shopify.com/authentication/{shop_id}/oauth/token) if enabled.

Important:
* Shopify is responsible for payment processing and checkout.
* As with any HTTP request, the WordPress server’s IP address and user agent may be included in requests to Shopify.

Terms / Privacy:
* Shopify Terms of Service: https://www.shopify.com/legal/terms
* Shopify Privacy Policy: https://www.shopify.com/legal/privacy
* Shopify API License and Terms of Use: https://www.shopify.com/legal/api-terms

= GitHub (raw.githubusercontent.com) – Shopify Product Taxonomy =
This plugin downloads a taxonomy text file hosted on GitHub (raw.githubusercontent.com) to provide a category list used by the plugin.

Domain contacted:
* raw.githubusercontent.com

Data that may be sent and when:
* When the taxonomy list is fetched/updated, the WordPress server requests a file such as:
  https://raw.githubusercontent.com/Shopify/product-taxonomy/main/dist/ja/categories.txt
* No user/customer data is intentionally sent for this action, but the WordPress server’s IP address and user agent may be included in the request.

Terms / Privacy:
* GitHub Terms of Service: https://docs.github.com/site-policy/github-terms/github-terms-of-service
* GitHub Privacy Statement: https://docs.github.com/site-policy/privacy-policies/github-privacy-statement
