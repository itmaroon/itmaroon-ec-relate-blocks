<?php
namespace Itmar\ShopifyClassPackage\Infrastructure\Demo;

use Itmar\ShowroomKit\{Assets, Content, Remap, Exporter, Package, Support};
if (!defined('ABSPATH')) exit;

/** EC-specific catalog, account screens and isolated preview seed data. */
final class PlaygroundCommerce {
    public static function snapshot(): array {
        $type=(string)get_option('itmar_product_post','goods');$products=[];
        $posts=array_values(array_filter(get_posts(['post_type'=>$type,'post_status'=>['publish','draft'],'numberposts'=>-1,'orderby'=>'ID','order'=>'ASC']),static fn($p)=>get_post_meta($p->ID,'_itmar_shopify_remote_state',true)==='active'));
        \Itmar\ShopifyClassPackage\Support\ProductCreationOrder::hydrate_missing($posts);
        $categories=self::product_categories($posts);
        $controller=new \Itmar\ShopifyClassPackage\Interface\Rest\ProductController();
        foreach($posts as $p){
            $images=array_values(array_unique(array_column($controller->fetchProductImages((string)get_post_meta($p->ID,'shopify_product_id',true)),'url')));
            $products[]=['title'=>sanitize_text_field((string)get_post_meta($p->ID,'_itmar_shopify_cache_title',true)),'description'=>wp_strip_all_tags((string)get_post_meta($p->ID,'_itmar_shopify_cache_description',true)),'price'=>(string)get_post_meta($p->ID,'_itmar_shopify_cache_price',true),'regular'=>(string)get_post_meta($p->ID,'_itmar_shopify_cache_compare_at_price',true),'stock'=>(int)get_post_meta($p->ID,'_itmar_shopify_cache_inventory_quantity',true),'currency'=>(string)get_post_meta($p->ID,'_itmar_shopify_cache_currency_code',true),'images'=>$images,'tags'=>array_values(array_filter((array)get_post_meta($p->ID,'_itmar_shopify_cache_tags',true),'is_string')),'createdAt'=>(string)get_post_meta($p->ID,\Itmar\ShopifyClassPackage\Support\ProductCreationOrder::META,true),'_source_id'=>(string)get_post_meta($p->ID,'shopify_product_id',true)];
        }
        usort($products,static fn($a,$b)=>strcmp($b['createdAt'],$a['createdAt']) ?: (strlen($b['_source_id'])<=>strlen($a['_source_id'])) ?: strcmp($b['_source_id'],$a['_source_id']));
        $bySource=[];foreach($posts as$p)$bySource[(string)get_post_meta($p->ID,'shopify_product_id',true)]=$categories[$p->ID]??null;
        foreach($products as&$product)$product['category']=$bySource[$product['_source_id']]??null;unset($product);
        $products=array_slice($products,0,100);foreach($products as&$product)unset($product['_source_id']);unset($product);
        if(!$products)Support::fail('同期済みの公開商品がありません。');return ['version'=>3,'products'=>$products];
    }
    /** Read category membership; keep Shopify identifiers only in memory. */
    private static function product_categories(array $posts): array {
        if(!$posts)return [];
        $labels=(new \Itmar\ShopifyClassPackage\Interface\Rest\ProductController())->getUsedProductCategories();
        if(!is_array($labels))Support::fail('Shopifyの商品カテゴリを取得できません。');
        $labels=array_column($labels,'fullName','id');
        $domain=\Itmar\ShopifyClassPackage\Support\ShopifyApi::normalizeShopDomain((string)get_option('shopify_shop_domain'));
        $client=new \Itmar\ShopifyClassPackage\Support\ShopifyGraphQLClient($domain,(string)get_option('shopify_admin_token'));
        $pending=[];foreach($posts as$p){
            $id=(string)get_post_meta($p->ID,'shopify_product_id',true);
            $linked=\Itmar\ShopifyClassPackage\Support\ShopifyApi::normalizeShopDomain((string)get_post_meta($p->ID,'_itmar_shopify_shop_domain',true));
            if(!preg_match('/^\d+$/D',$id)||$linked!==$domain)Support::fail('商品のShopify接続を確認してください。');
            $pending['gid://shopify/Product/'.$id]=$p->ID;
        }
        $result=[];
        foreach(array_chunk(array_keys($pending),100)as$ids){
            $data=$client->request('query DemoProductCategories($ids: [ID!]!) { nodes(ids: $ids) { ... on Product { id category { id fullName } } } }',['ids'=>$ids]);
            foreach($data['nodes']??[]as$node){
                if(!is_array($node)||!isset($pending[$node['id']??'']))continue;
                $cat=$node['category']??null;
                $result[$pending[$node['id']]]=empty($cat['id'])?null:['id'=>'demo-category-'.substr(hash('sha256',$cat['id']),0,16),'fullName'=>(string)($labels[$cat['id']]??$cat['fullName'])];
            }
        }
        if(count($result)!==count($pending))Support::fail('商品のカテゴリ所属を取得できません。');
        return$result;
    }
    public static function guard(): string {return <<<'PHP'
<?php
define('ITMAR_EC_DEMO_MODE',true);
add_filter('pre_http_request',static fn()=>new WP_Error('itmar_demo_offline','体験環境から外部へ通信できません。'),PHP_INT_MAX);
add_filter('pre_wp_mail',static fn()=>true,PHP_INT_MAX);
add_action('send_headers',static function(){header("Content-Security-Policy: default-src 'self' data: blob:; script-src 'self' 'unsafe-inline' 'unsafe-eval' blob:; style-src 'self' 'unsafe-inline'; connect-src 'self'; img-src 'self' data: blob:; font-src 'self' data:; form-action 'self'");});
foreach(['shopify_admin_token','shopify_storefront_token','itmar_shopify_client_id','itmar_shopify_client_secret'] as $key)add_filter('pre_option_'.$key,static fn()=> '');
PHP;
    }
    /** Auxiliary account works stay in the boot Bundle, outside the downloaded product work. */
    public static function account_works(string $license, ?array $sources = null): array {
        $sources ??= get_option('itmar_ec_development_source',[])['accountSources'] ?? [];
        $resolved = self::account_sources($sources);
        $result=[];
        $map=[];
        foreach($resolved as $kind=>$source){
            $to=$kind==='login'?'ec-demo-account':'ec-demo-register';
            foreach($source['paths'] as $path){
                if($path==='')continue;
                $map[home_url('/'.$path.'/')]=home_url('/'.$to.'/');
                $map[$path]=$to;
            }
        }
        // Compatibility for links in previously authored forms; these are not source selectors.
        foreach(['custom-login-page-for-shopify'=>'ec-demo-account','custom-login-page'=>'ec-demo-account','via-shopify'=>'ec-demo-register','e-commerce-site-block-test-page'=>'']as$from=>$to){
            $map[home_url('/'.$from.'/')]=home_url($to===''?'/':'/'.$to.'/');
            $map[$from]=$to;
        }
        try { foreach($resolved as $kind=>$source){
            $raw=$source['content'];
            $content=self::account_content($raw,$kind);
            $content=Remap::content($content,$map,[]);
            $file=Exporter::create($content,$kind==='login'?'体験用ログイン':'体験用会員登録',$license);
            $result[$kind]=$file;
        }} catch(\Throwable $error){foreach($result as $file)unlink($file);throw $error;}
        return$result;
    }

