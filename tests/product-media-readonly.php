<?php
// Read a demo-store product, import into a disposable local draft, then remove it.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
use Itmar\ShopifyClassPackage\Support\ProductImages;
$domain=(string)get_option('shopify_shop_domain');if($domain!=='itmar-showroom-demo.myshopify.com')throw new RuntimeException('Demo store only');
\Itmar\ShopifyClassPackage\Support\AdminAccessToken::register();
add_filter('pre_http_request',static function($pre,$args,$url)use($domain){
    $host=wp_parse_url($url,PHP_URL_HOST);$method=$args['method']??'GET';$body=json_decode($args['body']??'{}',true);
    if($host===$domain&&$method==='POST'&&str_starts_with(ltrim($body['query']??''),'query ImportProductImages'))return$pre;
    if($host===$domain&&$method==='POST'&&wp_parse_url($url,PHP_URL_PATH)==='/admin/oauth/access_token')return$pre;
    if($host==='cdn.shopify.com'&&$method==='GET')return$pre;
    return new WP_Error('readonly_fixture','Only read-only demo image requests are permitted.');
},PHP_INT_MAX,3);
$type=(string)get_option('itmar_product_post','goods');register_post_type($type,['public'=>false,'supports'=>['title','thumbnail','custom-fields']]);
$sources=get_posts(['post_type'=>$type,'post_status'=>['publish','draft'],'numberposts'=>1,'meta_key'=>'_itmar_shopify_cache_image_url','meta_compare'=>'!=','meta_value'=>'']);
if(!$sources)throw new RuntimeException('No synced product');
$productId=(string)get_post_meta($sources[0]->ID,'shopify_product_id',true);
$fetch=new ReflectionMethod(ProductController::class,'fetchProductImages');$images=$fetch->invoke(new ProductController(),$productId);
if(!$images)throw new RuntimeException('No image returned');
$postId=wp_insert_post(['post_type'=>$type,'post_status'=>'draft','post_title'=>'Disposable read-only product media fixture'],true);if(is_wp_error($postId))throw new RuntimeException('Cannot create fixture');
try{
    ProductImages::import($postId,$images,$domain,$productId);
    $thumb=(int)get_post_thumbnail_id($postId);$gallery=ProductImages::gallery($postId);
    if(!$thumb||count($gallery)!==count($images)-1)throw new RuntimeException('Image mapping failed');
    ProductImages::import($postId,$images,$domain,$productId);
    if((int)get_post_thumbnail_id($postId)!==$thumb||ProductImages::gallery($postId)!==$gallery)throw new RuntimeException('Image reuse failed');
    echo wp_json_encode(['real_demo_read_only'=>true,'images'=>count($images),'featured'=>1,'gallery'=>count($gallery),'reused'=>true])."\n";
}finally{
    foreach(get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$postId,'numberposts'=>-1,'fields'=>'ids'])as$id)wp_delete_attachment($id,true);
    wp_delete_post($postId,true);
}
