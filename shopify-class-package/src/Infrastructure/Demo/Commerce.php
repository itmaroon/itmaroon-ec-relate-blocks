<?php
namespace Itmar\ShopifyClassPackage\Infrastructure\Demo;

/** Explicit, installation-wide offline provider. Never enabled by a request or an option. */
final class Commerce {
    public const TYPE = 'isk_product';
    public static function enabled(): bool { return defined('ITMAR_EC_DEMO_MODE') && ITMAR_EC_DEMO_MODE === true; }
    public function boot(): void {
        if (!self::enabled()) return;
        \Itmar\ShopifyClassPackage\Support\ProductCreationOrder::register_admin(self::TYPE,true);
        add_filter('pre_http_request', static fn()=>new \WP_Error('itmar_demo_offline','体験環境から外部へ通信できません。'), PHP_INT_MAX);
        add_filter('pre_wp_mail', static fn()=>true, PHP_INT_MAX);
        add_filter('get_avatar_url',static fn()=>includes_url('images/w-logo-blue.png'),PHP_INT_MAX);
        add_action('init', function(){
            register_post_type(self::TYPE,['label'=>'商品（体験用）','public'=>true,'show_in_rest'=>true,'supports'=>['title','editor','excerpt','thumbnail','custom-fields'],'rewrite'=>false]);
            if (!get_option('itmar_ec_demo_instance')) update_option('itmar_ec_demo_instance',wp_generate_uuid4(),false);
            add_shortcode('itmar_ec_demo_account',[$this,'account']);
        },5);
        add_action('rest_api_init',[$this,'routes'],20);
        add_action('wp_ajax_itmar_validate_customer',[$this,'validateCustomer']);
        add_action('wp_ajax_nopriv_itmar_validate_customer',[$this,'validateCustomer']);
        add_action('template_redirect',[$this,'actions'],0);
        add_filter('render_block',function($html,$block){
            if(($block['attrs']['linkKind']??'')==='login'){$p=new \WP_HTML_Tag_Processor($html);while($p->next_tag())if($p->get_attribute('data-logon_url')!==null)$p->set_attribute('data-logon_url',home_url('/ec-demo-account/'));$html=$p->get_updated_html();}
            if(in_array($block['blockName']??'',['itmar/coustom-login','itmar/member-register'],true)){
                $html='<p class="itmar-ec-demo-editor-return" style="position:relative;z-index:1;color:#222;background:#fff;padding:12px">初期のadminで体験を続ける場合：<a style="color:#174a80;text-decoration:underline" href="'.esc_url(wp_nonce_url(home_url('/?itmar_ec_demo_editor=1'),'demo_editor')).'">編集用アカウントへ戻る</a></p>'.$html;
            }
            return $html;
        },100,2);
        add_action('wp_footer',function(){echo '<nav aria-label="EC体験"><p>体験用：商品・会員・カートはこの環境内だけに保存されます。 <a href="'.esc_url(home_url('/ec-demo-account/')).'">会員登録・ログイン</a> | <a href="'.esc_url(home_url('/?itmar_ec_demo_checkout=1')).'">注文内容を確認</a> | <a href="'.esc_url(wp_nonce_url(home_url('/?itmar_ec_demo_editor=1'),'demo_editor')).'">編集用アカウントへ戻る</a></p></nav>';});
    }
    public function permission($request): bool|\WP_Error {
        return wp_verify_nonce($request->get_header('X-WP-Nonce')?:$request->get_param('nonce'),'wp_rest')?true:new \WP_Error('demo_nonce','ページを再読み込みしてください。',['status'=>403]);
    }
    public function routes(): void {
        $ns='itmar-ec-relate/v1';
        foreach(['/get-product'=>'products','/get-collections'=>'collections','/cart/lines'=>'cart','/cart/bind'=>'cart','/products/sync'=>'sync','/customer/logout-url'=>'logout','/wp-logout-redirect'=>'logout','/save-tokens'=>'settings','/settings/save'=>'settings','/settings'=>'settings'] as $route=>$method){
            register_rest_route($ns,$route,['methods'=>in_array($route,['/settings','/get-collections'],true)?'GET':'POST','callback'=>[$this,$method],'permission_callback'=>[$this,'permission']]);
        }
        register_rest_route($ns,'/customer/create',['methods'=>'POST','callback'=>[$this,'registerAccount'],'permission_callback'=>[$this,'permission']]);
        register_rest_route($ns,'/customer/pending-upsert',['methods'=>'POST','callback'=>static fn()=>['success'=>true,'mode'=>'demo'],'permission_callback'=>[$this,'permission']]);
        foreach(['/customer/oauth-start','/customer/token-exchange'] as $route)register_rest_route($ns,$route,['methods'=>'POST','callback'=>static fn()=>new \WP_Error('demo_account','体験用の会員登録画面を使用してください。',['status'=>409]),'permission_callback'=>'__return_true']);
    }
    public function registerAccount($request): array {
        $form=$request->get_param('form_data');
        if(!is_array($form))return ['success'=>false,'data'=>['err_code'=>'no_data']];
        $email=sanitize_email((string)($form['email']??''));$password=(string)($form['password']??'');
        if(!is_email($email))return ['success'=>false,'data'=>['err_code'=>'invalid_mail']];
        if(strlen($password)<8)return ['success'=>false,'data'=>['err_code'=>'no_require']];
        if(email_exists($email))return ['success'=>false,'data'=>['err_code'=>'email_exists']];
        $id=wp_insert_user(['user_login'=>$email,'user_email'=>$email,'user_pass'=>$password,'display_name'=>sanitize_text_field((string)($form['memberDisplayName']??$email)),'role'=>'subscriber']);
        if(is_wp_error($id))return ['success'=>false,'data'=>['err_code'=>'save_error']];
        update_user_meta($id,'_itmar_ec_demo_member',true);
        wp_set_current_user($id);wp_set_auth_cookie($id,false,is_ssl());
        return ['success'=>true,'data'=>['redirect_url'=>home_url('/'),'mode'=>'demo']];
    }
    public function settings($r){return ['success'=>true,'status'=>'ok','connection'=>['mode'=>'demo','ok'=>true],'missing'=>[],'settings'=>['productPost'=>self::TYPE,'shop_domain'=>'','shop_id'=>'','headless_id'=>'','channel_name'=>'体験用','client_id'=>'','api_secret'=>'','admin_token'=>'','storefront_token'=>'','auth_mode'=>'demo']];}
    public function collections($r){
        $groups=[];
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'publish','numberposts'=>-1,'fields'=>'ids'])as$id){
            $p=$this->product((int)$id);$category=$p['category']??null;
            if(empty($category['id']))continue;
            $key=$category['id'];if(!isset($groups[$key]))$groups[$key]=['id'=>$key,'fullName'=>$category['fullName'],'count'=>0];$groups[$key]['count']++;
        }
        $groups=array_values($groups);usort($groups,static fn($a,$b)=>$b['count']<=>$a['count']);return$groups;
    }
    public function sync($r){if(!current_user_can('edit_posts'))return new \WP_Error('forbidden','権限がありません。',['status'=>403]);return ['success'=>true,'status'=>'local_only'];}
    public function product(int $id): array {
        $p=get_post($id);if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='publish')return [];
        $m=get_post_meta($id,'_itmar_demo_product',true);$m=is_array($m)?$m:[];
        $currency=(string)($m['currency']??'USD');$price=metadata_exists('post',$id,'prices_sales_price')?(string)get_post_meta($id,'prices_sales_price',true):(string)($m['price']??'10.00');
        $stock=metadata_exists('post',$id,'quantity')?(int)get_post_meta($id,'quantity',true):(int)($m['stock']??5);
        $regular=(string)get_post_meta($id,'prices_list_price',true);
        $thumbId=(int)get_post_thumbnail_id($id);
        $ids=array_values(array_unique(array_filter(array_merge([$thumbId],\Itmar\ShopifyClassPackage\Support\ProductImages::gallery($id)))));
        $edges=[];
        if(array_key_exists('imageIds',$m)||$ids){
            foreach($ids as$mediaId){
                $url=wp_get_attachment_url($mediaId);if(!$url)continue;
                $file=(string)get_attached_file($mediaId);$size=is_readable($file)?@getimagesize($file):false;
                $edges[]=['node'=>['mediaContentType'=>'IMAGE','image'=>['url'=>$url,'altText'=>$p->post_title,'width'=>$size[0]??640,'height'=>$size[1]??480]]];
            }
        }else{
            // Compatibility with older snapshots that stored only image URLs.
            foreach(array_unique($m['images']??[])as$url)$edges[]=['node'=>['mediaContentType'=>'IMAGE','image'=>['url'=>$url,'altText'=>$p->post_title,'width'=>640,'height'=>480]]];
        }
        return ['id'=>'gid://shopify/Product/'.(9000000+$id),'title'=>$p->post_title,'handle'=>$p->post_name,'description'=>$p->post_excerpt?:wp_strip_all_tags($p->post_content),'descriptionHtml'=>wpautop(esc_html($p->post_excerpt)),'createdAt'=>\Itmar\ShopifyClassPackage\Support\ProductCreationOrder::normalize((string)($m['createdAt']??''))?:gmdate('Y-m-d\TH:i:s\Z',strtotime($p->post_date_gmt.' UTC')),'updatedAt'=>$p->post_modified_gmt,'category'=>$m['category']??null,'tags'=>$m['tags']??[],'vendor'=>'ITMAR Demo','productType'=>$m['type']??'','media'=>['edges'=>$edges],'featuredImage'=>$edges[0]['node']['image']??null,'variants'=>['edges'=>[['node'=>['id'=>'gid://shopify/ProductVariant/'.(9000000+$id),'title'=>'Default Title','availableForSale'=>$stock>0,'quantityAvailable'=>$stock,'price'=>['amount'=>$price,'currencyCode'=>$currency],'compareAtPrice'=>$regular!==''?['amount'=>$regular,'currencyCode'=>$currency]:null]]]]];
    }
    public function products($r): array {
        $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'publish','numberposts'=>100,'fields'=>'ids','orderby'=>'ID','order'=>'ASC']);$items=[];$search=mb_strtolower(trim((string)$r->get_param('searchKeyWord')));
        foreach($ids as $id){$p=$this->product((int)$id);if($search!==''&&!str_contains(mb_strtolower($p['title'].' '.$p['description']),$search))continue;
            $categories=(array)$r->get_param('categoryIds');if($categories&&!in_array($p['category']['id']??'',$categories,true))continue;
            $from=strtotime((string)$r->get_param('updatedFrom'));$to=strtotime((string)$r->get_param('updatedTo'));$date=strtotime($p['updatedAt'].' UTC');if(($from&&$date<$from)||($to&&$date>$to))continue;$items[]=$p;}
        usort($items,static fn($a,$b)=>strcmp($b['createdAt'],$a['createdAt']));
        $total=count($items);$limit=max(1,min(50,(int)($r->get_param('itemNum')?:3)));$page=max(0,(int)$r->get_param('page'));
        return ['success'=>true,'products'=>array_slice($items,$page*$limit,$limit),'count'=>['count'=>$total,'precision'=>'EXACT'],'pageInfo'=>['hasNextPage'=>($page+1)*$limit<$total,'endCursor'=>(string)(($page+1)*$limit)]];
    }
    private function cartKey(): string {return 'itmar_demo_cart_'.get_current_user_id();}
    private function cartId(): string {return 'gid://shopify/Cart/demo-'.hash('sha256',get_option('itmar_ec_demo_instance').'|'.get_current_user_id());}
    public function validateCustomer(): void {
        check_ajax_referer('wp_rest','_wpnonce');wp_send_json_success(['authenticated'=>is_user_logged_in(),'valid'=>is_user_logged_in(),'wp_user_id'=>get_current_user_id(),'cart_id'=>is_user_logged_in()?$this->cartId():'']);
    }
    public function cart($r) {
        if(!is_user_logged_in())return new \WP_Error('demo_login','体験用会員でログインしてください。',['status'=>401]);
        $cartId=(string)$r->get_param('cartId');if($cartId!==''&&!hash_equals($this->cartId(),$cartId))return new \WP_Error('demo_cart_owner','別の会員のカートは操作できません。',['status'=>403]);
        $lines=get_option($this->cartKey(),[]);$mode=(string)$r->get_param('mode');
        if(!in_array($mode,['into_cart','trush_out','calc_again','soon_buy','go_shopify','go_checkout','bind_cart',''],true))return new \WP_Error('demo_mode','操作が正しくありません。',['status'=>400]);
        if(in_array($mode,['into_cart','soon_buy'],true)){
            $variant=(string)$r->get_param('productId');if(!preg_match('#^gid://shopify/ProductVariant/(\d+)$#',$variant,$m))return new \WP_Error('demo_product','商品が正しくありません。',['status'=>400]);$id=(int)$m[1]-9000000;$p=$this->product($id);if(!$p)return new \WP_Error('demo_product','商品が見つかりません。',['status'=>404]);
            if($mode==='soon_buy')$lines=[];$q=max(1,(int)$r->get_param('quantity'));$lines[$id]=($lines[$id]??0)+$q;
        }elseif($mode==='trush_out'){if(preg_match('/demo-line-(\d+)$/',(string)$r->get_param('lineId'),$m))unset($lines[(int)$m[1]]);
        }elseif($mode==='calc_again'){
            $form=json_decode((string)$r->get_param('form_data'),true)?:[];foreach($form as $line)if(is_array($line)&&preg_match('/demo-line-(\d+)$/',(string)($line['id']??''),$m)&&isset($lines[(int)$m[1]])){$q=max(0,(int)($line['quantity']??0));if($q)$lines[(int)$m[1]]=$q;else unset($lines[(int)$m[1]]);}
        }
        foreach($lines as $id=>$q){$p=$this->product((int)$id);$v=$p['variants']['edges'][0]['node']??[];if(!$p||$q>(int)($v['quantityAvailable']??0))return new \WP_Error('demo_stock','体験用の残り在庫を超えています。',['status'=>422]);}
        update_option($this->cartKey(),$lines,false);return $this->cartResponse($lines);
    }
    private function cartResponse(array $lines): array {
        $edges=[];$sum=0;$count=0;$currency='USD';foreach($lines as $id=>$q){$p=$this->product((int)$id);if(!$p)continue;$v=$p['variants']['edges'][0]['node'];$currency=$v['price']['currencyCode'];$sum+=(float)$v['price']['amount']*$q;$count+=$q;$edges[]=['node'=>['id'=>'gid://shopify/CartLine/demo-line-'.$id,'quantity'=>$q,'merchandise'=>array_merge($v,['product'=>$p])]];}
        $money=static fn($n)=>['amount'=>number_format($n,3,'.',''),'currencyCode'=>$currency];
        return ['success'=>true,'cartId'=>$this->cartId(),'buyerId'=>'demo-user-'.get_current_user_id(),'cartContents'=>$edges,'itemCount'=>$count,'checkoutUrl'=>home_url('/?itmar_ec_demo_checkout=1'),'estimatedCost'=>['subtotalAmount'=>$money($sum),'totalAmount'=>$money($sum),'totalTaxAmount'=>$money(0),'totalDutyAmount'=>$money(0)]];
    }
    public function logout($r): array {return ['success'=>true,'logout_url'=>html_entity_decode(wp_logout_url(home_url('/')),ENT_QUOTES)];}
    public function actions(): void {
        if(isset($_GET['itmar_ec_demo_editor'])){check_admin_referer('demo_editor');$admin=get_user_by('login','admin');if(!$admin||!user_can($admin,'manage_options'))wp_die('編集用アカウントがありません。');wp_set_current_user($admin->ID);wp_set_auth_cookie($admin->ID,false,is_ssl());wp_safe_redirect(home_url('/'));exit;}
        if(isset($_GET['itmar_ec_demo_checkout'])){nocache_headers();$cart=$this->cartResponse(get_option($this->cartKey(),[]));wp_die('<h1>注文内容の確認（体験用）</h1><p>実注文・決済は行いません。</p><p>商品数：'.(int)$cart['itemCount'].' / 合計：'.esc_html($cart['estimatedCost']['totalAmount']['amount'].' '.$cart['estimatedCost']['totalAmount']['currencyCode']).'</p><p><a href="'.esc_url(home_url('/')).'">商品サイトへ戻る</a></p>','体験用の注文確認',['response'=>200]);}
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||empty($_POST['itmar_demo_account']))return;
        check_admin_referer('itmar_demo_account');$mode=sanitize_key($_POST['itmar_demo_account']);$login=sanitize_user(wp_unslash($_POST['login']??''));$password=(string)wp_unslash($_POST['password']??'');
        if($mode==='register'){$email=sanitize_email(wp_unslash($_POST['email']??''));if(!is_email($email)||strlen($password)<8)wp_die('メール形式と8文字以上のパスワードを確認してください。');$id=wp_insert_user(['user_login'=>$login,'user_email'=>$email,'user_pass'=>$password,'role'=>'subscriber']);if(is_wp_error($id))wp_die(esc_html($id->get_error_message()));update_user_meta($id,'_itmar_ec_demo_member',true);}
        $user=wp_signon(['user_login'=>$login,'user_password'=>$password,'remember'=>false],is_ssl());if(is_wp_error($user))wp_die('ログインできませんでした。');wp_safe_redirect(home_url('/'));exit;
    }
    public function account(): string {
        $out='<p>この環境専用の体験用会員です。Shopifyへの登録・メール送信は行いません。架空のメールアドレスと、この体験だけで使うパスワードを入力してください。</p>';
        foreach(['login'=>'ログイン','register'=>'新規登録'] as $mode=>$label){$out.='<h2>'.$label.'</h2><form method="post"><input type="hidden" name="itmar_demo_account" value="'.$mode.'">'.wp_nonce_field('itmar_demo_account','_wpnonce',true,false).'<p><label>ユーザー名 <input name="login" autocomplete="username" required></label></p>'.($mode==='register'?'<p><label>体験用メール <input name="email" type="email" placeholder="demo@example.test" required></label></p>':'').'<p><label>パスワード <input name="password" type="password" minlength="8" autocomplete="'.($mode==='register'?'new-password':'current-password').'" required></label></p><button>'.$label.'</button></form>';}
        return $out;
    }
}
