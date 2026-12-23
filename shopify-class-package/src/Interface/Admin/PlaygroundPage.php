<?php
namespace Itmar\ShopifyClassPackage\Interface\Admin;

use Itmar\ShopifyClassPackage\Infrastructure\Demo\PlaygroundExperience;
use Itmar\ShopifyClassPackage\Infrastructure\Demo\PlaygroundCommerce;
use Itmar\ShowroomKit\{Bundle, Commerce, Content, Exporter, Support};

if (!defined('ABSPATH')) exit;

/** The EC settings screen owns the local product/member/cart experience workflow. */
final class PlaygroundPage {
    public function register(): void {
        add_action('admin_post_itmar_ec_playground_create', [$this, 'handleCreate']);
    }
    public static function url(): string {
        return admin_url('tools.php?page=itmar-commerce-sync&tab=playground');
    }
    public static function available(): bool {
        return class_exists(Bundle::class) && class_exists(Content::class) && class_exists(Exporter::class);
    }
    public function handleCreate(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !current_user_can('manage_options')) {
            wp_die('管理者の作成ボタンから操作してください。', '', ['response'=>403]);
        }
        check_admin_referer('itmar_ec_playground_create');
        try {
            self::create(wp_unslash($_POST));
            set_transient('itmar_ec_playground_notice_'.get_current_user_id(), ['type'=>'success','message'=>'EC用Playgroundを更新しました。「Playgroundを開く」から確認できます。'], MINUTE_IN_SECONDS);
        } catch (\Throwable $error) {
            set_transient('itmar_ec_playground_notice_'.get_current_user_id(), ['type'=>'error','message'=>$error->getMessage()], MINUTE_IN_SECONDS);
        }
        wp_safe_redirect(self::url());
        exit;
    }
    public static function create(array $values): void {
        if (!self::available()) throw new \RuntimeException('共通の作品出力機能を使うため、ITMAR Showroom Kitを有効にしてください。');
        if (!Bundle::development_allowed()) throw new \RuntimeException('開発用Playgroundはローカル環境の管理者のみ作成できます。');
        $accountSources=['login'=>sanitize_text_field($values['login_template']??''),'register'=>sanitize_text_field($values['register_template']??'')];
        PlaygroundCommerce::account_sources($accountSources);
        [$type,$id] = array_pad(explode('|', sanitize_text_field($values['source'] ?? ''), 2), 2, '');
        [$content,$defaultTitle] = Content::source($type,$id);
        if (!Commerce::contains(Content::expand($content))) throw new \RuntimeException('商品・カートブロックを含むECパターンを選択してください。');
        $dialog = sanitize_text_field($values['ec_dialog_source'] ?? '');
        $companion = '';
        if ($dialog !== '') {
            [$dialogType,$dialogId] = array_pad(explode('|',$dialog,2),2,'');
            [$companion] = Content::source($dialogType,$dialogId);
        }
        $title = sanitize_text_field($values['title'] ?? '') ?: $defaultTitle;
        $license = sanitize_textarea_field($values['license'] ?? '');
        $meta = in_array($type,['page','wp_block'],true) ? get_post_meta((int)$id,Support::META,true) : null;
        $work = Exporter::create(Content::with_ec_dialogs($content,$companion),$title,$license,is_array($meta)?($meta['styles']??null):null);
        try {
            PlaygroundExperience::save_development($work,['type'=>$type,'id'=>$id,'dialogSource'=>$dialog,'contentSha256'=>hash('sha256',$content),'license'=>$license,'accountSources'=>$accountSources],$title);
        } finally { unlink($work); }
    }
    public function render(): void {
        if (!current_user_can('manage_options')) return;
        echo '<h2>EC用Playground</h2><p>商品一覧・カート・ログイン・会員登録をまとめた体験環境を作成します。同期済みの商品をコピーし、体験中の操作は実際のShopifyへ反映しません。</p>';
        if (!self::available()) {
            echo '<div class="notice notice-info inline"><p>共通の作品出力・取り込み機能を使うため、ITMAR Showroom Kitを有効にしてください。EC用Playgroundの操作はこの画面で行います。</p></div>';
            return;
        }
        $notice = get_transient('itmar_ec_playground_notice_'.get_current_user_id());
        delete_transient('itmar_ec_playground_notice_'.get_current_user_id());
        if (is_array($notice)) echo '<div class="notice '.(($notice['type']??'')==='error'?'notice-error':'notice-success').' inline"><p>'.esc_html($notice['message']??'').'</p></div>';
        if (!Bundle::development_allowed()) {
            echo '<p>開発用Playgroundの作成・更新はローカル環境で利用できます。</p>';
            return;
        }
        $source = get_option('itmar_ec_development_source',[]);
        if (is_file(PlaygroundExperience::development_path())) {
            echo '<p><strong>'.esc_html($source['title']??'EC体験').'</strong></p><p><a class="button button-primary" target="_blank" rel="noopener" href="'.esc_url(add_query_arg('isk_ec_experience','1',home_url('/'))).'">Playgroundを開く</a></p>';
        }
        $selected = isset($source['type'],$source['id']) ? $source['type'].'|'.$source['id'] : '';
        $sources = self::sources();
        echo '<h3>作成・更新</h3><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="itmar_ec_playground_create">';
        wp_nonce_field('itmar_ec_playground_create');
        echo '<table class="form-table"><tbody><tr><th scope="row"><label for="ec-playground-source">商品一覧の元作品</label></th><td><select id="ec-playground-source" name="source" required><option value="">ECパターン・テンプレートを選択</option>';
        foreach ($sources as $value=>$label) echo '<option value="'.esc_attr($value).'" '.selected($selected,$value,false).'>'.esc_html($label).'</option>';
        echo '</select></td></tr><tr><th scope="row"><label for="ec-playground-dialog">カートダイアログの取得元</label></th><td><select id="ec-playground-dialog" name="ec_dialog_source"><option value="">元作品に含まれる</option>';
        foreach (get_block_templates([],'wp_template') as $template) {
            $value='wp_template|'.$template->id;
            echo '<option value="'.esc_attr($value).'" '.selected($source['dialogSource']??'',$value,false).'>'.esc_html($template->title.' ('.$template->slug.')').'</option>';
        }
        echo '</select><p class="description">カートを別テンプレートに置いた場合だけ指定します。参照先のダイアログだけを取り込みます。</p></td></tr>';
        $accountTemplates=PlaygroundCommerce::account_templates();
        foreach(['login'=>'ログイン用テンプレート','register'=>'会員登録用テンプレート']as$kind=>$label){
            $field=$kind.'_template';$selectedAccount=$source['accountSources'][$kind]??'';
            echo '<tr><th scope="row"><label for="ec-playground-'.esc_attr($field).'">'.esc_html($label).'</label></th><td><select id="ec-playground-'.esc_attr($field).'" name="'.esc_attr($field).'" required><option value="">テンプレートを選択してください</option>';
            foreach($accountTemplates[$kind]as$value=>$title)echo '<option value="'.esc_attr($value).'" '.selected($selectedAccount,$value,false).'>'.esc_html($title).'</option>';
            echo '</select><p class="description">'.($kind==='login'?'ログイン':'会員登録').'ブロックを1つ含むテンプレートを選択できます。ヘッダーと背景アニメーションは取り込みません。</p>';
            if($selectedAccount!==''&&!isset($accountTemplates[$kind][$selectedAccount]))echo '<p class="description">前回選択したテンプレートは利用できません。選び直してください。</p>';
            echo '</td></tr>';
        }
        echo '<tr><th scope="row"><label for="ec-playground-title">体験名</label></th><td><input id="ec-playground-title" class="regular-text" name="title" required value="'.esc_attr($source['title']??'EC商品サイトを体験する').'"></td></tr>';
        echo '<tr><th scope="row"><label for="ec-playground-license">出典・配布条件</label></th><td><textarea id="ec-playground-license" name="license" rows="4" class="large-text" required>'.esc_textarea($source['license']??'').'</textarea></td></tr></tbody></table>';
        echo '<p>選択したテンプレートからログイン・会員登録画面を同梱します。更新後のデータは、新しく開く体験に反映されます。</p>';
        submit_button(is_file(PlaygroundExperience::development_path())?'EC用Playgroundを更新':'EC用Playgroundを作成');
        echo '</form>';
    }
    private static function sources(): array {
        $sources=[];
        $add=static function($value,$label,$content)use(&$sources){
            try { if(Commerce::contains(Content::expand($content)))$sources[$value]=$label; } catch(\Throwable $error) { /* Broken references are not selectable. */ }
        };
        foreach (['wp_template'=>'テンプレート','wp_template_part'=>'テンプレートパーツ'] as $type=>$label) {
            foreach(get_block_templates([],$type) as $template) $add($type.'|'.$template->id,$label.'：'.$template->title.' ('.$template->slug.')',Content::raw_template($template));
        }
        foreach (['wp_block'=>'パターン','page'=>'固定ページ'] as $type=>$label) {
            foreach(get_posts(['post_type'=>$type,'post_status'=>['publish','draft'],'numberposts'=>200]) as $post) {
                if(current_user_can('edit_post',$post->ID))$add($type.'|'.$post->ID,$label.'：'.$post->post_title.' (#'.$post->ID.')',$post->post_content);
            }
        }
        return $sources;
    }
}
