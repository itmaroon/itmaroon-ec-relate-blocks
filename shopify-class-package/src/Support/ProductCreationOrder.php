<?php
namespace Itmar\ShopifyClassPackage\Support;
if(!defined('ABSPATH'))exit;

/** Shopify creation time is distinct from the date WordPress imported a product. */
final class ProductCreationOrder {
    public const META='_itmar_shopify_cache_created_at';
    public static function normalize(string $value): string {
        if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D',$value))return '';
        $time=strtotime($value);return$time===false?'':gmdate('Y-m-d\TH:i:s\Z',$time);
    }
    public static function remember(int $postId,string $value): void {
        $value=self::normalize($value);if($value!=='')update_post_meta($postId,self::META,$value);
    }
    /** Read only missing timestamps from Shopify. Never run a product mutation. */
    public static function hydrate_missing(array $posts): void {
        $pending=[];$domain=ShopifyApi::normalizeShopDomain((string)get_option('shopify_shop_domain'));
        foreach($posts as$p){
            if(self::normalize((string)get_post_meta($p->ID,self::META,true))!=='')continue;
            $id=(string)get_post_meta($p->ID,'shopify_product_id',true);
            $linked=ShopifyApi::normalizeShopDomain((string)get_post_meta($p->ID,'_itmar_shopify_shop_domain',true));
            if(!preg_match('/^\d+$/D',$id)||$linked!==$domain)throw new \RuntimeException('商品のShopify接続と同期状態を確認してください。作成日時を取得できません。');
            $pending['gid://shopify/Product/'.$id]=(int)$p->ID;
        }
        if(!$pending)return;
        $token=(string)get_option('shopify_admin_token');if($domain===''||$token==='')throw new \RuntimeException('Shopifyの商品作成日時を取得する接続設定がありません。');
        $client=new ShopifyGraphQLClient($domain,$token);
        foreach(array_chunk(array_keys($pending),100)as$ids){
            $data=$client->request('query ProductCreationTimes($ids: [ID!]!) { nodes(ids: $ids) { ... on Product { id createdAt } } }',['ids'=>$ids]);
            foreach($data['nodes']??[]as$node){if(!is_array($node)||!isset($pending[$node['id']??'']))continue;self::remember($pending[$node['id']],(string)($node['createdAt']??''));}
        }
        foreach($pending as$postId)if(self::normalize((string)get_post_meta($postId,self::META,true))==='')throw new \RuntimeException('Shopifyの商品作成日時が未取得です。商品の同期状態を確認してください。');
    }
    /** Default admin order only; preserve deliberate sorting by other columns. */
    public static function register_admin(string $type,bool $demo=false): void {
        add_filter('manage_'.$type.'_posts_columns',static function($columns)use($demo){$columns['itmar_created_at']=$demo?'商品作成日時':'Shopify作成日時';return$columns;});
        add_filter('manage_edit-'.$type.'_sortable_columns',static function($columns){$columns['itmar_created_at']='itmar_created_at';return$columns;});
        add_action('manage_'.$type.'_posts_custom_column',static function($column,$postId)use($demo){if($column!=='itmar_created_at')return;$value=self::normalize((string)get_post_meta($postId,self::META,true));if($value===''&&$demo)$value=(string)get_post_field('post_date_gmt',$postId);$time=$value!==''?strtotime($value):false;echo $time===false?'—':esc_html(get_date_from_gmt(gmdate('Y-m-d H:i:s',$time),get_option('date_format').' '.get_option('time_format')));},10,2);
        add_action('pre_get_posts',static function($query)use($type,$demo){
            if(!is_admin()||!$query->is_main_query()||$query->get('post_type')!==$type)return;
            $orderBy=$query->get('orderby');if($orderBy!==''&&$orderBy!==null&&$orderBy!=='itmar_created_at')return;
            $query->set('itmar_creation_order',$demo?'demo':'shopify');
            $query->set('order',$orderBy==='itmar_created_at'&&strtoupper((string)$query->get('order'))==='ASC'?'ASC':'DESC');
        });
        add_filter('posts_clauses',static function($clauses,$query){
            $mode=$query->get('itmar_creation_order');if(!$mode)return$clauses;global$wpdb;
            $clauses['join'].=$wpdb->prepare(" LEFT JOIN {$wpdb->postmeta} AS itmar_created_order ON ({$wpdb->posts}.ID=itmar_created_order.post_id AND itmar_created_order.meta_key=%s)",self::META);
            $date="COALESCE(NULLIF(itmar_created_order.meta_value,''),".($mode==='demo'?"CONCAT(REPLACE({$wpdb->posts}.post_date_gmt,' ','T'),'Z')":"''").")";
            $direction=strtoupper((string)$query->get('order'))==='ASC'?'ASC':'DESC';
            if($mode==='shopify'){
                $clauses['join'].=$wpdb->prepare(" LEFT JOIN {$wpdb->postmeta} AS itmar_created_product_id ON ({$wpdb->posts}.ID=itmar_created_product_id.post_id AND itmar_created_product_id.meta_key=%s)",'shopify_product_id');
                $tie="CAST(itmar_created_product_id.meta_value AS UNSIGNED) {$direction}, {$wpdb->posts}.ID {$direction}";
            }else{$tie="{$wpdb->posts}.ID ASC";}
            $clauses['orderby']="CASE WHEN {$date}='' THEN 1 ELSE 0 END ASC, {$date} {$direction}, {$tie}";return$clauses;
        },10,2);
    }
}
