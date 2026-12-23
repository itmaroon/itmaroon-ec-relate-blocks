<?php
namespace Itmar\ShopifyClassPackage\Support {
class ShopifyApi{public static function normalizeShopDomain($value){return$value;}}
class ShopifyGraphQLClient {public function __construct(...$args){}public function request($query,$vars){return ['nodes'=>array_map(static fn($id)=>['id'=>$id,'category'=>['id'=>'gid://shopify/TaxonomyCategory/test','fullName'=>'English category']],$vars['ids'])];}}
}
namespace Itmar\ShopifyClassPackage\Interface\Rest {class ProductController{public function fetchProductImages($id){return [];}public function getUsedProductCategories(){return [['id'=>'gid://shopify/TaxonomyCategory/test','fullName'=>'日本語カテゴリ']];}}}
namespace {
define('ABSPATH',__DIR__);
$GLOBALS['meta']=[11=>['shopify_product_id'=>'100','_itmar_shopify_cache_created_at'=>'2026-12-10T01:00:00Z','_itmar_shopify_remote_state'=>'active','_itmar_shopify_cache_title'=>'Old higher Shopify ID'],22=>['shopify_product_id'=>'200','_itmar_shopify_cache_created_at'=>'2026-12-12T01:00:00Z','_itmar_shopify_remote_state'=>'active','_itmar_shopify_cache_title'=>'Newest'],33=>['shopify_product_id'=>'20','_itmar_shopify_cache_created_at'=>'2026-12-10T01:00:00Z','_itmar_shopify_remote_state'=>'active','_itmar_shopify_cache_title'=>'Old lower Shopify ID']];
function get_option($key,$fallback=''){return$key==='itmar_product_post'?'goods':$fallback;}
function get_posts($args){return array_map(static fn($id)=>(object)['ID'=>$id],array_keys($GLOBALS['meta']));}
function get_post_meta($id,$key,$single=true){return$GLOBALS['meta'][$id][$key]??'';}
function update_post_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;}
function sanitize_text_field($value){return$value;}
function wp_strip_all_tags($value){return strip_tags($value);}
function add_action($name,$callback,...$rest){$GLOBALS['hooks'][$name]=$callback;}
function add_filter($name,$callback,...$rest){$GLOBALS['hooks'][$name]=$callback;}
function is_admin(){return true;}
foreach($GLOBALS['meta']as&$row)$row['_itmar_shopify_shop_domain']='';unset($row);
require __DIR__.'/../shopify-class-package/src/Support/ProductCreationOrder.php';
require __DIR__.'/../../itmar-showroom-kit/includes/commerce.php';
require __DIR__.'/../shopify-class-package/src/Infrastructure/Demo/PlaygroundCommerce.php';
$checks=[];$check=function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$order=\Itmar\ShopifyClassPackage\Support\ProductCreationOrder::class;
$check('timestamps normalize offsets to UTC',$order::normalize('2026-12-10T10:00:00+09:00')==='2026-12-10T01:00:00Z');
$check('relative and malformed dates are rejected',$order::normalize('tomorrow')===''&&$order::normalize('')==='');
$order::remember(11,'');$check('missing response date does not erase the cached date',get_post_meta(11,$order::META)==='2026-12-10T01:00:00Z');
$snapshot=\Itmar\ShowroomKit\Commerce::snapshot();
$check('snapshot uses Shopify dates with deterministic ties',array_column($snapshot['products'],'title')===['Newest','Old higher Shopify ID','Old lower Shopify ID']);
$check('source IDs never enter the portable snapshot',!str_contains(json_encode($snapshot),'_source_id')&&!str_contains(json_encode($snapshot),'shopify_product_id'));
$check('category uses the normal site label and a portable identifier',$snapshot['products'][0]['category']['fullName']==='日本語カテゴリ'&&str_starts_with($snapshot['products'][0]['category']['id'],'demo-category-')&&!str_contains(json_encode($snapshot),'gid:'));
$order::register_admin('goods');
$query=new class{public array$v=['post_type'=>'goods','orderby'=>'','order'=>'ASC'];public function is_main_query(){return true;}public function get($key){return$this->v[$key]??'';}public function set($key,$value){$this->v[$key]=$value;}};
($GLOBALS['hooks']['pre_get_posts'])($query);$check('admin default is newest Shopify creation first',$query->v['itmar_creation_order']==='shopify'&&$query->v['order']==='DESC');
$query->v=['post_type'=>'goods','orderby'=>'title','order'=>'ASC'];($GLOBALS['hooks']['pre_get_posts'])($query);$check('explicit admin sorting is preserved',!isset($query->v['itmar_creation_order']));
$query->v=['post_type'=>'post','orderby'=>''];($GLOBALS['hooks']['pre_get_posts'])($query);$check('unrelated post types are untouched',!isset($query->v['itmar_creation_order']));
echo json_encode(['passed'=>count($checks),'checks'=>$checks])."\n";
}
