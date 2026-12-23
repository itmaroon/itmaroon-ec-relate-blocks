<?php
// Real WP/SCF validation; all database writes are rolled back and HTTP is blocked.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Interface\Admin\CommerceSyncPage;
use Itmar\ShopifyClassPackage\Support\ProductImageFields;
if(get_option('shopify_shop_domain')!=='itmar-showroom-demo.myshopify.com')throw new RuntimeException('Demo only');
add_filter('pre_option_shopify_admin_token',static fn()=> 'fixture-no-network');
add_filter('pre_http_request',static fn()=>new WP_Error('test_offline','No external HTTP'),PHP_INT_MAX);
register_post_type('goods',['public'=>true,'supports'=>['title','editor','thumbnail','custom-fields']]);
require_once WP_PLUGIN_DIR.'/secure-custom-fields/secure-custom-fields.php';acf()->init();
acf_add_local_field_group(['key'=>'group_manual_fixture','title'=>'Image selection fixture','fields'=>[
 ['key'=>'field_manual_image','name'=>'alternate_photo','label'=>'Alternate photo','type'=>'image'],
 ['key'=>'field_manual_gallery','name'=>'alternate_gallery','label'=>'Alternate gallery','type'=>'gallery'],
 ['key'=>'field_manual_text','name'=>'not_an_image','label'=>'Text','type'=>'text'],
 ['key'=>'field_manual_group','name'=>'media_group','label'=>'Media group','type'=>'group','sub_fields'=>[['key'=>'field_manual_nested','name'=>'nested_photo','label'=>'Nested image','type'=>'image']]],
],'location'=>[[['param'=>'post_type','operator'=>'==','value'=>'goods']]]]);
acf_add_local_field_group(['key'=>'group_manual_other','title'=>'Other type','fields'=>[['key'=>'field_manual_page_image','name'=>'page_image','label'=>'Page image','type'=>'image']],'location'=>[[['param'=>'post_type','operator'=>'==','value'=>'page']]]]);
wp_set_current_user(1);load_textdomain('itmaroon-ec-relate-blocks',dirname(__DIR__).'/languages/itmaroon-ec-relate-blocks-ja.mo');
$page=new CommerceSyncPage();$page->register();$checks=[];$check=static function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$available=ProductImageFields::available('goods');
$check('discover image and gallery fields including nested groups',isset($available['field_manual_image'],$available['field_manual_gallery'],$available['field_manual_nested'])&&$available['field_manual_nested']['name']==='media_group_nested_photo');
$check('exclude text and unrelated post type fields',!isset($available['field_manual_text'])&&!isset($available['field_manual_page_image']));
$render=new ReflectionMethod(CommerceSyncPage::class,'renderSyncForm');ob_start();$render->invoke($page);$html=ob_get_clean();
$check('Japanese headings identify both directions and bulk scope',str_contains($html,'Shopify → WordPress：商品を取り込む')&&str_contains($html,'WordPress → Shopify：すべての公開投稿を送信する'));
$check('image checkboxes replace the individual product selector',str_contains($html,'name="image_fields[]"')&&str_contains($html,'value="field_manual_image"')&&!str_contains($html,'name="post_id"'));
$check('separate save-only and queue-all controls',str_contains($html,'value="save_fields"')&&str_contains($html,'value="queue_all"')&&str_contains($html,'name="product_post_type" value="goods"'));
class BulkSyncRedirect extends RuntimeException {}
class BulkSyncDenied extends RuntimeException {}
remove_filter('wp_redirect','WP_CLI\Utils\wp_redirect_handler');
add_filter('wp_redirect',static function($url){throw new BulkSyncRedirect($url);},PHP_INT_MAX);
$die=static fn()=>static function(){throw new BulkSyncDenied('Denied');};add_filter('wp_die_handler',$die,PHP_INT_MAX);add_filter('wp_die_cli_handler',$die,PHP_INT_MAX);
$submit=static function($values)use($page){$_POST=$_REQUEST=$values;try{$page->handleUploadProducts();}catch(BulkSyncRedirect $e){return get_transient('itmar_commerce_admin_notice_1');}throw new RuntimeException('Expected redirect');};
global $wpdb;$queue=$wpdb->prefix.'itmar_commerce_queue';
foreach([$queue,$wpdb->postmeta,$wpdb->options]as$t)if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB')throw new RuntimeException('Transaction required');
$ids=get_posts(['post_type'=>'goods','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']);if(!$ids)throw new RuntimeException('No products');
$where=implode(',',array_map('intval',$ids));$queueBefore=$wpdb->get_results("SELECT * FROM {$queue} WHERE post_id IN ($where) ORDER BY id",ARRAY_A);
$metaBefore=$wpdb->get_results("SELECT * FROM {$wpdb->postmeta} WHERE post_id=7304 ORDER BY meta_id",ARRAY_A);$settingsBefore=get_option(ProductImageFields::OPTION,[]);
$wpdb->query('START TRANSACTION');
try{
 $_POST=$_REQUEST=['_wpnonce'=>'invalid'];$denied=false;try{$page->handleUploadProducts();}catch(BulkSyncDenied $e){$denied=true;}$check('bad nonce rejected',$denied);
 wp_set_current_user(0);$denied=false;try{$page->handleUploadProducts();}catch(BulkSyncDenied $e){$denied=true;}$check('non-admin rejected',$denied);wp_set_current_user(1);
 $base=['_wpnonce'=>wp_create_nonce('itmar_commerce_upload_products'),'product_post_type'=>'goods','upload_mode'=>'save_fields','image_fields'=>['field_manual_image','field_manual_gallery','field_manual_nested']];
 $notice=$submit($base);$settings=get_option(ProductImageFields::OPTION);
 $check('save-only persists per-type selection',($notice['type']??'')==='success'&&$settings['goods']===$base['image_fields']);
 $check('saving fields does not queue products',$queueBefore===$wpdb->get_results("SELECT * FROM {$queue} WHERE post_id IN ($where) ORDER BY id",ARRAY_A));
 foreach($settingsBefore as$type=>$keys)if($type!=='goods')$check('other type selection preserved: '.$type,$settings[$type]===$keys);
 $legacy=(array)get_post_meta(7304,'gallery',true);$thumb=(int)get_post_thumbnail_id(7304);$extra=(int)($legacy[0]??0);$second=(int)($legacy[1]??0);if(!$thumb||!$extra||!$second)throw new RuntimeException('Need fixture media');
 update_field('field_manual_image',$extra,7304);update_field('field_manual_gallery',[$extra,$second],7304);update_field('field_manual_group',['nested_photo'=>$thumb],7304);
 $check('custom names, nested image IDs and deduplication work',ProductImageFields::images(7304)===[$extra,$second,$thumb]);
 $sent=[];$methods=[];
 $mock=static function($pre,$args,$url)use(&$sent,&$methods){
     if(wp_parse_url($url,PHP_URL_HOST)!=='fixture.invalid')return$pre;
     $method=$args['method']??'GET';$methods[]=$method;
     if($method==='GET')$body=['images'=>[['id'=>'old']]];
     elseif($method==='POST'){$data=json_decode($args['body'],true);$sent[]=hash('sha256',base64_decode($data['image']['attachment']));$body=['image'=>['id'=>'new-'.count($sent)]];}
     else $body=[];
     return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>wp_json_encode($body),'cookies'=>[]];
 };
 add_filter('pre_http_request',$mock,PHP_INT_MAX,3);
 $send=new ReflectionMethod(\Itmar\ShopifyClassPackage\Interface\Rest\ProductController::class,'syncImages');
 $send->invoke(new \Itmar\ShopifyClassPackage\Interface\Rest\ProductController(),7304,'fixture.invalid','fixture','900');
 remove_filter('pre_http_request',$mock,PHP_INT_MAX);
 $check('actual upload uses featured plus selected custom fields, not the legacy gallery',$sent===array_map(static fn($id)=>hash_file('sha256',get_attached_file($id)),[$thumb,$extra,$second])&&$methods===['GET','POST','POST','POST','DELETE']);
 $notice=$submit(array_merge($base,['image_fields'=>['field_manual_text']]));$check('non-image field injection rejected',($notice['type']??'')==='error'&&get_option(ProductImageFields::OPTION)['goods']===$base['image_fields']);
 $notice=$submit(array_merge($base,['product_post_type'=>'page']));$check('stale or different post type rejected',($notice['type']??'')==='error');
 $notice=$submit(array_merge($base,['image_fields'=>[]]));$check('empty selection means featured only',($notice['type']??'')==='success'&&ProductImageFields::images(7304)===[]);
 $notice=$submit(array_merge($base,['upload_mode'=>'queue_all']));$count=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue} WHERE post_id IN ($where) AND direction='outbound' AND status IN ('pending','retry')");
 $check('all published products queued without individual selection',($notice['type']??'')==='success'&&$count===count($ids));
 $notice=$submit(array_merge($base,['upload_mode'=>'queue_all']));$again=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$queue} WHERE post_id IN ($where) AND direction='outbound' AND status IN ('pending','retry')");$check('repeated bulk requests coalesce jobs',$count===$again);
}finally{$wpdb->query('ROLLBACK');}
$check('queue and fixture meta writes rolled back',$queueBefore===$wpdb->get_results("SELECT * FROM {$queue} WHERE post_id IN ($where) ORDER BY id",ARRAY_A)&&$metaBefore===$wpdb->get_results("SELECT * FROM {$wpdb->postmeta} WHERE post_id=7304 ORDER BY meta_id",ARRAY_A));
echo wp_json_encode(['passed'=>count($checks),'published_products'=>count($ids),'checks'=>$checks])."\n";
