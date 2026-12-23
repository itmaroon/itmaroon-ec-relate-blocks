<?php
namespace Itmar\ShopifyClassPackage\Support;
if(!defined('ABSPATH'))exit;

final class SiteSettings {
    public const SHOP_ID='shopify_shop_id';
    public const CUSTOMER_CLIENT='shopify_customer_client_id';
    public static function register(): void {
        add_action('init',[self::class,'migrate'],1);
        add_action('rest_api_init',static function(){register_rest_route('itmar-ec-relate/v1','/site-config',['methods'=>'GET','callback'=>static fn()=>self::publicConfig(),'permission_callback'=>'__return_true']);});
        // Keep legacy serialized HTML valid; only the rendered page uses the current site IDs.
        add_filter('render_block_itmar/product-block',static function($html){
            $p=new \WP_HTML_Tag_Processor($html);
            if($p->next_tag()){$p->set_attribute('data-shop_id',self::demo()?'':(string)get_option(self::SHOP_ID,''));$p->set_attribute('data-headless_id',self::demo()?'':(string)get_option(self::CUSTOMER_CLIENT,''));}
            return$p->get_updated_html();
        });
    }
    public static function demo(): bool {return defined('ITMAR_EC_DEMO_MODE')&&ITMAR_EC_DEMO_MODE;}
    public static function publicConfig(): array {
        if(self::demo())return ['productPost'=>'isk_product','shop_domain'=>'','configured'=>true,'mode'=>'demo'];
        $demo=self::demo();$domain=$demo?'':(string)get_option('shopify_shop_domain','');
        $credentials=AdminAccessToken::storedStaticToken()!==''||((string)get_option(AdminAccessToken::CLIENT_ID_OPTION,'')!==''&&(string)get_option(AdminAccessToken::CLIENT_SECRET_OPTION,'')!=='');
        $out=['productPost'=>$demo?'isk_product':(string)get_option('itmar_product_post','product'),'shop_domain'=>$domain,'configured'=>$demo||($domain!==''&&$credentials&&(string)get_option('shopify_storefront_token','')!==''),'mode'=>$demo?'demo':'live'];
        if(current_user_can('manage_options'))$out['settings_url']=admin_url('tools.php?page=itmar-commerce-sync');
        return$out;
    }
    public static function migrate(): void {
        if(self::demo())return;
        $domain=ShopifyApi::normalizeShopDomain((string)get_option('shopify_shop_domain',''));if($domain==='')return;
        if(get_option('itmar_ec_site_settings_migrated')===$domain)return;
        $values=['shopId'=>[],'headlessId'=>[]];
        $walk=static function($blocks)use(&$walk,&$values,$domain){foreach($blocks as$b){
            if(($b['blockName']??'')==='itmar/product-block'){
                $a=$b['attrs'];if(ShopifyApi::normalizeShopDomain((string)($a['storeUrl']??''))===$domain)foreach($values as$key=>$_){$v=trim((string)($a[$key]??''));if($v!=='')$values[$key][$v]=true;}
            }
            $walk($b['innerBlocks']);
        }};
        foreach(get_posts(['post_type'=>['page','post','wp_block','wp_template','wp_template_part'],'post_status'=>['publish','draft','pending','private'],'numberposts'=>-1])as$post)$walk(parse_blocks($post->post_content));
        $conflicts=[];
        foreach(['shopId'=>self::SHOP_ID,'headlessId'=>self::CUSTOMER_CLIENT]as$key=>$option){
            if((string)get_option($option,'')!=='')continue;
            if(count($values[$key])===1)update_option($option,(string)array_key_first($values[$key]),false);
            elseif(count($values[$key])>1)$conflicts[]=$key;
        }
        update_option('itmar_ec_site_settings_conflicts',$conflicts,false);
        update_option('itmar_ec_site_settings_migrated',$domain,false);
    }
    public static function save(array $input): void {
        $domain=ShopifyApi::normalizeShopDomain(trim((string)($input['shop_domain']??'')));
        $type=sanitize_key((string)($input['product_post_type']??''));
        if(!preg_match('/^[a-z0-9][a-z0-9-]*\.myshopify\.com$/D',$domain))throw new \InvalidArgumentException('Shopifyのmyshopify.comドメインを入力してください。');
        if(!$type||!get_post_type_object($type)||in_array($type,['attachment','revision','wp_block','wp_template','wp_template_part'],true))throw new \InvalidArgumentException('商品用の投稿タイプを選択してください。');
        $map=['shop_domain'=>'shopify_shop_domain','product_post_type'=>'itmar_product_post','channel_name'=>'shopify_channel_name','shop_id'=>self::SHOP_ID,'customer_client_id'=>self::CUSTOMER_CLIENT,'client_id'=>AdminAccessToken::CLIENT_ID_OPTION];
        $values=['shop_domain'=>$domain,'product_post_type'=>$type];
        foreach(['channel_name','shop_id','customer_client_id','client_id']as$key)$values[$key]=sanitize_text_field(trim((string)($input[$key]??'')));
        foreach(['shop_id','customer_client_id']as$key)if($values[$key]!==''&&!preg_match('/^[A-Za-z0-9_-]+$/D',$values[$key]))throw new \InvalidArgumentException('ショップID・顧客認証用Client IDの形式を確認してください。');
        $secrets=['client_secret'=>AdminAccessToken::CLIENT_SECRET_OPTION,'admin_token'=>'shopify_admin_token','storefront_token'=>'shopify_storefront_token'];
        foreach($secrets as$key=>$option){$value=trim((string)($input[$key]??''));if($value!==''&&(str_contains($value,'*')||strlen($value)<8))throw new \InvalidArgumentException('認証情報はマスク表示ではなく、新しい値を入力してください。');}
        $authChanged=false;
        foreach($map as$key=>$option)if((string)get_option($option,'')!==$values[$key]){update_option($option,$values[$key],false);$authChanged=true;}
        foreach($secrets as$key=>$option){
            $value=trim((string)($input[$key]??''));
            if($value!==''||!empty($input['clear_'.$key])){update_option($option,sanitize_text_field($value),false);$authChanged=true;}
        }
        if($authChanged){AdminAccessToken::forget();delete_option('itmar_shopify_catalog_scan_requested_at');}
        delete_option('itmar_ec_site_settings_conflicts');update_option('itmar_ec_site_settings_migrated',$domain,false);
    }
}
