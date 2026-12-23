<?php
if(!defined('WP_CLI')||!WP_CLI||wp_get_environment_type()!=='local')exit;
use Itmar\ShopifyClassPackage\Support\{ShopifyApi,ShopifyGraphQLClient};
$domain=ShopifyApi::normalizeShopDomain((string)get_option('shopify_shop_domain'));
if($domain!=='itmar-showroom-demo.myshopify.com')throw new RuntimeException('Expected dedicated demo store');
add_filter('http_request_args',static function($args,$url){$ca=WP_CONTENT_DIR.'/uploads/certs/itmar-relay-ca.pem';if(str_ends_with((string)wp_parse_url($url,PHP_URL_HOST),'.myshopify.com')&&is_readable($ca))$args['sslcertificates']=$ca;return$args;},100,2);
$client=new ShopifyGraphQLClient($domain,(string)get_option('shopify_admin_token'));
$data=$client->request('query ($first: Int!) { products(first: $first, sortKey: CREATED_AT, reverse: true) { nodes { id title createdAt } pageInfo { hasNextPage } } }', ['first'=>100]);
echo wp_json_encode(['has_more'=>$data['products']['pageInfo']['hasNextPage'],'products'=>array_map(static fn($p)=>['title'=>$p['title'],'createdAt'=>$p['createdAt']],$data['products']['nodes'])],JSON_UNESCAPED_UNICODE)."\n";
