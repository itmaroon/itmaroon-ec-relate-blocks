<?php
// Actual WP rendering and request-policy checks. No external requests or preview rebuilds.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') exit;
use Itmar\ShopifyClassPackage\Interface\Admin\{CommerceSyncPage, PlaygroundPage};
use Itmar\ShopifyClassPackage\Infrastructure\Demo\{PlaygroundCommerce, PlaygroundExperience};
use Itmar\ShowroomKit\{Commerce, EcExperience, Package, Plugin};

add_filter('pre_http_request', static fn()=>new WP_Error('fixture_offline','No external HTTP'), PHP_INT_MAX);
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
$checks=[];
$check=static function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$before=hash_file('sha256',PlaygroundExperience::development_path());
$source=get_option('itmar_ec_development_source',[]);
$publications=serialize(get_option('itmar_showroom_publications'));
$check('EC owns the preview route',has_action('template_redirect',[PlaygroundExperience::class,'serve'])===-1);
$check('EC owns the creation action',has_action('admin_post_itmar_ec_playground_create')!==false);
$check('existing preview path is preserved',EcExperience::development_path()===PlaygroundExperience::development_path());
$notices=[];
foreach(['itmar_ec_playground_notice_','itmar_commerce_admin_notice_'] as $prefix)$notices[$prefix]=get_transient($prefix.get_current_user_id());
$_GET=['tab'=>'playground'];
ob_start();(new CommerceSyncPage())->renderPage();$html=ob_get_clean();
$check('EC tab has create/update and existing launch controls',str_contains($html,'itmar_ec_playground_create')&&str_contains($html,'Playgroundを開く')&&str_contains($html,'EC用Playgroundを更新'));
$check('existing source and dialog choices are restored',str_contains($html,'value="'.$source['type'].'|'.$source['id'].'"  selected=')&&str_contains($html,'value="'.$source['dialogSource'].'"  selected='));
$check('EC preview screen does not render Shopify credential fields',!str_contains($html,'name="shopify_admin_token"')&&!str_contains($html,'name="shopify_client_secret"'));
$_GET=['tab'=>'publish'];
ob_start();Plugin::screen();$kit=ob_get_clean();
$check('generic publisher has no EC-specific controls',!str_contains($kit,'name="ec_dialog_source"')&&!str_contains($kit,'value="ec_development"')&&!str_contains($kit,'EC開発用Playground'));
$check('generic publication and import remain available',str_contains($kit,'作品を取り込む')&&str_contains($kit,'作品を公開する')&&str_contains($kit,'Playground用ZIPをダウンロード'));
$templates=PlaygroundCommerce::account_templates();
$accountSources=['login'=>array_key_first($templates['login']),'register'=>array_key_first($templates['register'])];
$accounts=Commerce::account_works('Local fixture: test accounts only',$accountSources);
try {
    $check('compatibility API still delegates account packaging',count($accounts)===2);
    foreach($accounts as $kind=>$file) {
        $package=Package::read($file);
        $check($kind.' account stays free of site header and animation',!array_intersect(['itmar/falling','core/site-logo'],$package['manifest']['blocks']));
    }
} finally {foreach($accounts as $file)unlink($file);}
foreach($notices as $prefix=>$value)if($value!==false)set_transient($prefix.get_current_user_id(),$value,MINUTE_IN_SECONDS);
class PlaygroundDenied extends RuntimeException {}
$die=static fn()=>static function(){throw new PlaygroundDenied('denied');};
add_filter('wp_die_handler',$die,PHP_INT_MAX);add_filter('wp_die_cli_handler',$die,PHP_INT_MAX);
$page=new PlaygroundPage();
$_SERVER['REQUEST_METHOD']='GET';
$denied=false;try{$page->handleCreate();}catch(PlaygroundDenied $e){$denied=true;}
$check('GET cannot create a preview',$denied);
$_SERVER['REQUEST_METHOD']='POST';wp_set_current_user(0);
$denied=false;try{$page->handleCreate();}catch(PlaygroundDenied $e){$denied=true;}
$check('anonymous POST cannot create a preview',$denied);
wp_set_current_user(get_users(['role'=>'administrator','number'=>1])[0]->ID);
$_REQUEST=['_wpnonce'=>'invalid'];
$denied=false;try{$page->handleCreate();}catch(PlaygroundDenied $e){$denied=true;}
$check('administrator POST requires valid nonce',$denied);
$check('verification preserves preview data and public works',$before===hash_file('sha256',PlaygroundExperience::development_path())&&$source===get_option('itmar_ec_development_source',[])&&$publications===serialize(get_option('itmar_showroom_publications')));
echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;
