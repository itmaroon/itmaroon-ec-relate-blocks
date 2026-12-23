<?php
// Real SQL and queue handlers in a rolled-back transaction. No Shopify calls.
if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') exit;
require_once __DIR__.'/../vendor/autoload.php';
use Itmar\ShopifyClassPackage\Infrastructure\Queue\CommerceQueue;
use Itmar\ShopifyClassPackage\Infrastructure\Queue\PermanentQueueException;
use Itmar\ShopifyClassPackage\Interface\Admin\CommerceSyncPage;
add_filter('pre_http_request', static fn()=>new WP_Error('offline','HTTP disabled during verification'), PHP_INT_MAX);
global $wpdb;
$table = $wpdb->prefix.'itmar_commerce_queue';
$queue = CommerceQueue::instance();
$queue->maybeInstall();
$checks=[];
$check=static function($name,$ok)use(&$checks){if(!$ok)throw new RuntimeException($name);$checks[]=$name;};
$columns=$wpdb->get_col("SHOW COLUMNS FROM {$table}");
$check('queue schema includes run and execution timestamp',in_array('sync_run',$columns,true)&&in_array('executed_at',$columns,true));
foreach ([$table,$wpdb->options] as $t) if($wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$t))!=='InnoDB')throw new RuntimeException('Transaction required');
$wpdb->query('START TRANSACTION');
try {
    $wpdb->query("DELETE FROM {$table}");
    foreach(['inbound','outbound'] as $d){delete_option('itmar_commerce_latest_run_'.$d);delete_option('itmar_commerce_last_executed_'.$d);}
    $add=static function($direction,$action,$key)use($queue){$id=$queue->enqueue(['provider'=>'shopify','direction'=>$direction,'action'=>$action,'dedupe_key'=>$key,'payload'=>['private'=>'DO_NOT_EXPORT_SECRET']]);if(is_wp_error($id))throw new RuntimeException('enqueue failed');return$id;};
    $process=new ReflectionMethod(CommerceQueue::class,'processOne');
    $childId=0;
    $queue->registerHandler('shopify',static function($item)use($add,&$childId){
        if($item['action']==='scan_catalog')$childId=$add('inbound','import_product','test-child');
        if($item['action']==='fail_fixture')throw new PermanentQueueException('unauthorized token DO_NOT_EXPORT_SECRET customer@example.test');
        if($item['action']==='retry_fixture')throw new RuntimeException('timeout fixture');
        return true;
    });
    $a=$add('inbound','scan_catalog','test-root');
    $process->invoke($queue,$a);
    $run=$wpdb->get_var($wpdb->prepare("SELECT sync_run FROM {$table} WHERE id=%d",$a));
    $check('inbound scan child inherits run',$run===$wpdb->get_var($wpdb->prepare("SELECT sync_run FROM {$table} WHERE id=%d",$childId)));
    $s=$queue->getDirectionSummaries();
    $check('scan success and waiting child counted together',(int)$s['inbound']['completed']===1&&(int)$s['inbound']['pending']===1);
    $process->invoke($queue,$childId);
    $check('last execution recorded',$queue->getDirectionSummaries()['inbound']['last_executed']!=='');
    $old=$add('outbound','create_product','old-success');$process->invoke($queue,$old);
    $run=$queue->beginRun('outbound');
    $good=$add('outbound','update_product','new-good');
    $bad=$add('outbound','fail_fixture','new-bad');
    $queue->endRun('outbound');
    $check('bulk items share run',$wpdb->get_var($wpdb->prepare("SELECT sync_run FROM {$table} WHERE id=%d",$good))===$run&&$wpdb->get_var($wpdb->prepare("SELECT sync_run FROM {$table} WHERE id=%d",$bad))===$run);
    $process->invoke($queue,$good);$process->invoke($queue,$bad);
    $s=$queue->getDirectionSummaries();
    $check('latest run excludes older successes',(int)$s['outbound']['completed']===1&&(int)$s['outbound']['failed']===1);
    $check('directions are independent',(int)$s['inbound']['completed']===2&&(int)$s['inbound']['failed']===0);
    // An older running job must not replace the newest requested run when it queues children.
    $scan=$add('inbound','scan_catalog','old-scan');
    $latest=$add('inbound','import_product','new-scan');
    $latestRun=get_option('itmar_commerce_latest_run_inbound');$process->invoke($queue,$scan);
    $check('older child cannot replace latest run',get_option('itmar_commerce_latest_run_inbound')===$latestRun);
    $retry=$add('outbound','retry_fixture','new-retry');$process->invoke($queue,$retry);
    $processing=$add('outbound','update_product','active');
    $wpdb->update($table,['status'=>'processing'],['id'=>$processing]);
    $s=$queue->getDirectionSummaries();
    $check('automatic retry counts as waiting',(int)$s['outbound']['pending']===1);
    $check('processing and unresolved failures remain visible',(int)$s['outbound']['processing']===1&&(int)$s['outbound']['unresolved']===1);
    $queue->retry($bad);
    $check('manual retry moves failure to waiting',(int)$queue->getDirectionSummaries()['outbound']['pending']===2);
    // Re-enqueue is still deduplicated, with fresh execution metadata.
    $again=$add('outbound','update_product','new-good');
    $check('dedupe keeps ID and clears previous execution',$again===$good&&$wpdb->get_var($wpdb->prepare("SELECT executed_at FROM {$table} WHERE id=%d",$good))===null);
    $wpdb->update($table,['action'=>'=UNTRUSTED()','last_error'=>'token DO_NOT_EXPORT_SECRET customer@example.test'],['id'=>$bad]);
    wp_set_current_user(1);
    load_textdomain('itmaroon-ec-relate-blocks',dirname(__DIR__).'/languages/itmaroon-ec-relate-blocks-ja.mo');
    $page=new CommerceSyncPage();
    $stream=fopen('php://temp','w+b');$page->writeLogCsv($stream);rewind($stream);$csv=stream_get_contents($stream);fclose($stream);
    $check('CSV includes UTF-8 BOM and both directions',str_starts_with($csv,"\xEF\xBB\xBF")&&str_contains($csv,'Shopify → WordPress')&&str_contains($csv,'WordPress → Shopify'));
    $check('CSV neutralizes spreadsheet formulas',str_contains($csv,"'=UNTRUSTED()"));
    $check('CSV omits payload raw exception and personal data',!str_contains($csv,'DO_NOT_EXPORT_SECRET')&&!str_contains($csv,'customer@example.test')&&str_contains($csv,'認証・アクセス権限を確認してください。'));
    ob_start();$page->renderPage();$html=ob_get_clean();
    $check('page renamed and old product and log tables removed',str_contains($html,'<h1>EC連携設定</h1>')&&!str_contains($html,'Shopify product ID')&&!str_contains($html,'name="queue_id"')&&!str_contains($html,'=UNTRUSTED()'));
    $check('page has direction summary and secure CSV form',str_contains($html,'成功（直近）')&&str_contains($html,'最終実行日時')&&str_contains($html,'itmar_commerce_export_log')&&str_contains($html,'_wpnonce'));
    $check('page preserves settings and both sync controls',str_contains($html,'itmar_ec_site_settings')&&str_contains($html,'itmar_commerce_upload_products')&&str_contains($html,'itmar_commerce_sync_now'));
    class CsvDenied extends RuntimeException {}
    $die=static fn()=>static function(){throw new CsvDenied('denied');};
    add_filter('wp_die_handler',$die,PHP_INT_MAX);add_filter('wp_die_cli_handler',$die,PHP_INT_MAX);
    wp_set_current_user(0);$denied=false;try{$page->handleExportLog();}catch(CsvDenied $e){$denied=true;}
    $check('CSV requires administrator',$denied);
    wp_set_current_user(1);$_REQUEST=$_POST=['_wpnonce'=>'invalid'];$denied=false;try{$page->handleExportLog();}catch(CsvDenied $e){$denied=true;}
    $check('CSV requires valid nonce',$denied);
    echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT).PHP_EOL;
} finally {
    $queue->endRun('outbound');$queue->endRun('inbound');
    $wpdb->query('ROLLBACK');wp_cache_flush();
}
