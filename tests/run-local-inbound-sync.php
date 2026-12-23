<?php
// Explicit local inbound synchronization. Never start the general queue runner.
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
use Itmar\ShopifyClassPackage\Support\{AdminAccessToken,ProductImages,ShopifyGraphQLClient};
$domain=(string)get_option('shopify_shop_domain');
if($domain!=='itmar-showroom-demo.myshopify.com'||get_option('itmar_product_post')!=='goods')throw new RuntimeException('Unexpected demo configuration');
AdminAccessToken::register();
$blocked=0;
add_filter('pre_http_request',static function($pre,$args,$url)use($domain,&$blocked){
    $host=wp_parse_url($url,PHP_URL_HOST);$method=$args['method']??'GET';$body=json_decode($args['body']??'{}',true);
    if($host===$domain&&$method==='POST'&&preg_match('/^query (LocalInboundCatalog|ImportProductImages)\b/',ltrim($body['query']??'')))return$pre;
    if($host===$domain&&$method==='POST'&&wp_parse_url($url,PHP_URL_PATH)==='/admin/oauth/access_token')return$pre;
    if($method==='GET'&&($host==='cdn.shopify.com'||str_ends_with((string)$host,'.shopifycdn.com')))return$pre;
    $blocked++;return new WP_Error('inbound_only','Only inbound demo catalog and image requests are allowed.');
},PHP_INT_MAX,3);
require_once WP_PLUGIN_DIR.'/secure-custom-fields/secure-custom-fields.php';acf()->init();
register_post_type('goods',['label'=>'商品','public'=>true,'show_in_rest'=>true,'supports'=>['title','editor','excerpt','thumbnail','custom-fields']]);
$state=static fn($id)=>['thumbnail'=>(int)get_post_thumbnail_id($id),'gallery'=>ProductImages::gallery($id)];
$before=[];foreach(get_posts(['post_type'=>'goods','post_status'=>['publish','draft','pending','private'],'numberposts'=>-1])as$p)$before[$p->ID]=$state($p->ID);
$dir=__DIR__.'/output';wp_mkdir_p($dir);$stamp=gmdate('Ymd-His');
file_put_contents($dir.'/inbound-images-'.$stamp.'-before.json',wp_json_encode($before,JSON_PRETTY_PRINT));
$controller=new ProductController();
add_action('save_post',[$controller,'onSavePost'],20,2);
add_action('added_post_meta',[$controller,'onPostMetaChanged'],20,4);
add_action('updated_post_meta',[$controller,'onPostMetaChanged'],20,4);
$client=new ShopifyGraphQLClient($domain,(string)get_option('shopify_admin_token'));
$normalize=new ReflectionMethod(ProductController::class,'normalizeShopifyProduct');
$query= <<<'GQL'
query LocalInboundCatalog($first: Int!, $after: String) {
  shop { currencyCode }
  products(first: $first, after: $after, sortKey: ID) {
    pageInfo { hasNextPage endCursor }
    nodes { id legacyResourceId title handle descriptionHtml status vendor productType tags createdAt updatedAt
      featuredMedia { ... on MediaImage { image { url altText } } }
      variants(first: 10) { nodes { id legacyResourceId title sku price compareAtPrice inventoryQuantity } }
    }
  }
}
GQL;
$after=null;$rows=[];$errors=[];$started=gmdate('c');
do{
    $data=$client->request($query,['first'=>50,'after'=>$after]);$connection=$data['products']??null;
    if(!is_array($connection))throw new RuntimeException('Invalid catalog response');
    foreach($connection['nodes']as$remote){
        $product=$normalize->invoke($controller,$remote,$data['shop']['currencyCode']);
        try{
            $result=$controller->processQueueItem(['action'=>'import_product','external_product_id'=>$product['id'],'payload'=>['shop_domain'=>$domain,'scan_started_at'=>$started,'product'=>$product]]);
            if(is_wp_error($result))throw new RuntimeException($result->get_error_message());
            $posts=get_posts(['post_type'=>'goods','post_status'=>['publish','draft','pending','private'],'numberposts'=>1,'meta_key'=>'shopify_product_id','meta_value'=>$product['id']]);
            if(!$posts)throw new RuntimeException('Imported post not found');
            $id=$posts[0]->ID;$images=$state($id);$files=array_filter(array_merge([$images['thumbnail']],$images['gallery']));
            foreach($files as$file)if(!is_readable((string)get_attached_file($file)))throw new RuntimeException('Local media file is missing');
            $acf=get_field('gallery',$id);
            if($images['gallery']&&(!is_array($acf)||count($acf)!==count($images['gallery'])))throw new RuntimeException('ACF gallery does not match');
            $row=['post_id'=>$id,'title'=>$posts[0]->post_title,'before'=>$before[$id]??['thumbnail'=>0,'gallery'=>[]],'after'=>$images,'local_files_readable'=>true,'manual_images_preserved'=>!ProductImages::canImport($id)];
            $rows[]=$row;echo wp_json_encode(['post_id'=>$id,'title'=>$row['title'],'featured'=>$images['thumbnail']?1:0,'gallery'=>count($images['gallery'])],JSON_UNESCAPED_UNICODE)."\n";
        }catch(Throwable $e){$errors[]=['title'=>$remote['title'],'error'=>$e->getMessage()];echo "Product import failed; details retained in local report.\n";}
    }
    $next=$connection['pageInfo']['endCursor']??null;
    if(!empty($connection['pageInfo']['hasNextPage'])&&(!$next||$next===$after))throw new RuntimeException('Invalid pagination');
    $after=$next;
}while(!empty($connection['pageInfo']['hasNextPage']));
global $wpdb;$ids=array_column($rows,'post_id');$outbound=0;
if($ids){$table=$wpdb->prefix.'itmar_commerce_queue';$outbound=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE direction='outbound' AND created_at >= '".esc_sql(gmdate('Y-m-d H:i:s',strtotime($started)))."' AND post_id IN (".implode(',',array_map('intval',$ids)).")");}
$report=['store'=>'ITMAR Showroom Demo','started'=>$started,'completed'=>gmdate('c'),'products'=>$rows,'errors'=>$errors,'blocked_http_requests'=>$blocked,'new_outbound_jobs'=>$outbound];
file_put_contents($dir.'/inbound-images-'.$stamp.'-result.json',wp_json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
echo wp_json_encode(['synced'=>count($rows),'errors'=>count($errors),'featured_posts'=>count(array_filter($rows,static fn($r)=>$r['after']['thumbnail']>0)),'gallery_posts'=>count(array_filter($rows,static fn($r)=>count($r['after']['gallery'])>0)),'gallery_images'=>array_sum(array_map(static fn($r)=>count($r['after']['gallery']),$rows)),'new_outbound_jobs'=>$outbound,'blocked_http_requests'=>$blocked])."\n";
if($errors||$outbound||$blocked)throw new RuntimeException('See the local inbound verification report');
