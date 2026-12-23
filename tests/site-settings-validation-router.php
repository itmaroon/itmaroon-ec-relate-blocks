<?php
// Read-only, loopback-only use of the installed WordPress block validation engine.
if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(403);exit;}
if(!defined('DISABLE_WP_CRON'))define('DISABLE_WP_CRON',true);
if(!defined('WP_ADMIN'))define('WP_ADMIN',true);
require dirname(__DIR__,4).'/wp-load.php';if(wp_get_environment_type()!=='local'){http_response_code(403);exit;}
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit;}
require_once ABSPATH.'wp-admin/includes/post.php';
require_once ABSPATH.'wp-admin/includes/class-wp-screen.php';require_once ABSPATH.'wp-admin/includes/screen.php';set_current_screen('post');
$sources=[];$names=[];$walk=function($bs)use(&$walk,&$names){foreach($bs as$b){if($b['blockName'])$names[$b['blockName']]=true;$walk($b['innerBlocks']);}};
foreach([7213,7374]as$id){$p=get_post($id);$sources[$id]=$p->post_content;$walk(parse_blocks($p->post_content));}
wp_enqueue_script('wp-block-library');wp_add_inline_script('wp-blocks','wp.blocks.unstable__bootstrapServerSideBlockDefinitions('.wp_json_encode(get_block_editor_server_block_settings()).');','after');
do_action('enqueue_block_editor_assets');
foreach(array_keys($names)as$name){$type=WP_Block_Type_Registry::get_instance()->get_registered($name);foreach($type->editor_script_handles??[]as$handle)wp_enqueue_script($handle);}
?><!doctype html><html lang="ja"><head><meta charset="utf-8"><title>EC保存互換性の検証</title><?php wp_head();?></head><body><h1>EC保存互換性の検証</h1><button id="check">既存テンプレート・パターンを検証</button><pre id="result">待機中（読み取り専用）</pre><?php wp_footer();?><script>
const sources=<?php echo wp_json_encode($sources,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);?>;
document.getElementById('check').onclick=()=>{try{
 if(!wp.blocks.getBlockType('core/paragraph'))wp.blockLibrary.registerCoreBlocks();
 const flatten=bs=>bs.flatMap(b=>[b,...flatten(b.innerBlocks)]);
 const results=Object.entries(sources).map(([id,html])=>{const blocks=flatten(wp.blocks.parse(html));return {id,blocks:blocks.length,invalid:blocks.filter(b=>b.isValid===false).map(b=>b.name),unregistered:blocks.filter(b=>!wp.blocks.getBlockType(b.name)).map(b=>b.name)};});
 document.getElementById('result').textContent=JSON.stringify(results,null,2);
}catch(e){document.getElementById('result').textContent=e.message;}};
</script></body></html>