    /** Resolve and validate the administrator's explicit choices before any bundle is built. */
    public static function account_sources(array $sources): array {
        $result=[];
        foreach(['login'=>'ログイン用','register'=>'会員登録用']as$kind=>$label){
            $value=$sources[$kind]??'';
            if(!is_string($value)||$value==='')Support::fail($label.'のテンプレートを選択してください。');
            [$type,$id]=array_pad(explode('|',$value,2),2,'');
            $paths=[];
            if($type==='wp_template'){
                [$raw]=Content::source($type,$id);
                $template=get_block_template($id);
                $slug=$template->slug;
            }elseif($type==='wp_template_post'&&ctype_digit($id)){
                $post=get_post((int)$id);
                if(!$post||$post->post_type!=='wp_template'||!in_array($post->post_status,['publish','draft'],true)||!current_user_can('edit_post',$post->ID))Support::fail($label.'のテンプレートが見つからないか、編集権限がありません。');
                $raw=$post->post_content;$slug=$post->post_name;
            }else Support::fail($label.'のテンプレート指定が正しくありません。');
            self::account_content($raw,$kind);
            if(str_starts_with($slug,'page-'))$paths[]=substr($slug,5);
            foreach(get_posts(['post_type'=>'page','post_status'=>'publish','numberposts'=>200,'meta_key'=>'_wp_page_template','meta_value'=>$slug])as$page){
                $url=get_permalink($page);$home=trailingslashit(home_url('/'));
                if(is_string($url)&&str_starts_with($url,$home))$paths[]=trim(substr($url,strlen($home)),'/');
            }
            $result[$kind]=['content'=>$raw,'paths'=>array_unique($paths)];
        }
        return $result;
    }

