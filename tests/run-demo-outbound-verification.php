<?php
// Explicitly authorized real update of the dedicated verification product only.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Support\{AdminAccessToken,ProductImages,ShopifyApi};
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
$postId=7304;$domain=(string)get_option('shopify_shop_domain');$post=get_post($postId);
if($domain!=='itmar-showroom-demo.myshopify.com'||!$post||$post->post_type!=='goods'||$post->post_status!=='publish'||!str_starts_with($post->post_title,'【同期確認用】')||get_post_meta($postId,'_itmar_shopify_shop_domain',true)!==$domain)throw new RuntimeException('Verification product guard failed');
$productId=(string)get_post_meta($postId,'shopify_product_id',true);if(!ctype_digit($productId))throw new RuntimeException('Missing product link');
$uploaded=[];$blocked=0;$calls=[];$allowedDelete=[];
add_filter('pre_http_request',static function($pre,$args,$url)use($domain,$productId,&$blocked,&$calls,&$allowedDelete){
    $host=wp_parse_url($url,PHP_URL_HOST);$path=wp_parse_url($url,PHP_URL_PATH);$method=$args['method']??'GET';
    if($host===$domain){
        if($method==='POST'&&$path==='/admin/oauth/access_token')return$pre;
        $base='/admin/api/'.ShopifyApi::ADMIN_VERSION.'/products/'.$productId;
        if(($path===$base.'.json'&&in_array($method,['GET','PUT'],true))||($path===$base.'/images.json'&&in_array($method,['GET','POST'],true))||($method==='DELETE'&&in_array($path,$allowedDelete,true))){$calls[]=['method'=>$method,'path'=>$path];return$pre;}
    }
    $blocked++;return new WP_Error('verification_product_only','Request outside the authorized verification product was blocked.');
},PHP_INT_MAX,3);
add_filter('http_response',static function($response,$args,$url)use(&$uploaded,&$allowedDelete,$domain,$productId){
    if(wp_parse_url($url,PHP_URL_HOST)!==$domain)return$response;
    $path=wp_parse_url($url,PHP_URL_PATH);$base='/admin/api/'.ShopifyApi::ADMIN_VERSION.'/products/'.$productId;
    $method=$args['method']??'GET';$data=json_decode(wp_remote_retrieve_body($response),true);
    if($method==='GET'&&$path===$base.'/images.json')foreach($data['images']??[]as$image)$allowedDelete[]=$base.'/images/'.$image['id'].'.json';
    if($method==='POST'&&$path===$base.'/images.json'&&!empty($data['image']['id']))$uploaded[]=(string)$data['image']['id'];
    return$response;
},10,3);
AdminAccessToken::register();
require_once WP_PLUGIN_DIR.'/secure-custom-fields/secure-custom-fields.php';acf()->init();
register_post_type('goods',['public'=>true,'supports'=>['title','editor','excerpt','thumbnail','custom-fields']]);
$token=(string)get_option('shopify_admin_token');if(!$token)throw new RuntimeException('No Admin API token');
$read=static function()use($domain,$productId,$token){
    $r=wp_remote_get(ShopifyApi::adminUrl($domain,'products/'.$productId.'.json'),['headers'=>['X-Shopify-Access-Token'=>$token],'timeout'=>30]);
    if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)throw new RuntimeException('Cannot read verification product');
    $body=json_decode(wp_remote_retrieve_body($r),true);if(empty($body['product']))throw new RuntimeException('Invalid product response');return$body['product'];
};
$remoteBefore=$read();$stamp=gmdate('Ymd-His');$dir=__DIR__.'/output';wp_mkdir_p($dir);
$backup=['post_id'=>$postId,'excerpt'=>$post->post_excerpt,'content'=>$post->post_content,'thumbnail'=>(int)get_post_thumbnail_id($postId),'gallery'=>ProductImages::gallery($postId),'remote'=>$remoteBefore];
if(file_put_contents($dir.'/outbound-live-'.$stamp.'-before.json',wp_json_encode($backup,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE))===false)throw new RuntimeException('Backup failed');
require_once ABSPATH.'wp-admin/includes/image.php';
// Plain-color PNG fixtures, created locally without changing any existing image.
$chunk=static fn($type,$bytes)=>pack('N',strlen($bytes)).$type.$bytes.pack('N',crc32($type.$bytes));
$gallery=[];$uploads=wp_upload_dir();
foreach([[37,99,235],[234,88,12]]as$i=>$rgb){
    $name='itmar-sync-verification-'.$stamp.'-'.($i+1).'.png';$path=$uploads['path'].'/'.$name;
    $row="\0".str_repeat(chr($rgb[0]).chr($rgb[1]).chr($rgb[2]),320);
    $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',320,180,8,2,0,0,0)).$chunk('IDAT',gzcompress(str_repeat($row,180))).$chunk('IEND','');
    if(file_put_contents($path,$png)===false)throw new RuntimeException('Cannot write gallery fixture');
    $id=wp_insert_attachment(['post_mime_type'=>'image/png','post_title'=>'同期確認用ギャラリー '.($i+1).' '.$stamp,'post_status'=>'inherit'],$path,$postId,true);
    if(is_wp_error($id))throw new RuntimeException('Cannot register gallery fixture');
    wp_update_attachment_metadata($id,wp_generate_attachment_metadata($id,$path));$gallery[]=(int)$id;
}
$excerpt='WordPress抜粋の同期確認 '.$stamp.'：商品の概要です。';
$detail='WordPress本文の同期確認 '.$stamp.'：商品の詳しい説明です。';
$content='<!-- wp:paragraph --><p>'.esc_html($detail).'</p><!-- /wp:paragraph -->';
$saved=wp_update_post(wp_slash(['ID'=>$postId,'post_excerpt'=>$excerpt,'post_content'=>$content]),true);if(is_wp_error($saved))throw new RuntimeException('Cannot update verification post');
$field=null;foreach(acf_get_field_groups(['post_id'=>$postId])as$group)foreach(acf_get_fields($group)?:[]as$f)if($f['name']==='gallery')$field=$f['key'];
if(!$field)throw new RuntimeException('No gallery field for verification product');
update_field($field,$gallery,$postId);
if(ProductImages::gallery($postId)!==$gallery)throw new RuntimeException('Gallery save failed');
delete_post_meta($postId,'_itmar_shopify_creation_started_at');
$result=(new ProductController())->syncProductFromPost($postId);
if(is_wp_error($result))throw new RuntimeException('Verification product synchronization failed: '.$result->get_error_message());
$remoteAfter=$read();$body=(string)($remoteAfter['body_html']??'');$plain=html_entity_decode(wp_strip_all_tags($body),ENT_QUOTES|ENT_HTML5,'UTF-8');
$expectedIds=array_merge([(int)get_post_thumbnail_id($postId)],$gallery);$remoteImages=$remoteAfter['images']??[];
$descriptionOk=str_contains($plain,$excerpt)&&str_contains($plain,$detail)&&strpos($plain,$excerpt)<strpos($plain,$detail)&&!str_contains($body,'<!-- wp:');
$imagesOk=count($uploaded)===count($expectedIds)&&array_map('strval',array_column($remoteImages,'id'))===$uploaded;
foreach($expectedIds as$i=>$id){$size=getimagesize(get_attached_file($id));if(!$size||(int)($remoteImages[$i]['width']??0)!==$size[0]||(int)($remoteImages[$i]['height']??0)!==$size[1])$imagesOk=false;}
$commerceBefore=['status'=>$remoteBefore['status'],'variants'=>$remoteBefore['variants']];$commerceAfter=['status'=>$remoteAfter['status'],'variants'=>$remoteAfter['variants']];
// Shopify updates timestamps inside variants as part of product updates; compare commerce fields only.
$commerce=static function($v){return array_map(static fn($row)=>array_intersect_key($row,array_flip(['id','price','compare_at_price','inventory_quantity','sku','inventory_policy'])),$v);};
$commerceOk=$commerceBefore['status']===$commerceAfter['status']&&$commerce($commerceBefore['variants'])===$commerce($commerceAfter['variants']);
$report=['post_id'=>$postId,'title'=>$post->post_title,'stamp'=>$stamp,'description_matches'=>$descriptionOk,'images_match_uploaded_order_and_dimensions'=>$imagesOk,'remote_image_count'=>count($remoteImages),'gallery_attachment_ids'=>$gallery,'commerce_unchanged'=>$commerceOk,'blocked_requests'=>$blocked,'calls'=>$calls,'remote_after'=>$remoteAfter];
file_put_contents($dir.'/outbound-live-'.$stamp.'-result.json',wp_json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo wp_json_encode(array_diff_key($report,array_flip(['remote_after','calls'])),JSON_UNESCAPED_UNICODE)."\n";
if(!$descriptionOk||!$imagesOk||!$commerceOk||$blocked)throw new RuntimeException('Live verification did not pass; inspect local report');
