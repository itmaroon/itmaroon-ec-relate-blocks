<?php

namespace Itmar\ShopifyClassPackage\Interface\Admin;

use Itmar\ShopifyClassPackage\Infrastructure\Queue\CommerceQueue;
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
use Itmar\ShopifyClassPackage\Support\ShopifyApi;
use Itmar\ShopifyClassPackage\Support\ProductImageFields;
use Itmar\ShopifyClassPackage\Support\SiteSettings;
use Itmar\ShopifyClassPackage\Support\AdminAccessToken;
use WP_Error;

if (!defined('ABSPATH')) exit;

/**
 * Shopify商品同期の状態確認と手動操作を提供する管理画面。
 */
final class CommerceSyncPage
{
    private const PAGE_SLUG = 'itmar-commerce-sync';
    private const NOTICE_PREFIX = 'itmar_commerce_admin_notice_';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenu']);
        add_action('admin_post_itmar_ec_site_settings',[$this,'handleSiteSettings']);
        add_action('admin_post_itmar_commerce_sync_now', [$this, 'handleSyncNow']);
        add_action('admin_post_itmar_commerce_upload_products', [$this, 'handleUploadProducts']);
        add_action('admin_post_itmar_commerce_retry_queue', [$this, 'handleRetryQueue']);
        add_action('admin_post_itmar_commerce_export_log', [$this, 'handleExportLog']);
    }

    public function addMenu(): void
    {
        add_management_page(
            __('EC Integration Settings', 'itmaroon-ec-relate-blocks'),
            __('EC Integration Settings', 'itmaroon-ec-relate-blocks'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'renderPage']
        );
    }

    public function handleSiteSettings(): void
    {
        $this->assertAdministrator();check_admin_referer('itmar_ec_site_settings');
        try{SiteSettings::save(wp_unslash($_POST));$this->setNotice('success','サイト共通のEC接続設定を保存しました。');}
        catch(\Throwable $e){$this->setNotice('error',$e->getMessage());}
        $this->redirectToPage();
    }

    public function handleSyncNow(): void
    {
        $this->assertAdministrator();
        check_admin_referer('itmar_commerce_sync_now');

        $restoreDeleted = !empty($_POST['restore_deleted']);
        $controller = new ProductController();
        $queueId = $controller->enqueueCatalogScan(true, $restoreDeleted);

        if ($queueId instanceof WP_Error) {
            $this->setNotice('error', $queueId->get_error_message());
        } else {
            $this->setNotice(
                'success',
                'Shopify → WordPress: ' . ($restoreDeleted
                    ? __('Synchronization was queued, including locally deleted products.', 'itmaroon-ec-relate-blocks')
                    : __('Synchronization was queued.', 'itmaroon-ec-relate-blocks'))
            );
        }
        $this->redirectToPage();
    }

    public function handleUploadProducts(): void
    {
        $this->assertAdministrator();
        check_admin_referer('itmar_commerce_upload_products');
        try{
            $type=(string)get_option('itmar_product_post','product');$type=$type?:'product';
            $mode=sanitize_key(wp_unslash($_POST['upload_mode']??''));
            if(($_POST['product_post_type']??'')!==$type||!in_array($mode,['save_fields','queue_all'],true))throw new \InvalidArgumentException('設定が変更されています。画面を再読み込みしてください。');
            $keys=wp_unslash($_POST['image_fields']??[]);
            if(!is_array($keys))throw new \InvalidArgumentException('画像フィールドの選択が正しくありません。');
            ProductImageFields::save($type,$keys);
            if($mode==='save_fields')$this->setNotice('success','WordPress → Shopify：画像フィールドの設定を保存しました。');
            else{
                $result=(new ProductController())->enqueueAllProductUploads();
                $message=sprintf('WordPress → Shopify：公開投稿%d件をキューに追加しました。送信できない投稿は%d件です。',$result['queued'],$result['skipped']);
                if($result['errors'])$message.=' '.implode(' / ',$result['errors']);
                $this->setNotice($result['skipped']?'error':'success',$message);
            }
        }catch(\Throwable $e){$this->setNotice('error',$e->getMessage());}
        $this->redirectToPage();
    }

    public function handleRetryQueue(): void
    {
        $this->assertAdministrator();
        check_admin_referer('itmar_commerce_retry_queue');

        $queueId = isset($_POST['queue_id']) ? absint(wp_unslash($_POST['queue_id'])) : 0;
        if ($queueId === 0 || !CommerceQueue::instance()->retry($queueId)) {
            $this->setNotice('error', __('The queue item could not be retried.', 'itmaroon-ec-relate-blocks'));
        } else {
            $this->setNotice('success', __('The queue item was queued for retry.', 'itmaroon-ec-relate-blocks'));
        }
        $this->redirectToPage();
    }

    public function renderPage(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'itmaroon-ec-relate-blocks'));
        }

        $queue = CommerceQueue::instance();
        $counts = $queue->getDirectionSummaries();
        $notice = get_transient(self::NOTICE_PREFIX . get_current_user_id());
        delete_transient(self::NOTICE_PREFIX . get_current_user_id());

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('EC Integration Settings', 'itmaroon-ec-relate-blocks') . '</h1>';
        echo '<p>このサイトで使用するShopify接続先・商品投稿タイプ・同期を管理します。商品ブロックはこの設定を参照します。</p>';

        if (is_array($notice) && !empty($notice['message'])) {
            $noticeClass = ($notice['type'] ?? '') === 'error' ? 'notice-error' : 'notice-success';
            printf(
                '<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
                esc_attr($noticeClass),
                esc_html((string) $notice['message'])
            );
        }

        $tab = sanitize_key(wp_unslash($_GET['tab'] ?? 'settings'));
        if (!in_array($tab,['settings','playground'],true)) $tab='settings';
        echo '<nav class="nav-tab-wrapper" aria-label="EC連携設定">';
        foreach (['settings'=>'接続・商品同期','playground'=>'Playground'] as $key=>$label) {
            echo '<a class="nav-tab '.($tab===$key?'nav-tab-active':'').'" href="'.esc_url(admin_url('tools.php?page='.self::PAGE_SLUG.'&tab='.$key)).'">'.esc_html($label).'</a>';
        }
        echo '</nav>';
        if ($tab==='playground') {
            (new PlaygroundPage())->render();
            echo '</div>';
            return;
        }
        $this->renderSiteSettings();
        $this->renderOverview($counts);
        $this->renderApiVersions();
        $this->renderSyncForm();
        $this->renderLogExport();
        echo '</div>';
    }

    private function renderApiVersions(): void
    {
        $configured = ShopifyApi::configuredVersions();
        $observed = ShopifyApi::versionStatus();
        $labels = [
            'admin' => __('Admin API', 'itmaroon-ec-relate-blocks'),
            'storefront' => __('Storefront API', 'itmaroon-ec-relate-blocks'),
            'customer_account' => __('Customer Account API', 'itmaroon-ec-relate-blocks'),
        ];

        echo '<h2>' . esc_html__('Shopify API versions', 'itmaroon-ec-relate-blocks') . '</h2>';
        echo '<p>' . esc_html__('Shopify API versions are supported for a limited period. If the configured and observed versions differ, Shopify may have substituted a supported version. Review the Shopify release notes and verify the integration before updating the configured version.', 'itmaroon-ec-relate-blocks') . '</p>';
        echo '<table class="widefat striped" style="max-width:900px">';
        echo '<thead><tr>';
        foreach ([__('API', 'itmaroon-ec-relate-blocks'), __('Configured version', 'itmaroon-ec-relate-blocks'), __('Observed version', 'itmaroon-ec-relate-blocks'), __('HTTP status', 'itmaroon-ec-relate-blocks'), __('Last checked', 'itmaroon-ec-relate-blocks'), __('Status', 'itmaroon-ec-relate-blocks')] as $heading) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';

        foreach ($configured as $api => $version) {
            $item = is_array($observed[$api] ?? null) ? $observed[$api] : [];
            $actual = (string) ($item['actual'] ?? '');
            $checkedAt = (int) ($item['checked_at'] ?? 0);
            if ($actual === '') {
                $state = $checkedAt > 0
                    ? __('Version header was not returned', 'itmaroon-ec-relate-blocks')
                    : __('Not checked yet', 'itmaroon-ec-relate-blocks');
            } elseif (!empty($item['matches'])) {
                $state = __('Matched', 'itmaroon-ec-relate-blocks');
            } else {
                $state = __('Mismatch - review required', 'itmaroon-ec-relate-blocks');
            }

            printf(
                '<tr><th scope="row">%1$s</th><td><code>%2$s</code></td><td><code>%3$s</code></td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
                esc_html((string) ($labels[$api] ?? $api)),
                esc_html((string) $version),
                esc_html($actual !== '' ? $actual : '—'),
                esc_html(isset($item['http_status']) ? (string) (int) $item['http_status'] : '—'),
                esc_html($checkedAt > 0 ? $this->formatTimestamp($checkedAt) : __('Not yet', 'itmaroon-ec-relate-blocks')),
                esc_html($state)
            );
        }
        echo '</tbody></table>';
    }

    private function renderOverview(array $counts): void
    {
        $nextRun = wp_next_scheduled('itmar_commerce_process_queue');
        $postTypeSlug = (string) get_option('itmar_product_post', 'product');
        $postTypeObject = get_post_type_object($postTypeSlug);
        $postTypeName = $postTypeObject ? (string) $postTypeObject->labels->name : $postTypeSlug;
        $rows = [
            __('Shop domain', 'itmaroon-ec-relate-blocks') => (string) get_option('shopify_shop_domain', ''),
            __('Connected post type', 'itmaroon-ec-relate-blocks') => $postTypeName,
            __('Last requested', 'itmaroon-ec-relate-blocks') => $this->formatTimestamp((int) get_option('itmar_shopify_catalog_scan_requested_at', 0)),
            __('Last catalog scan', 'itmaroon-ec-relate-blocks') => $this->formatTimestamp((int) get_option('itmar_shopify_catalog_scan_completed_at', 0)),
            __('Last reconciliation', 'itmaroon-ec-relate-blocks') => $this->formatTimestamp((int) get_option('itmar_shopify_catalog_reconciled_at', 0)),
            __('Next queue run', 'itmaroon-ec-relate-blocks') => $nextRun ? $this->formatTimestamp((int) $nextRun) : __('Not scheduled', 'itmaroon-ec-relate-blocks'),
        ];

        echo '<h2>' . esc_html__('Connected commerce overview', 'itmaroon-ec-relate-blocks') . '</h2>';
        echo '<table class="widefat striped" style="max-width:900px"><tbody>';
        foreach ($rows as $label => $value) {
            printf(
                '<tr><th scope="row" style="width:220px">%1$s</th><td>%2$s</td></tr>',
                esc_html($label),
                esc_html($value !== '' ? $value : __('Not configured', 'itmaroon-ec-relate-blocks'))
            );
        }
        echo '</tbody></table>';

        echo '<h2>' . esc_html__('Queue status', 'itmaroon-ec-relate-blocks') . '</h2>';
        echo '<p>' . esc_html__('A queue is a list of synchronization tasks waiting to run in the background. Product creation, connection verification, and catalog import tasks are registered here, and WP-Cron processes them in order. Temporary failures are retried automatically.', 'itmaroon-ec-relate-blocks') . '</p>';
        echo '<p>待機中（自動再試行を含む）・処理中は現在の全件、成功・失敗は直近に追加した同期実行分のタスク件数です。商品数ではありません。最終実行日時は処理を開始した日時です。</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach (['同期方向', '待機中', '処理中', '成功（直近）', '失敗（直近）', '最終実行日時'] as $label) echo '<th scope="col">'.esc_html($label).'</th>';
        echo '</tr></thead><tbody>';
        foreach (['inbound'=>'Shopify → WordPress', 'outbound'=>'WordPress → Shopify'] as $direction=>$label) {
            $item = $counts[$direction] ?? [];
            echo '<tr><th scope="row">'.esc_html($label).'</th>';
            foreach (['pending','processing','completed','failed'] as $status) echo '<td>'.(int)($item[$status]??0).'</td>';
            $last = $this->formatMysqlGmt((string)($item['last_executed']??''));
            echo '<td>'.esc_html($last !== '' ? $last : '記録なし').'</td></tr>';
        }
        echo '</tbody></table>';
        $failed = array_sum(array_column($counts, 'unresolved'));
        if ($failed) echo '<p role="status">未解決の失敗が'.(int)$failed.'件あります。詳細は同期ログCSVで確認してください。</p>';
    }

    private function renderSiteSettings(): void
    {
        echo '<h2>サイト共通の接続設定</h2>';
        if(get_option('itmar_ec_site_settings_conflicts',[]))echo '<div class="notice notice-warning inline"><p>旧ブロックに複数の接続識別子があります。ショップID・顧客認証用Client IDを確認して保存してください。</p></div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="itmar_ec_site_settings">';
        wp_nonce_field('itmar_ec_site_settings');
        echo '<table class="form-table"><tbody><tr><th><label for="ec-product-type">商品投稿タイプ</label></th><td><select id="ec-product-type" name="product_post_type" required>';
        $current=(string)get_option('itmar_product_post','product');
        foreach(get_post_types(['show_ui'=>true],'objects')as$type){if(in_array($type->name,['attachment','revision','wp_block','wp_template','wp_template_part'],true))continue;echo '<option value="'.esc_attr($type->name).'" '.selected($current,$type->name,false).'>'.esc_html($type->labels->singular_name.' ('.$type->name.')').'</option>';}
        echo '</select></td></tr>';
        $fields=['shop_domain'=>['Shopifyストアのドメイン','shopify_shop_domain'],'channel_name'=>['販売チャネル名','shopify_channel_name'],'shop_id'=>['ショップID',SiteSettings::SHOP_ID],'customer_client_id'=>['顧客認証用Client ID（旧Headless Client ID）',SiteSettings::CUSTOMER_CLIENT],'client_id'=>['Dev DashboardアプリのClient ID',AdminAccessToken::CLIENT_ID_OPTION]];
        foreach($fields as$name=>[$label,$option]){echo '<tr><th><label for="ec-'.esc_attr($name).'">'.esc_html($label).'</label></th><td><input class="regular-text" id="ec-'.esc_attr($name).'" name="'.esc_attr($name).'" value="'.esc_attr((string)get_option($option,'')).'" '.($name==='shop_domain'?'required':'').'></td></tr>';}
        foreach(['client_secret'=>['Client secret',AdminAccessToken::CLIENT_SECRET_OPTION],'admin_token'=>['Admin APIトークン（レガシー方式のみ）','shopify_admin_token'],'storefront_token'=>['Storefront APIトークン','shopify_storefront_token']]as$name=>[$label,$option]){
            $present=$name==='admin_token'?AdminAccessToken::storedStaticToken()!=='':(string)get_option($option,'')!=='';
            echo '<tr><th><label for="ec-'.esc_attr($name).'">'.esc_html($label).'</label></th><td><input type="password" class="regular-text" id="ec-'.esc_attr($name).'" name="'.esc_attr($name).'" value="" autocomplete="new-password" placeholder="'.($present?'保存済み（空欄で維持）':'未設定').'"> <label><input type="checkbox" name="clear_'.esc_attr($name).'" value="1">保存済みの値を削除</label></td></tr>';
        }
        echo '<tr><th>認証コールバックURL</th><td><code>'.esc_html(home_url('/shopify-auth-callback/')).'</code><p class="description">Shopify側で許可するURLです。このサイトのURLから自動生成します。</p></td></tr></tbody></table>';
        echo '<p>シークレット・トークンは再表示しません。空欄は現在の値を維持し、置き換えるときだけ新しい値を入力してください。</p>';
        submit_button('サイト共通設定を保存');echo '</form>';
    }

    private function renderSyncForm(): void
    {
        echo '<hr style="margin:24px 0">';
        echo '<h2>' . esc_html__('Manual synchronization', 'itmaroon-ec-relate-blocks') . '</h2>';
        echo '<h3>'.esc_html__('Shopify → WordPress: import products','itmaroon-ec-relate-blocks').'</h3>';
        echo '<p>' . esc_html__('Automatic catalog synchronization is requested at approximately 15-minute intervals. Manual synchronization adds a catalog scan to the queue immediately without waiting for the next automatic request. The queued task is then processed in the background by WP-Cron.', 'itmaroon-ec-relate-blocks') . '</p>';
        echo '<p>' . esc_html__('The scan imports Shopify products that are not yet connected to this site as draft posts, updates sales information such as prices, inventory, and Shopify product status, and marks connected products that no longer exist on Shopify. Existing WordPress-specific titles, content, images, taxonomies, and publication status are preserved.', 'itmaroon-ec-relate-blocks') . '</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        echo '<input type="hidden" name="action" value="itmar_commerce_sync_now">';
        wp_nonce_field('itmar_commerce_sync_now');
        echo '<fieldset style="margin:1em 0"><legend class="screen-reader-text">' . esc_html__('Synchronization options', 'itmaroon-ec-relate-blocks') . '</legend>';
        echo '<label><input type="checkbox" name="restore_deleted" value="1"> ';
        echo esc_html__('Restore Shopify products that were permanently deleted from this WordPress site.', 'itmaroon-ec-relate-blocks');
        echo '</label></fieldset>';
        submit_button(__('Queue Shopify → WordPress import', 'itmaroon-ec-relate-blocks'), 'primary', 'submit', false);
        echo '</form>';
        echo '<h3>'.esc_html__('WordPress → Shopify: send all published products','itmaroon-ec-relate-blocks').'</h3>';
        $type=(string)get_option('itmar_product_post','product');
        $type=$type?:'product';$object=get_post_type_object($type);
        echo '<p>'.esc_html(sprintf(__('Product post type: %s','itmaroon-ec-relate-blocks'),($object->labels->singular_name??$type).' ('.$type.')')).'</p>';
        echo '<p>'.esc_html__('All saved, published posts of this type are queued. Drafts and private posts are excluded. Titles, excerpt and body, featured images and the selected image fields are sent after the usual waiting period (normally one minute). Unlinked products are created; existing prices and inventory are preserved.','itmaroon-ec-relate-blocks').'</p>';
        $fields=ProductImageFields::available($type);$selected=ProductImageFields::selection($type,$fields);
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        echo '<input type="hidden" name="action" value="itmar_commerce_upload_products"><input type="hidden" name="product_post_type" value="'.esc_attr($type).'">';
        wp_nonce_field('itmar_commerce_upload_products');
        echo '<fieldset><legend>'.esc_html__('Image fields to send','itmaroon-ec-relate-blocks').'</legend>';
        echo '<p>'.esc_html__('The featured image is always included first. Select additional ACF/SCF image or gallery fields. Duplicate images are sent once. This setting also applies to automatic synchronization.','itmaroon-ec-relate-blocks').'</p>';
        foreach($fields as$key=>$field){echo '<p><label><input type="checkbox" name="image_fields[]" value="'.esc_attr($key).'" '.checked(in_array($key,$selected,true),true,false).'> '.esc_html($field['label'].' — '.$field['name'].' ('.$field['type'].')').'</label></p>';}
        if(!$fields)echo '<p>'.esc_html__('No related image or gallery fields were found. Only the featured image will be sent.','itmaroon-ec-relate-blocks').'</p>';
        echo '</fieldset><p>';
        echo '<button type="submit" class="button" name="upload_mode" value="save_fields">'.esc_html__('Save image fields','itmaroon-ec-relate-blocks').'</button> ';
        echo '<button type="submit" class="button button-primary" name="upload_mode" value="queue_all">'.esc_html__('Save and queue all published products → Shopify','itmaroon-ec-relate-blocks').'</button></p>';
        echo '</form>';
    }

    private function renderLogExport(): void
    {
        echo '<h2>同期ログ</h2><p>保存されているキューの処理結果をCSVで出力します。完了・取消の履歴は7日後に削除されます。認証情報・顧客情報・API応答全文は出力しません。</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="itmar_commerce_export_log">';
        wp_nonce_field('itmar_commerce_export_log');
        submit_button('同期ログをCSVでダウンロード', 'secondary', 'submit', false);
        echo '</form>';
    }

    public function handleExportLog(): void
    {
        $this->assertAdministrator();
        check_admin_referer('itmar_commerce_export_log');
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="ec-sync-log-'.gmdate('Ymd-His').'.csv"');
        $stream = fopen('php://output', 'wb');
        $this->writeLogCsv($stream);
        fclose($stream);
        exit;
    }

    /** UTF-8 BOM for Excel. Only allowlisted metadata and classified error summaries. */
    public function writeLogCsv($stream): void
    {
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['キューID','同期方向','処理','WordPress投稿ID','Shopify商品ID','状態','試行回数','最終実行日時','更新日時','エラー概要'], ',', '"', '');
        foreach (CommerceQueue::instance()->logRows() as $item) {
            $direction = $item['direction'] === 'outbound' ? 'WordPress → Shopify' : 'Shopify → WordPress';
            $row = [$item['id'], $direction, $item['action'], $item['post_id'], $item['external_product_id'], $item['status'], $item['attempts'], $this->formatMysqlGmt((string)$item['executed_at']), $this->formatMysqlGmt((string)$item['updated_at']), self::errorSummary((string)$item['last_error'])];
            $row = array_map(static function($value): string {
                $value = str_replace(["\0", "\r", "\n", "\t"], ' ', (string)$value);
                return preg_match('/^\s*[=+@-]/u', $value) ? "'".$value : $value;
            }, $row);
            fputcsv($stream, $row, ',', '"', '');
        }
    }

    private static function errorSummary(string $error): string
    {
        if ($error === '') return '';
        // Raw exceptions can contain request data; never place them in a download.
        foreach ([
            '/unauthor|forbidden|access denied|token|credential|scope|permission|認証|権限/i'=>'認証・アクセス権限を確認してください。',
            '/rate.?limit|throttl|429/i'=>'APIの利用制限に達しました。',
            '/timeout|timed out|connect|network/i'=>'通信に失敗しました。',
            '/image|media|upload|画像/i'=>'画像の取り込み・送信に失敗しました。',
            '/not found|404|deleted/i'=>'対象が見つからないか、削除されています。',
            '/cancel|supersed/i'=>'処理は取り消し・置き換えされました。',
        ] as $pattern=>$summary) if (preg_match($pattern,$error)) return $summary;
        return '同期処理に失敗しました。接続設定と対象商品の設定を確認してください。';
    }

    private function formatTimestamp(int $timestamp): string
    {
        if ($timestamp <= 0) return __('Not yet', 'itmaroon-ec-relate-blocks');
        return wp_date(get_option('date_format') . ' ' . get_option('time_format'), $timestamp);
    }

    private function formatMysqlGmt(string $date): string
    {
        if ($date === '' || $date === '0000-00-00 00:00:00') return '';
        return get_date_from_gmt($date, get_option('date_format') . ' ' . get_option('time_format'));
    }

    private function assertAdministrator(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to perform this action.', 'itmaroon-ec-relate-blocks'),
                '',
                ['response' => 403]
            );
        }
    }

    private function setNotice(string $type, string $message): void
    {
        set_transient(self::NOTICE_PREFIX . get_current_user_id(), [
            'type' => $type,
            'message' => wp_strip_all_tags($message),
        ], MINUTE_IN_SECONDS);
    }

    private function redirectToPage(): void
    {
        wp_safe_redirect(admin_url('tools.php?page=' . self::PAGE_SLUG));
        exit;
    }
}