    /** Offer only templates containing exactly one form of the matching kind. */
    public static function account_templates(): array {
        $choices=['login'=>[],'register'=>[]];$seen=[];
        $add=static function($value,$label,$raw)use(&$choices){
            foreach(['login','register']as$kind){try{self::account_content($raw,$kind);$choices[$kind][$value]=$label;}catch(\Throwable $error){}}
        };
        foreach(get_block_templates([],'wp_template')as$template){
            if(!empty($template->wp_id))$seen[(int)$template->wp_id]=true;
            $add('wp_template|'.$template->id,$template->title.' ('.$template->slug.')',Content::raw_template($template));
        }
        foreach(get_posts(['post_type'=>'wp_template','post_status'=>['publish','draft'],'numberposts'=>-1])as$post){
            if(!isset($seen[$post->ID])&&current_user_can('edit_post',$post->ID))$add('wp_template_post|'.$post->ID,$post->post_title.' (#'.$post->ID.')',$post->post_content);
        }
        return $choices;
    }

    /** Keep the functional account block, without the source site's header or backdrop. */
    public static function account_content(string $raw,string $kind): string {
        $target=match($kind){'login'=>'itmar/coustom-login','register'=>'itmar/member-register',default=>Support::fail('会員画面の種類が正しくありません。')};
        $forms=[];
        $walk=function($blocks)use(&$walk,&$forms,$target){foreach($blocks as$block){
            if($block['blockName']===$target){$forms[]=serialize_block($block);continue;}
            $walk($block['innerBlocks']);
        }};
        $walk(parse_blocks(Content::expand($raw)));
        if(count($forms)!==1)Support::fail('会員画面のログイン・登録ブロックを一つにしてください。');
        $title=$kind==='login'?'ログイン（体験用）':'会員登録（体験用）';
        return '<!-- wp:group {"style":{"spacing":{"padding":{"top":"24px","right":"24px","bottom":"24px","left":"24px"}}},"layout":{"type":"constrained","contentSize":"840px"}} -->'
            .'<div class="wp-block-group" style="padding-top:24px;padding-right:24px;padding-bottom:24px;padding-left:24px">'
            .'<!-- wp:heading --><h2 class="wp-block-heading">'.$title.'</h2><!-- /wp:heading -->'
            .$forms[0].'</div><!-- /wp:group -->';
    }

