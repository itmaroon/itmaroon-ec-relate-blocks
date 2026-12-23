<?php
// Apply the one-time public-ID migration, then validate saves in a rolled-back transaction.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Support\{SiteSettings,AdminAccessToken};
use Itmar\ShopifyClassPackage\Interface\Admin\CommerceSyncPage;
if(get_option('shopify_shop_domain')!=='itmar-showroom-demo.myshopify.com')throw new RuntimeException('Demo only');
add_filter('pre_http_request',static fn()=>new WP_Error('offline','No HTTP in settings verification'),PHP_INT_MAX);
register_post_type('goods',['label'=>'商品','public'=>true,'show_ui'=>true]);
$posts=get_posts(['post_type'=>['page','post','wp_block','wp_template','wp_template_part'],'post_status'=>['publish','draft','private','pending'],'numberposts'=>-1]);
$hashes=static function()use($posts){$out=[];foreach($posts as$p)$out[$p->ID]=hash('sha256',(string)get_post_field('post_content',$p->ID));return$out;};$before=$hashes();
$secrets=['itmar_shopify_client_secret','shopify_admin_token','shopify_storefront_token'];$secretBefore=[];foreach($secrets as$key)$secretBefore[$key]=get_option($key,'');
SiteSettings::migrate();$checks=[];$check=static function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$check('legacy public identifiers migrated without conflicts',(string)get_option(SiteSettings::SHOP_ID)!==''&&(string)get_option(SiteSettings::CUSTOMER_CLIENT)!==''&&!get_option('itmar_ec_site_settings_conflicts',[]));
$check('all source post, template and pattern content unchanged',$before===$hashes());
foreach($secrets as$key)$check('existing credential preserved: '.$key,$secretBefore[$key]===get_option($key,''));
wp_set_current_user(0);$public=SiteSettings::publicConfig();$check('public configuration contains no credentials or admin link',!array_diff(array_keys($public),['productPost','shop_domain','configured','mode'])&&$public['productPost']==='goods');
wp_set_current_user(1);$check('administrator receives settings link',str_contains(SiteSettings::publicConfig()['settings_url']??'','itmar-commerce-sync'));
SiteSettings::register();$html=apply_filters('render_block_itmar/product-block','<div class="wp-block-itmar-product-block" data-shop_id="obsolete" data-headless_id="obsolete"><p>Design retained</p></div>');$p=new WP_HTML_Tag_Processor($html);$p->next_tag();
$check('runtime uses site IDs while preserving inner design',$p->get_attribute('data-shop_id')===(string)get_option(SiteSettings::SHOP_ID)&&$p->get_attribute('data-headless_id')===(string)get_option(SiteSettings::CUSTOMER_CLIENT)&&str_contains($html,'<p>Design retained</p>'));
$render=new ReflectionMethod(CommerceSyncPage::class,'renderSiteSettings');ob_start();$render->invoke(new CommerceSyncPage());$form=ob_get_clean();
$check('connection form uses blank password inputs and site fields',str_contains($form,'name="product_post_type"')&&str_contains($form,'name="customer_client_id"')&&str_contains($form,'value="" autocomplete="new-password"'));
foreach($secretBefore as$value)if(strlen((string)$value)>8)$check('secret value absent from form',!str_contains($form,$value));
$request=new WP_REST_Request('POST');$request->set_body_params(['shop_domain'=>'foreign.myshopify.com']);$response=(new \Itmar\ShopifyClassPackage\Interface\Rest\SettingsController())->saveTokens($request);$check('old editor autosave cannot change site connection',is_wp_error($response)&&$response->get_error_code()==='settings_moved'&&get_option('shopify_shop_domain')==='itmar-showroom-demo.myshopify.com');
$input=['shop_domain'=>get_option('shopify_shop_domain'),'product_post_type'=>'goods','channel_name'=>get_option('shopify_channel_name'),'shop_id'=>get_option(SiteSettings::SHOP_ID),'customer_client_id'=>get_option(SiteSettings::CUSTOMER_CLIENT),'client_id'=>get_option(AdminAccessToken::CLIENT_ID_OPTION)];
global$wpdb;$wpdb->query('START TRANSACTION');
try{
 SiteSettings::save($input+['client_secret'=>'','admin_token'=>'','storefront_token'=>'']);foreach($secretBefore as$key=>$value)$check('blank input preserves credential: '.$key,get_option($key,'')===$value);
 $failed=false;try{SiteSettings::save(array_merge($input,['shop_domain'=>'example.com']));}catch(InvalidArgumentException $e){$failed=true;}$check('invalid store domain rejected',$failed);
 $failed=false;try{SiteSettings::save(array_merge($input,['product_post_type'=>'revision']));}catch(InvalidArgumentException $e){$failed=true;}$check('invalid post type rejected',$failed);
 $failed=false;try{SiteSettings::save(array_merge($input,['channel_name'=>'must-not-change','client_secret'=>'********']));}catch(InvalidArgumentException $e){$failed=true;}$check('masked secret rejected before modifying settings',$failed&&get_option('shopify_channel_name')===$input['channel_name']);
 $linked=static function($value,$userId,$key){return$key==='shopify_customer_id'?[1]:$value;};add_filter('get_user_metadata',$linked,10,3);
 $request=new WP_REST_Request('POST');$request->set_header('Content-Type','application/json');$request->set_body(wp_json_encode(['shop_id'=>'obsolete','client_id'=>'obsolete','return_url'=>home_url('/e-commerce-site-block-test-page/')]));
 $response=(new \Itmar\ShopifyClassPackage\Interface\Rest\CustomerController())->oauthStart($request);$data=$response->get_data();$url=$data['authorization_url']??'';parse_str(wp_parse_url($url,PHP_URL_QUERY)??'',$query);
 $check('OAuth ignores legacy client values and uses site settings',$response->get_status()===200&&str_contains($url,'/authentication/'.get_option(SiteSettings::SHOP_ID).'/oauth/authorize')&&($query['client_id']??'')===get_option(SiteSettings::CUSTOMER_CLIENT)&&($query['redirect_uri']??'')===home_url('/shopify-auth-callback/'));
 remove_filter('get_user_metadata',$linked,10);
 class SiteSettingsRedirect extends RuntimeException {} class SiteSettingsDenied extends RuntimeException {}
 remove_filter('wp_redirect','WP_CLI\Utils\wp_redirect_handler');add_filter('wp_redirect',static function(){throw new SiteSettingsRedirect();},PHP_INT_MAX);
 $die=static fn()=>static function(){throw new SiteSettingsDenied();};add_filter('wp_die_handler',$die,PHP_INT_MAX);add_filter('wp_die_cli_handler',$die,PHP_INT_MAX);
 $_POST=$_REQUEST=['_wpnonce'=>'bad'];$denied=false;try{(new CommerceSyncPage())->handleSiteSettings();}catch(SiteSettingsDenied $e){$denied=true;}$check('connection save rejects invalid nonce',$denied);
 wp_set_current_user(0);$denied=false;try{(new CommerceSyncPage())->handleSiteSettings();}catch(SiteSettingsDenied $e){$denied=true;}$check('connection save requires administrator',$denied);wp_set_current_user(1);
 $_POST=$_REQUEST=$input+['_wpnonce'=>wp_create_nonce('itmar_ec_site_settings')];$redirect=false;try{(new CommerceSyncPage())->handleSiteSettings();}catch(SiteSettingsRedirect $e){$redirect=true;}$notice=get_transient('itmar_commerce_admin_notice_1');$check('administrator can explicitly save site settings',$redirect&&($notice['type']??'')==='success');
}finally{$wpdb->query('ROLLBACK');}
echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks,'source_posts_unchanged'=>count($posts)])."\n";
