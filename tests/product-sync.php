<?php
// Execute the real controller against an in-memory WordPress/Shopify boundary.
// No WordPress boot, database, credentials, or network access.
namespace Itmar\ShopifyClassPackage\Support {
    class ShopifyApi { public static function adminUrl($domain,$path){return 'https://'.$domain.'/admin/api/fixture/'.$path;} }
}
namespace Itmar\ShopifyClassPackage\Infrastructure\Queue {
    class CommerceQueue {
        public array $items=[]; public array $cancelled=[];
        public static function instance(){return $GLOBALS['queue'];}
        public function beginRun(string $direction): string {return 'fixture-run';}
        public function endRun(string $direction): void {}
        public function enqueue($item){if($GLOBALS['queue_failure']??false)return new \WP_Error('fixture_queue','Queue unavailable');$this->items[$item['dedupe_key']]=$item;return count($this->items);}
        public function cancelForPost($id,$provider){$this->cancelled[]=$id;}
    }
}
namespace Itmar\ShopifyClassPackage\Interface\Rest {
    abstract class BaseController {
        protected function gql(string $query,array $variables=[]):array {
            $GLOBALS['gql_calls'][]=[$query,$variables];
            if(str_contains($query,'publications('))return ['publications'=>['nodes'=>[['id'=>'gid://shopify/Publication/12','name'=>'Online Store']]]];
            if($GLOBALS['publish_failure']&&str_contains($query,'publishablePublish'))throw new \RuntimeException('Temporary publication failure');
            return [];
        }
    }
}
namespace {
    define('ABSPATH',__DIR__);define('MINUTE_IN_SECONDS',60);
    class WP_Post {public string $post_type='goods';}
    class WP_Error {
        public function __construct(public string $code='',public string $message='',public array $data=[]){}
        public function get_error_message(){return $this->message;}
        public function get_error_data(){return $this->data;}
    }
    function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
    function get_posts($args){return array_slice($GLOBALS['bulk_ids']??[],(int)($args['offset']??0),(int)($args['numberposts']??200));}
    function current_user_can($cap,...$args){return $GLOBALS['can_edit']??true;}
    function get_post_type($id){return $GLOBALS['post_type'];}
    function get_post_status($id){return $GLOBALS['post_status'];}
    function get_post($id){return new WP_Post();}
    function get_post_field($key,$id){return match($key){'post_excerpt'=>$GLOBALS['excerpt']??'Updated description','post_content'=>$GLOBALS['content']??'',default=>'2026-12-10 00:00:00'};}
    function wpautop($value){return trim($value)===''?'':'<p>'.trim($value).'</p>';}
    function has_blocks($value){return str_contains($value,'<!-- wp:');}
    function do_blocks($value){return preg_replace('/<!--.*?-->/s','',$value);}
    function wp_kses_post($value){return preg_replace('#<script.*?</script>#s','',$value);}
    function get_field($key,$id,$format=true){return $GLOBALS['gallery']??[];}
    function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][$key]??'';}
    function update_post_meta($id,$key,$v){$GLOBALS['meta'][$key]=$v;return true;}
    function delete_post_meta($id,$key){unset($GLOBALS['meta'][$key]);return true;}
    function get_the_title($id){return 'Updated product';}
    function get_the_excerpt($id){return 'Updated description';}
    function get_post_thumbnail_id($id){return $GLOBALS['thumbnail'];}
    function get_attached_file($id){return __FILE__;}
    function current_time($type,$gmt=false){return '2026-12-10 00:00:00';}
    function apply_filters($name,$v,...$args){return $v;}
    function sanitize_key($v){return strtolower($v);}
    function wp_strip_all_tags($v){return strip_tags($v);}
    function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
    function absint($v){return abs((int)$v);}
    function is_wp_error($v){return $v instanceof WP_Error;}
    function wp_remote_retrieve_response_code($r){return $r['code'];}
    function wp_remote_retrieve_body($r){return json_encode($r['body']);}
    function wp_remote_request($url,$args){
        $path=parse_url($url,PHP_URL_PATH);$method=$args['method']??'GET';$body=json_decode($args['body']??'{}',true);
        $GLOBALS['http_calls'][]=[$method,$path,$body];
        if(($GLOBALS['upload_failure']??false)&&$method==='POST'&&str_ends_with($path,'/images.json'))return ['code'=>500,'body'=>['errors'=>'Fixture upload failed']];
        if($GLOBALS['http_failure'])return ['code'=>$GLOBALS['http_failure'],'body'=>['errors'=>'Fixture denied']];
        if(str_ends_with($path,'/products.json')&&$method==='POST'){$p=$body['product'];$v=$p['variants'][0];$GLOBALS['remote']=array_replace($GLOBALS['remote'],$p);$GLOBALS['remote']['variants']=[array_replace(['id'=>'800','price'=>'0','compare_at_price'=>null,'inventory_quantity'=>0],$v)];return ['code'=>201,'body'=>['product'=>$GLOBALS['remote']]];}
        if(preg_match('#/products/900.json$#',$path)){if($method==='PUT')$GLOBALS['remote']=array_replace($GLOBALS['remote'],$body['product']);return ['code'=>200,'body'=>['product'=>$GLOBALS['remote']]];}
        if(str_ends_with($path,'/variants/800.json'))return ['code'=>200,'body'=>['variant'=>['inventory_item_id'=>'700']]];
        if(str_ends_with($path,'/locations.json'))return ['code'=>200,'body'=>['locations'=>[['id'=>'600']]]];
        if(str_ends_with($path,'/inventory_levels/set.json'))return ['code'=>200,'body'=>['inventory_level'=>[]]];
        if(str_ends_with($path,'/images.json'))return ['code'=>200,'body'=>$method==='GET'?['images'=>[['id'=>'500']]]:['image'=>['id'=>'501']]];
        if(str_ends_with($path,'/images/500.json')&&$method==='DELETE')return ['code'=>200,'body'=>[]];
        throw new \RuntimeException('Unexpected HTTP fixture: '.$method.' '.$path);
    }
    require __DIR__.'/../shopify-class-package/src/Infrastructure/Queue/PermanentQueueException.php';
    require __DIR__.'/../shopify-class-package/src/Interface/Rest/ProductController.php';
    require __DIR__.'/../shopify-class-package/src/Support/ProductCreationOrder.php';
    require __DIR__.'/../shopify-class-package/src/Support/ProductImages.php';
    require __DIR__.'/../shopify-class-package/src/Support/ProductImageFields.php';
    use Itmar\ShopifyClassPackage\Interface\Rest\ProductController;
    use Itmar\ShopifyClassPackage\Infrastructure\Queue\CommerceQueue;
    use Itmar\ShopifyClassPackage\Infrastructure\Queue\PermanentQueueException;
    function fixture(bool $linked=true):ProductController {
        unset($GLOBALS['excerpt'],$GLOBALS['content'],$GLOBALS['gallery']);
        $GLOBALS['can_edit']=true;$GLOBALS['queue_failure']=false;
        $GLOBALS['options']=['itmar_product_post'=>'goods','shopify_shop_domain'=>'demo.myshopify.com','shopify_admin_token'=>'fixture','shopify_channel_name'=>'Online Store'];
        $GLOBALS['meta']=$linked?['shopify_product_id'=>'900','shopify_variant_id'=>'800','_itmar_shopify_shop_domain'=>'demo.myshopify.com']:[];
        $GLOBALS['post_type']='goods';$GLOBALS['post_status']='publish';$GLOBALS['thumbnail']=0;$GLOBALS['http_calls']=[];$GLOBALS['gql_calls']=[];$GLOBALS['queue']=new CommerceQueue();$GLOBALS['publish_failure']=false;$GLOBALS['http_failure']=0;$GLOBALS['upload_failure']=false;
        $GLOBALS['remote']=['id'=>'900','title'=>'Old title','body_html'=>'Old description','status'=>'draft','variants'=>[['id'=>'800','price'=>'29.99','compare_at_price'=>'35.00','inventory_quantity'=>7]]];
        return new ProductController();
    }
    function expect($v,$message){if(!$v)throw new \RuntimeException($message.' '.($GLOBALS['meta']['itmar_shopify_sync_error']??''));}
    $passed=0;function check($name,$fn){global $passed;$fn();$passed++;echo "PASS: $name\n";}
    function item($action='update_product'){return ['action'=>$action,'post_id'=>1,'external_product_id'=>$action==='update_product'?'900':'','payload'=>['shop_domain'=>'demo.myshopify.com'],'attempts'=>1];}
    check('linked saves enqueue an outbound update and continuous saves coalesce',function(){$c=fixture();$c->onSavePost(1,new WP_Post());$c->onSavePost(1,new WP_Post());$items=CommerceQueue::instance()->items;expect(count($items)===1,'Duplicate queue entries');$i=array_values($items)[0];expect($i['action']==='update_product'&&$i['direction']==='outbound'&&$i['payload']['shop_domain']==='demo.myshopify.com','Wrong job');});
    check('new published posts enqueue creation',function(){$c=fixture(false);$c->onSavePost(1,new WP_Post());expect(array_values(CommerceQueue::instance()->items)[0]['action']==='create_product','Creation missing');});
    check('draft saves cancel outbound work',function(){$c=fixture();$GLOBALS['post_status']='draft';$c->onSavePost(1,new WP_Post());expect(CommerceQueue::instance()->items===[]&&CommerceQueue::instance()->cancelled===[1],'Draft was queued');});
    check('internal cache writes do not send an update',function(){$c=fixture();$c->onPostMetaChanged(1,1,'_itmar_shopify_cache_currency_code','USD');expect(CommerceQueue::instance()->items===[],'Inbound loop');});
    check('updates write title and description without variants, inventory, status or publication changes',function(){$c=fixture();$GLOBALS['meta']+=['prices_sales_price'=>'0','quantity'=>'0'];expect($c->processQueueItem(item())===true,'Update failed');$calls=$GLOBALS['http_calls'];expect(count($calls)===1&&$calls[0][0]==='PUT','Unexpected side effects');expect($calls[0][2]['product']===['title'=>'Updated product','body_html'=>'<p>Updated description</p>','id'=>'900'],'Wrong product payload');expect($GLOBALS['remote']['status']==='draft'&&$GLOBALS['remote']['variants'][0]['price']==='29.99'&&$GLOBALS['gql_calls']===[],'Commerce state overwritten');});
    check('foreign-store jobs and direct updates make no HTTP requests',function(){$c=fixture();$i=item();$i['payload']['shop_domain']='old.myshopify.com';try{$c->processQueueItem($i);throw new \RuntimeException('Not rejected');}catch(PermanentQueueException $e){}$GLOBALS['meta']['_itmar_shopify_shop_domain']='old.myshopify.com';$r=$c->syncProductFromPost(1);expect($r instanceof WP_Error&&!$r->data['retryable']&&$GLOBALS['http_calls']===[],'Foreign store updated');});
    check('changed product links cannot become creation or overwrite another product',function(){$c=fixture();$GLOBALS['meta']['shopify_product_id']='901';try{$c->processQueueItem(item());throw new \RuntimeException('Not rejected');}catch(PermanentQueueException $e){}expect($GLOBALS['http_calls']===[],'Changed link updated');});
    check('posts unpublished after queueing do not send requests',function(){$c=fixture();$GLOBALS['post_status']='draft';expect($c->processQueueItem(item())===true&&$GLOBALS['http_calls']===[],'Unpublished product sent');});
    check('creation without a price remains draft and saves both IDs and store',function(){$c=fixture(false);expect($c->processQueueItem(item('create_product'))===true,'Creation failed');expect($GLOBALS['http_calls'][0][0]==='POST'&&$GLOBALS['remote']['status']==='draft','Not created as draft');expect($GLOBALS['meta']['shopify_product_id']==='900'&&$GLOBALS['meta']['shopify_variant_id']==='800'&&$GLOBALS['meta']['_itmar_shopify_shop_domain']==='demo.myshopify.com','Missing link');expect($GLOBALS['gql_calls']===[],'Unpriced product published');});
    check('initial price and inventory are sent only at creation',function(){$c=fixture(false);$GLOBALS['meta']=['prices_sales_price'=>'20','prices_list_price'=>'25','quantity'=>'3'];expect($c->processQueueItem(item('create_product'))===true,'Priced creation failed');$calls=$GLOBALS['http_calls'];expect($calls[0][2]['product']['variants'][0]['price']==='20','Initial price missing');expect(count(array_filter($calls,fn($x)=>str_ends_with($x[1],'/inventory_levels/set.json')&&$x[2]['available']===3))===1,'Initial stock missing');$pub=array_filter($GLOBALS['gql_calls'],fn($x)=>str_contains($x[0],'publishablePublish'));expect(array_values($pub)[0][1]['pub']==='gid://shopify/Publication/12','Wrong publication ID');});
    check('post-create retry reuses ID and completes initial publication/inventory',function(){$c=fixture(false);$GLOBALS['meta']=['prices_sales_price'=>'20','quantity'=>'3'];$GLOBALS['publish_failure']=true;expect($c->processQueueItem(item('create_product')) instanceof WP_Error,'Failure not recorded');expect($GLOBALS['meta']['shopify_product_id']==='900','Created ID lost');$GLOBALS['publish_failure']=false;expect($c->processQueueItem(item('create_product'))===true,'Retry failed');expect(count(array_filter($GLOBALS['http_calls'],fn($x)=>str_ends_with($x[1],'/products.json')&&$x[0]==='POST'))===1,'Duplicate product created');expect(count(array_filter($GLOBALS['http_calls'],fn($x)=>str_ends_with($x[1],'/inventory_levels/set.json')))===1,'Inventory not resumed');});
    check('a provided WordPress image replaces remote images after upload',function(){$c=fixture();$GLOBALS['thumbnail']=2;expect($c->processQueueItem(item())===true,'Image sync failed');$methods=array_map(fn($x)=>$x[0],array_slice($GLOBALS['http_calls'],1));expect($methods===['GET','POST','DELETE'],'Unsafe image order');});
    check('HTTP 403 is a visible non-retryable failure',function(){$c=fixture();$GLOBALS['http_failure']=403;$r=$c->processQueueItem(item());expect($r instanceof WP_Error&&!$r->data['retryable']&&$GLOBALS['meta']['itmar_shopify_sync_status']==='error','Permission failure not surfaced');});
    check('missing product links never recreate a queued update',function(){$c=fixture();unset($GLOBALS['meta']['shopify_product_id']);try{$c->processQueueItem(item());throw new \RuntimeException('Not rejected');}catch(PermanentQueueException $e){}expect($GLOBALS['http_calls']===[],'Unexpected creation');});
    check('a failed image upload retains the remote images',function(){$c=fixture();$GLOBALS['thumbnail']=2;$GLOBALS['upload_failure']=true;$r=$c->processQueueItem(item());expect($r instanceof WP_Error&&$r->data['retryable'],'Upload failure missing');expect(count(array_filter($GLOBALS['http_calls'],fn($x)=>$x[0]==='DELETE'))===0,'Old images deleted');});
    check('a missing Shopify product fails without recreation',function(){$c=fixture();$GLOBALS['http_failure']=404;$r=$c->processQueueItem(item());expect($r instanceof WP_Error&&!$r->data['retryable'],'Missing product retried');expect(count($GLOBALS['http_calls'])===1&&$GLOBALS['http_calls'][0][0]==='PUT','Missing product recreated');});
    check('explicit excerpt and full body are combined in order',function(){$c=fixture();$GLOBALS['excerpt']='Summary';$GLOBALS['content']='Full description';expect($c->processQueueItem(item())===true,'Description sync failed');expect($GLOBALS['http_calls'][0][2]['product']['body_html']==="<p>Summary</p>\n\n<p>Full description</p>",'Body or excerpt missing');});
    check('empty excerpt does not duplicate generated text and blocks render as HTML',function(){$c=fixture();$GLOBALS['excerpt']='';$GLOBALS['content']='<!-- wp:paragraph --><p>Full body</p><!-- /wp:paragraph -->';expect($c->processQueueItem(item())===true,'Block sync failed');expect($GLOBALS['http_calls'][0][2]['product']['body_html']==='<p>Full body</p>','Auto excerpt duplicated or block markers leaked');});
    check('featured and gallery images accept IDs and ACF arrays without duplicates',function(){$c=fixture();$GLOBALS['thumbnail']=2;$GLOBALS['gallery']=[2,['ID'=>3],['id'=>4],3];expect($c->processQueueItem(item())===true,'Gallery sync failed');$methods=array_map(fn($x)=>$x[0],array_slice($GLOBALS['http_calls'],1));expect($methods===['GET','POST','POST','POST','DELETE'],'Gallery omitted or old images deleted before all uploads');});
    check('gallery-only images are sent without a featured image',function(){$c=fixture();$GLOBALS['gallery']=[3,4];expect($c->processQueueItem(item())===true,'Gallery-only sync failed');expect(count(array_filter($GLOBALS['http_calls'],fn($x)=>$x[0]==='POST'&&str_ends_with($x[1],'/images.json')))===2,'Gallery-only images missing');});
    check('manual upload uses the existing outbound queue, delay and deduplication',function(){$c=fixture();expect(is_int($c->enqueueProductUpload(1)),'Manual enqueue failed');$c->enqueueProductUpload(1);$items=CommerceQueue::instance()->items;$row=array_values($items)[0];expect(count($items)===1&&$row['action']==='update_product'&&$row['direction']==='outbound'&&$row['delay']===60&&$GLOBALS['http_calls']===[],'Wrong direction, delay or immediate transmission');});
    check('manual upload of an unlinked product queues creation',function(){$c=fixture(false);$c->enqueueProductUpload(1);expect(array_values(CommerceQueue::instance()->items)[0]['action']==='create_product','Manual creation missing');});
    check('manual upload rejects unpublished products and other post types',function(){$c=fixture();$GLOBALS['post_status']='draft';expect($c->enqueueProductUpload(1) instanceof WP_Error,'Draft accepted');$GLOBALS['post_status']='publish';$GLOBALS['post_type']='page';expect($c->enqueueProductUpload(1) instanceof WP_Error&&CommerceQueue::instance()->items===[],'Wrong type accepted');});
    check('manual upload rejects foreign stores and unauthorized editors',function(){$c=fixture();$GLOBALS['meta']['_itmar_shopify_shop_domain']='other.myshopify.com';expect($c->enqueueProductUpload(1) instanceof WP_Error,'Foreign store accepted');$GLOBALS['can_edit']=false;expect($c->enqueueProductUpload(1) instanceof WP_Error&&CommerceQueue::instance()->items===[],'Unauthorized queue');});
    check('manual upload propagates queue storage failures',function(){$c=fixture();$GLOBALS['queue_failure']=true;expect($c->enqueueProductUpload(1) instanceof WP_Error&&$GLOBALS['meta']['itmar_shopify_sync_status']==='error','Queue failure hidden');});
    check('bulk queue includes every page of published posts',function(){$c=fixture();$GLOBALS['bulk_ids']=range(1,405);$summary=$c->enqueueAllProductUploads();expect($summary['queued']===405&&$summary['skipped']===0&&count(CommerceQueue::instance()->items)===405,'Bulk pagination skipped posts');unset($GLOBALS['bulk_ids']);});
    echo "PASS: $passed outbound product synchronization scenarios; no network calls\n";
}