    public static function seed_accounts(): void {
        if(!defined('ITMAR_EC_DEMO_MODE')||!ITMAR_EC_DEMO_MODE)Support::fail('体験環境専用の処理です。');
        foreach(['login'=>'ec-demo-account','register'=>'ec-demo-register']as$kind=>$slug){
            $file='/tmp/itmar-ec-'.$kind.'.work.zip';if(!is_file($file))continue;
            $pattern=Package::install($file,[],true);$content=get_post_field('post_content',$pattern);
            $existing=get_page_by_path($slug);
            $id=wp_insert_post(wp_slash(['ID'=>$existing?(int)$existing->ID:0,'post_type'=>'page','post_status'=>'publish','post_title'=>$kind==='login'?'ログイン（体験用）':'会員登録（体験用）','post_name'=>$slug,'post_content'=>$content]),true);
            if(is_wp_error($id))Support::fail('体験用会員画面を作成できません。');
            update_option($kind==='login'?'itmar_ec_demo_account_page':'itmar_ec_demo_register_page',$id);
            unlink($file);
        }
    }
    public static function bundle_snapshot(array &$files,array &$steps): void {
        $snapshot=self::snapshot();
        foreach($snapshot['products'] as &$p){$images=[];foreach($p['images'] as $url){$host=strtolower((string)wp_parse_url($url,PHP_URL_HOST));if($host!=='cdn.shopify.com'&&!str_ends_with($host,'.shopifycdn.com'))Support::fail('許可していない商品画像の配信元です。');$options=['timeout'=>30,'limit_response_size'=>8*MB_IN_BYTES];$ca=WP_CONTENT_DIR.'/uploads/certs/itmar-relay-ca.pem';if(wp_get_environment_type()==='local'&&is_readable($ca))$options['sslcertificates']=$ca;$r=wp_safe_remote_get($url,$options);if(is_wp_error($r)||wp_remote_retrieve_response_code($r)!==200)Support::fail('体験用の商品画像を取得できません。');$bytes=wp_remote_retrieve_body($r);$tmp=Support::temp();file_put_contents($tmp,$bytes);$mime=wp_get_image_mime($tmp);unlink($tmp);$ext=array_search($mime,Assets::MIMES,true);if(!$ext)Support::fail('商品画像の形式が正しくありません。');$name='isk-ec-'.substr(hash('sha256',$bytes),0,24).'.'.$ext;$files['content/ec-media/'.$name]=$bytes;$images[]=$name;}$p['images']=$images;}unset($p);
        foreach($files as $name=>$bytes)if(str_starts_with($name,'content/ec-media/'))$steps[]=['step'=>'writeFile','path'=>'/tmp/'.basename($name),'data'=>['resource'=>'bundled','path'=>$name]];
        $files['content/ec-products.json']=Support::json($snapshot);$steps[]=['step'=>'writeFile','path'=>'/tmp/itmar-ec-products.json','data'=>['resource'=>'bundled','path'=>'content/ec-products.json']];
    }
    public static function seed(array $snapshot): void {
        if(!defined('ITMAR_EC_DEMO_MODE')||ITMAR_EC_DEMO_MODE!==true)Support::fail('EC体験モードの外ではデータを投入できません。');
        register_post_type('isk_product',['label'=>'商品（体験用）','public'=>true,'show_in_rest'=>true,'supports'=>['title','editor','excerpt','thumbnail','custom-fields']]);
        update_option('itmar_product_post','isk_product');update_option('itmar_ec_demo_instance',wp_generate_uuid4(),false);
        foreach($snapshot['products'] as $p){
            $post=['post_type'=>'isk_product','post_status'=>'publish','post_title'=>$p['title'],'post_excerpt'=>$p['description'],'post_content'=>'<!-- wp:paragraph --><p>'.esc_html($p['description']).'</p><!-- /wp:paragraph -->'];
            $created=\Itmar\ShopifyClassPackage\Support\ProductCreationOrder::normalize((string)($p['createdAt']??''));
            if($created!==''){$gmt=gmdate('Y-m-d H:i:s',strtotime($created));$post['post_date_gmt']=$gmt;$post['post_date']=get_date_from_gmt($gmt);}
            $id=wp_insert_post(wp_slash($post),true);if(is_wp_error($id))Support::fail('体験商品を作成できません。');
            \Itmar\ShopifyClassPackage\Support\ProductCreationOrder::remember($id,$created);
            foreach(['prices_sales_price'=>'price','prices_list_price'=>'regular','quantity'=>'stock'] as $key=>$field)update_post_meta($id,$key,$p[$field]);$mediaIds=[];
            $p['images']=array_map(static function($name)use($id,&$mediaIds){
                if(!preg_match('/^isk-ec-[a-f0-9]{24}\.(jpg|jpeg|png|gif|webp|avif)$/D',$name))Support::fail('商品画像の指定が正しくありません。');
                $u=wp_upload_dir();$dir=$u['basedir'].'/itmar-ec-demo';wp_mkdir_p($dir);
                if(!copy('/tmp/'.$name,$dir.'/'.$name))Support::fail('体験用商品画像を保存できません。');
                $media=wp_insert_attachment(['post_mime_type'=>wp_get_image_mime($dir.'/'.$name),'post_title'=>'体験用商品画像','post_status'=>'inherit'],$dir.'/'.$name,$id,true);
                if(is_wp_error($media))Support::fail('体験用商品画像を登録できません。');
                $mediaIds[]=(int)$media;
                return wp_get_attachment_url($media);
            },array_values(array_unique($p['images'])));
            if($mediaIds)set_post_thumbnail($id,$mediaIds[0]);
            update_post_meta($id,'gallery',array_slice($mediaIds,1));
            $p['imageIds']=$mediaIds;
            update_post_meta($id,'_itmar_demo_product',$p);
        }
        $account=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'体験用の会員登録・ログイン','post_name'=>'ec-demo-account','post_content'=>'<!-- wp:shortcode -->[itmar_ec_demo_account]<!-- /wp:shortcode -->']);
        update_option('itmar_ec_demo_account_page',$account);
    }
}
