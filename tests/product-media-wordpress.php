<?php
// WP-CLI --skip-plugins --skip-themes eval-file ... ; all external HTTP is mocked.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
use Itmar\ShopifyClassPackage\Support\ProductImages;
register_post_type('goods',['public'=>false,'supports'=>['title','editor','excerpt','thumbnail','custom-fields']]);
add_filter('pre_option_itmar_product_post',static fn()=> 'goods');
add_filter('pre_option_shopify_shop_domain',static fn()=> 'fixture.myshopify.com');
add_filter('pre_option_shopify_admin_token',static fn()=> 'fixture-only');
$pages=0;$downloads=0;$fail=false;$version=1;$checks=[];$postId=0;$outbound=[];
$check=static function($name,$condition)use(&$checks){if(!$condition)throw new RuntimeException($name);$checks[]=$name;};
add_filter('pre_http_request',static function($pre,$args,$url)use(&$pages,&$downloads,&$fail,&$version,&$outbound){
    $host=wp_parse_url($url,PHP_URL_HOST);
    if($host==='fixture.myshopify.com'){
        $body=json_decode($args['body']??'{}',true);
        if(!str_ends_with(wp_parse_url($url,PHP_URL_PATH),'graphql.json')){
            $method=$args['method']??'GET';$outbound[]=[$method,wp_parse_url($url,PHP_URL_PATH),$body];
            if(isset($body['product']))$data=['product'=>array_merge($body['product'],['id'=>'90000000000000001','variants'=>[]])];
            elseif($method==='GET')$data=['images'=>[['id'=>'old-image']]];
            elseif($method==='POST')$data=['image'=>['id'=>'upload-'.count($outbound)]];
            else $data=[];
            return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>wp_json_encode($data),'cookies'=>[]];
        }
        if(!str_contains($body['query']??'','ImportProductImages'))return new WP_Error('fixture_only','Unexpected Shopify request');
        $pages++;$after=$body['variables']['after']??null;
        $image=['mediaContentType'=>'IMAGE','image'=>['url'=>'https://cdn.shopify.com/fixture-'.($after?'second':'first').'-'.$version.'.png','altText'=>$after?'Second':'First']];
        return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>[],'body'=>wp_json_encode(['data'=>['product'=>['media'=>['nodes'=>[$image],'pageInfo'=>['hasNextPage'=>!$after,'endCursor'=>$after?'done':'next']]]]]),'cookies'=>[]];
    }
    if($host==='cdn.shopify.com'&&str_contains($url,'/fixture-')){
        $downloads++;if($fail&&str_contains($url,'second'))return new WP_Error('fixture_download','Deliberate second-image failure');
        $bytes=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jc1sAAAAASUVORK5CYII=');
        if(!empty($args['stream']))file_put_contents($args['filename'],$bytes);
        return ['response'=>['code'=>200,'message'=>'OK'],'headers'=>['content-type'=>'image/png'],'body'=>empty($args['stream'])?$bytes:'','cookies'=>[]];
    }
    return new WP_Error('fixture_only','External HTTP disabled in this test');
},PHP_INT_MAX,3);
if(($args[0]??'')==='acf'){
    require_once WP_PLUGIN_DIR.'/secure-custom-fields/secure-custom-fields.php';acf()->init();
    acf_add_local_field_group(['key'=>'group_itmar_media_fixture','title'=>'Disposable gallery fixture','fields'=>[['key'=>'field_itmar_media_fixture','name'=>'gallery','label'=>'Gallery','type'=>'gallery','return_format'=>'array']],'location'=>[[['param'=>'post_type','operator'=>'==','value'=>'goods']]],'menu_order'=>-100]);
}
$controller=new ProductController();
// Register only mutation listeners, without scheduling catalog scans/backfills.
add_action('save_post',[$controller,'onSavePost'],20,2);
add_action('updated_post_meta',[$controller,'onPostMetaChanged'],20,4);
add_action('added_post_meta',[$controller,'onPostMetaChanged'],20,4);
$productId='90000000000000001';
$item=['action'=>'import_product','external_product_id'=>$productId,'payload'=>['shop_domain'=>'fixture.myshopify.com','product'=>['id'=>$productId,'title'=>'Disposable media sync fixture','status'=>'active','description_html'=>'<p>Imported body</p>','variants'=>[]]]];
try{
    $result=$controller->processQueueItem($item);$check('inbound import succeeds',$result===true);
    $posts=get_posts(['post_type'=>'goods','post_status'=>'draft','meta_key'=>'shopify_product_id','meta_value'=>$productId]);$postId=(int)($posts[0]->ID??0);
    $check('draft product created',$postId>0);
    $thumb=(int)get_post_thumbnail_id($postId);$gallery=ProductImages::gallery($postId);
    $check('first image is featured and remaining image is gallery',$thumb>0&&count($gallery)===1&&$gallery[0]!==$thumb);
    if(function_exists('get_field')){$acf=get_field('gallery',$postId);$check('ACF gallery reference and formatted image array work',get_post_meta($postId,'_gallery',true)!==''&&is_array($acf)&&($acf[0]['ID']??0)===$gallery[0]);}
    $check('image pagination is followed',$pages===2&&$downloads===2);
    $check('images have local media files',is_readable(get_attached_file($thumb))&&is_readable(get_attached_file($gallery[0])));
    $check('incoming description is not duplicated into an explicit excerpt',get_post_field('post_excerpt',$postId)===''&&get_post_field('post_content',$postId)==='<p>Imported body</p>');
    $result=$controller->processQueueItem($item);$check('repeat import reuses attachments',$result===true&&$downloads===2&&(int)get_post_thumbnail_id($postId)===$thumb&&ProductImages::gallery($postId)===$gallery);
    $fail=true;$version=2;$failed=false;try{$controller->processQueueItem($item);}catch(Throwable $e){$failed=true;}
    $check('second download failure preserves featured image and gallery',$failed&&(int)get_post_thumbnail_id($postId)===$thumb&&ProductImages::gallery($postId)===$gallery);
    $fail=false;$result=$controller->processQueueItem($item);$check('failed image import can retry successfully',$result===true&&(int)get_post_thumbnail_id($postId)!==$thumb&&count(ProductImages::gallery($postId))===1);
    if(function_exists('update_field'))update_field((string)get_post_meta($postId,'_gallery',true),[$thumb],$postId);else update_post_meta($postId,'gallery',[$thumb]);$calls=$pages;$controller->processQueueItem($item);
    $check('local gallery edits are not overwritten',ProductImages::gallery($postId)===[$thumb]&&$pages===$calls);
    global $wpdb;$queueTable=$wpdb->prefix.'itmar_commerce_queue';
    $check('inbound media does not enqueue outbound sync',(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$queueTable} WHERE post_id=%d AND direction='outbound'",$postId))===0);
    remove_action('save_post',[$controller,'onSavePost'],20);
    remove_action('updated_post_meta',[$controller,'onPostMetaChanged'],20);
    remove_action('added_post_meta',[$controller,'onPostMetaChanged'],20);
    wp_update_post(['ID'=>$postId,'post_status'=>'publish','post_excerpt'=>'Summary','post_content'=>'<!-- wp:paragraph --><p>Complete body</p><!-- /wp:paragraph -->']);
    $outbound=[];$result=$controller->syncProductFromPost($postId);
    $sent=$outbound[1][2]['product']['body_html']??'';
    $check('real WordPress excerpt and blocks produce combined Shopify HTML',$result===true&&str_contains($sent,'<p>Summary</p>')&&str_contains($sent,'>Complete body</p>')&&strpos($sent,'Summary')<strpos($sent,'Complete body')&&!str_contains($sent,'<!-- wp:'));
    $methods=array_column($outbound,0);
    $check('ACF and local media files send featured plus gallery before deletion',$methods===['GET','PUT','GET','POST','POST','DELETE']&&!empty($outbound[3][2]['image']['attachment'])&&!empty($outbound[4][2]['image']['attachment']));
    echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE)."\n";
}finally{
    if(!$postId){$posts=get_posts(['post_type'=>'goods','post_status'=>['draft','publish'],'meta_key'=>'shopify_product_id','meta_value'=>$productId]);$postId=(int)($posts[0]->ID??0);}
    if($postId){foreach(get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$postId,'numberposts'=>-1,'fields'=>'ids'])as$id)wp_delete_attachment($id,true);wp_delete_post($postId,true);}
}
