<?php
declare(strict_types=1);
require_once __DIR__.'/../src/PersonalManualPrint.php';
require_once __DIR__.'/../src/Database.php';
require_once __DIR__.'/../src/CourierPrintPolicy.php';
require_once __DIR__.'/../src/PrintService.php';
require_once __DIR__.'/../src/HostPathResolver.php';
function checkManual(bool $condition,string $message):void { if(!$condition)throw new RuntimeException($message); }
function rejectManual(callable $fn):void { try{$fn();}catch(RuntimeException|InvalidArgumentException){return;}throw new RuntimeException('Unexpectedly accepted invalid phase/state.'); }

checkManual(PersonalManualPrint::matches(['sku_id'=>'lcalpsh6']),'SKU profile not recognized.');
checkManual(!PersonalManualPrint::matches(['sku_id'=>'LCALPSH5']),'Unrelated SKU affected.');
checkManual(PersonalManualPrint::matches(['sku_id'=>' lweka6psh6 ']),'Weekly Personal SKU profile not recognized.');
$profileService=(new ReflectionClass(PrintService::class))->newInstanceWithoutConstructor();
foreach(['LCALPSH6','LWEKA6PSH6'] as $sku){
    $mapping=$profileService->prepareMapping(['sku_id'=>$sku]);
    checkManual(basename($mapping['file_path'])===$sku.'-ready.pdf','Personal SKU used another design.');
    checkManual($mapping['page_to']===60&&$mapping['paper']==='PERSONAL','Wrong Personal production profile.');
}
foreach(['even'=>range(2,60,2),'odd'=>range(1,59,2)] as $phase=>$pages){
    $tokens=explode(',',PersonalManualPrint::settings($phase,1));
    checkManual(array_map('intval',array_slice($tokens,0,30))===$pages,'Wrong phase ordering.');
    checkManual(in_array('simplex',$tokens,true)&&in_array('bin=261',$tokens,true)&&in_array($phase,$tokens,true),'Wrong tray/duplex/parity.');
    checkManual(!in_array('paper=A6',$tokens,true),'Personal incorrectly treated as ISO A6.');
}
rejectManual(fn()=>PersonalManualPrint::settings('all',1));
rejectManual(fn()=>PersonalManualPrint::settings('even',0));
checkManual(str_starts_with(PersonalManualPrint::settings('even',1,1,8),'2,4,6,8,10,12,14,16,even,'),'Replacement front range is wrong.');
checkManual(str_starts_with(PersonalManualPrint::settings('odd',1,1,8),'1,3,5,7,9,11,13,15,odd,'),'Replacement lost blank page 1 or wrong back range.');
checkManual(str_starts_with(PersonalManualPrint::settings('even',1,30,30),'60,even,'),'Last blank page missing.');
checkManual(str_starts_with(PersonalManualPrint::settings('odd',1,9,10),'17,19,odd,'),'Middle-sheet offset is wrong.');
foreach([[0,8],[9,8],[1,31]] as [$from,$to]) rejectManual(fn()=>PersonalManualPrint::settings('even',1,$from,$to));
foreach([['sheet_from'=>1.5,'sheet_to'=>8,'note'=>'bad'],['sheet_from'=>1,'sheet_to'=>8,'note'=>' ']] as $bad) rejectManual(fn()=>PersonalManualPrint::replacementInput($bad));
$legacy=PersonalManualPrint::orderReplacement(['page_from'=>1,'page_to'=>16,'copies'=>1,'manual_profile'=>true],true);
checkManual($legacy===['sheet_from'=>1,'sheet_to'=>8,'note'=>'Salah cetak'],'Legacy page range was discarded instead of replacing eight sheets.');
checkManual(str_starts_with(PersonalManualPrint::settings('even',1,$legacy['sheet_from'],$legacy['sheet_to']),'2,4,6,8,10,12,14,16,even,'),'Legacy request expanded to a full pack.');
$middle=PersonalManualPrint::orderReplacement(['page_from'=>2,'page_to'=>3,'replacement_note'=>'Uji'],true);
checkManual($middle===['sheet_from'=>1,'sheet_to'=>2,'note'=>'Uji'],'Legacy pages did not expand to complete sheet pairs.');
checkManual(PersonalManualPrint::orderReplacement([],false)===null,'New full-pack printing was blocked.');
checkManual(PersonalManualPrint::orderReplacement(['page_from'=>1,'page_to'=>60],false)===null,'Normal initial profile was blocked.');
checkManual(PersonalManualPrint::orderReplacement(['replacement'=>['sheet_from'=>1,'sheet_to'=>30,'note'=>'Semua rusak']],true)['sheet_to']===30,'Explicit full-pack replacement was blocked.');
foreach([[],['page_from'=>1,'page_to'=>60],['page_from'=>1,'page_to'=>0],['page_from'=>1.5,'page_to'=>16],['page_from'=>1,'page_to'=>61],['page_from'=>17,'page_to'=>16],['page_from'=>1],['replacement'=>'bad']] as $bad) rejectManual(fn()=>PersonalManualPrint::orderReplacement($bad,true));
rejectManual(fn()=>PersonalManualPrint::orderReplacement(['page_from'=>1,'page_to'=>16],false));
rejectManual(fn()=>PersonalManualPrint::orderReplacement(['replacement'=>$legacy],false));
checkManual(PersonalManualPrint::workerUsesDeviceLock('wf5390'),'WF-C5390 must serialize session creation and claims.');
checkManual(PersonalManualPrint::workerUsesDeviceLock('all'),'Legacy worker must honor the reservation.');
foreach(['wf5790','brother','l3210','other'] as $group){
    checkManual(!PersonalManualPrint::workerUsesDeviceLock($group),'Other printer group tried to own the WF-C5390 lock.');
}
$config=require __DIR__.'/../config.php';$db=Database::mysql($config['mysql']);
// Reproduce a database reconnect while a PDOStatement retains the old connection.
// This uses a separate diagnostic lock and never touches the running worker's lock.
$connect=static function()use($config):PDO{
    $c=$config['mysql'];
    return new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$c['host'],$c['port'],$c['database']),$c['username'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
};
$lockName='paperbell:personal-lock-test:'.bin2hex(random_bytes(6));
$workerConnection=$connect();$retained=$workerConnection->prepare('SELECT GET_LOCK(?,0)');$retained->execute([$lockName]);
checkManual((int)$retained->fetchColumn()===1,'Could not acquire diagnostic lock.');
$owner=$workerConnection;$ownerId=(int)$workerConnection->query('SELECT CONNECTION_ID()')->fetchColumn();
$workerConnection=$connect();
$probe=$workerConnection->prepare('SELECT IS_USED_LOCK(?)');$probe->execute([$lockName]);
checkManual((int)$probe->fetchColumn()===$ownerId,'Regression fixture did not retain the original owner.');
try {
    checkManual(PersonalManualPrint::releaseDeviceLock($owner,$lockName),'Reconnect released the replacement connection instead of the actual owner.');
    checkManual($owner===null,'Original owner reference was not cleared.');
    $probe->execute([$lockName]);checkManual($probe->fetchColumn()===null,'Diagnostic advisory lock leaked.');
    $claim=$workerConnection->prepare('SELECT GET_LOCK(?,0)');$claim->execute([$lockName]);
    checkManual((int)$claim->fetchColumn()===1,'Next session could not acquire the released lock.');
} finally {
    $retained=null;
    $workerConnection->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    $workerConnection=null;
}
// Connection-local tables isolate the tests from runtime jobs, sessions and orders.
new PersonalManualPrint($db);
foreach(['personal_manual_sessions','personal_manual_replacements','print_jobs'] as $table){
    $ddl=$db->query('SHOW CREATE TABLE '.$table)->fetch(PDO::FETCH_NUM)[1];
    $db->exec(str_replace('CREATE TABLE','CREATE TEMPORARY TABLE',$ddl));
}
$db->exec('CREATE TEMPORARY TABLE order_process (id BIGINT PRIMARY KEY,order_sn VARCHAR(100),printed INT DEFAULT 0,printed_odd INT DEFAULT 0,printed_even INT DEFAULT 0,printed_at BIGINT NULL)');
$db->exec('CREATE TEMPORARY TABLE orders (order_sn VARCHAR(100) PRIMARY KEY,unprinted_lines INT,last_printed_at BIGINT NULL)');
try {
    $service=new PersonalManualPrint($db);
    $enqueue=function(array $job,string $settings)use($db):int{
        $db->prepare("INSERT INTO print_jobs(job_type,order_sn,order_process_id,file_path,printer,print_settings,copies,status,message,error,created_by,created_at) VALUES(?,?,?,?,?,?,?,'queued','','','test',?)")->execute([$job['job_type'],$job['order_sn'],$job['order_process_id'],$job['file_path'],$job['printer'],$settings,$job['copies'],time()]);return(int)$db->lastInsertId();
    };
    $db->exec("INSERT INTO order_process(id,order_sn) VALUES(1,'');INSERT INTO orders VALUES('',1,NULL)");
    $job=['job_type'=>'product','order_process_id'=>1,'order_sn'=>'','file_path'=>'unused.pdf','printer'=>PersonalManualPrint::PRINTER,'copies'=>2,'created_by'=>'test'];
    rejectManual(fn()=>$service->start(array_replace($job,['printer'=>'Wrong printer']),$enqueue));
    $start=$service->start($job,$enqueue);$sid=$start['session_id'];$evenId=$start['id'];
    rejectManual(fn()=>$service->start($job,$enqueue));
    rejectManual(fn()=>$service->action($sid,'continue',$enqueue));
    checkManual(count($service->active())===1,'Session lost on reload.');
    checkManual(!PersonalManualPrint::allows($service->active(),['id'=>999,'printer'=>'EPSON WF-C5390 Series']),'Alias bypassed device reservation.');
    checkManual(PersonalManualPrint::allows($service->active(),['id'=>999,'printer'=>'EPSON WF-C5790 Series']),'Other printer blocked.');
    checkManual(PersonalManualPrint::allows($service->active(),['id'=>$evenId,'printer'=>$job['printer']]),'Own phase blocked.');
    $gateIds=$db->query("SELECT id FROM print_jobs WHERE status='queued'".PersonalManualPrint::workerFilter(true))->fetchAll(PDO::FETCH_COLUMN);
    checkManual(array_map('intval',$gateIds)===[$evenId],'Worker SQL blocked the current phase.');
    checkManual(!$db->query("SELECT id FROM print_jobs WHERE status='queued'".PersonalManualPrint::workerFilter(false))->fetchAll(),'Printer lock bypassed.');
    $db->prepare("UPDATE print_jobs SET status='submitted' WHERE id=?")->execute([$evenId]);$service->submitted($evenId);
    checkManual($service->active()[0]['status']==='waiting_flip','Missing flip pause.');
    $odd=$service->action($sid,'continue',$enqueue);$oddId=$odd['id']??(int)$db->query('SELECT MAX(id) FROM print_jobs')->fetchColumn();
    $repeat=$service->action($sid,'continue',$enqueue);
    checkManual((int)$repeat['id']===$oddId&&(int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn()===2,'Double click duplicated back phase.');
    checkManual((int)$db->query('SELECT printed FROM order_process')->fetchColumn()===0,'Item completed before phase 2 submission.');
    rejectManual(fn()=>$service->action($sid,'finish',$enqueue));
    $db->prepare("UPDATE print_jobs SET status='failed' WHERE id=?")->execute([$oddId]);
    checkManual(count($service->active())===1,'Failed phase 2 released the session.');
    checkManual((int)$db->query('SELECT printed FROM order_process')->fetchColumn()===0,'Failed phase 2 marked the item printed.');
    $db->prepare("UPDATE print_jobs SET status='submitted' WHERE id=?")->execute([$oddId]);$service->submitted($oddId);
    checkManual(!$service->active(),'Phase 2 did not finish automatically.');
    $service->action($sid,'finish',$enqueue);
    checkManual(!$service->active(),'Reservation not released.');
    checkManual((int)$db->query('SELECT printed FROM order_process')->fetchColumn()===1,'Automatic finish did not complete item.');
    rejectManual(fn()=>$service->action($sid,'continue',$enqueue));
    $db->exec("UPDATE print_jobs SET status='completed' WHERE status='submitted'");
    $next=$service->start($job,$enqueue);$service->action($next['session_id'],'cancel',$enqueue);
    checkManual(!$service->active(),'Cancelled session retained reservation.');
    // Repair within the original inspection keeps its reservation and completes only after QC.
    $db->exec('UPDATE order_process SET printed=0,printed_odd=0,printed_even=0,printed_at=NULL');
    $repair=$service->start($job,$enqueue);$repairSid=$repair['session_id'];
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$repair['id']]);$service->submitted($repair['id']);
    $service->action($repairSid,'continue',$enqueue);$original=$service->active()[0];
    $repairInput=['sheet_from'=>1,'sheet_to'=>8,'note'=>'Test: verkeerd om','previous_odd_job_id'=>$original['odd_job_id']];
    rejectManual(fn()=>$service->action($repairSid,'replace',$enqueue,$repairInput,'tester'));
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$original['odd_job_id']]);$service->submitted((int)$original['odd_job_id']);
    $service->action($repairSid,'replace',$enqueue,$repairInput,'tester');
    $current=$service->active()[0];$replacementEven=(int)$current['even_job_id'];
    checkManual((int)$current['sheet_count']===8 && (int)$current['replacement']['complete_order']===1,'Repair metadata/count lost.');
    checkManual((int)$db->query('SELECT printed FROM order_process')->fetchColumn()===0,'Repair marked order before final QC.');
    $count=(int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn();
    $service->action($repairSid,'replace',$enqueue,$repairInput,'tester');
    checkManual((int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn()===$count,'Duplicate repair created another phase.');
    rejectManual(fn()=>$service->action($repairSid,'finish',$enqueue));
    checkManual(!PersonalManualPrint::allows($service->active(),['id'=>$original['even_job_id'],'printer'=>$job['printer']]),'Original phase bypassed repair reservation.');
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$replacementEven]);$service->submitted($replacementEven);
    $service->action($repairSid,'continue',$enqueue);$current=$service->active()[0];
    $settings=$db->query('SELECT print_settings FROM print_jobs WHERE id='.(int)$current['odd_job_id'])->fetchColumn();
    checkManual(str_starts_with($settings,'1,3,5,7,9,11,13,15,odd,')&&str_contains($settings,',1x,'),'Repair printed whole pack or multiple copies.');
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$current['odd_job_id']]);$service->submitted((int)$current['odd_job_id']);
    $service->action($repairSid,'finish',$enqueue);
    checkManual((int)$db->query('SELECT printed FROM order_process')->fetchColumn()===1,'Repair QC failed to complete original pack.');
    // A standalone replacement preserves the already completed order, including timestamps.
    $db->exec('UPDATE order_process SET printed_at=123');
    $standalone=$service->start($job,$enqueue,['sheet_from'=>30,'sheet_to'=>30,'note'=>'Last sheet']);
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$standalone['id']]);$service->submitted($standalone['id']);
    $service->action($standalone['session_id'],'continue',$enqueue);$current=$service->active()[0];
    $db->prepare("UPDATE print_jobs SET status='completed' WHERE id=?")->execute([$current['odd_job_id']]);$service->submitted((int)$current['odd_job_id']);
    checkManual(!$service->active(),'Standalone replacement did not finish automatically.');
    checkManual((int)$db->query('SELECT printed_at FROM order_process')->fetchColumn()===123,'Standalone repair altered original completion.');
    checkManual((int)$db->query('SELECT COUNT(*) FROM personal_manual_replacements')->fetchColumn()===2,'Waste history not retained.');
    $history=$service->replacementHistory();
    checkManual(count($history)===2 && (int)$history[1]['damaged_sheets']===8 && $history[1]['status']==='completed','Finished replacement history/count incorrect.');
    // Exercise the real PrintService deduplication, not just the test enqueue callback.
    $printing=(new ReflectionClass(PrintService::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(PrintService::class,'db'))->setValue($printing,$db);
    $realEnqueue=(new ReflectionMethod(PrintService::class,'personalEnqueue'))->invoke($printing);
    $real=$service->start($job,$realEnqueue);
    $db->prepare("UPDATE print_jobs SET status='submitted' WHERE id=?")->execute([$real['id']]);$service->submitted($real['id']);
    $service->action($real['session_id'],'continue',$realEnqueue);
    $session=$service->active()[0];
    checkManual((int)$session['odd_job_id']!==(int)$session['even_job_id'],'Phase 2 reused the phase 1 job.');
    $settings=$db->query('SELECT print_settings FROM print_jobs WHERE id='.(int)$session['odd_job_id'])->fetchColumn();
    checkManual(str_starts_with($settings,'1,3,5,7,')&&str_contains($settings,',2x,'),'Phase 2 changed page order or copy count.');
    $service->action($real['session_id'],'cancel',$realEnqueue);
    // Reproduce the old browser payload through the actual order-print entry point.
    $db->exec("ALTER TABLE order_process ADD item_key VARCHAR(100) DEFAULT 'LCALPSH6', ADD model_sku VARCHAR(100) DEFAULT '', ADD item_sku VARCHAR(100) DEFAULT '', ADD item_name VARCHAR(100) DEFAULT '', ADD model_name VARCHAR(100) DEFAULT '', ADD qty INT DEFAULT 1, ADD status VARCHAR(30) DEFAULT 'COMPLETED'");
    $db->exec('ALTER TABLE orders ADD raw_json TEXT NULL');
    $db->exec('CREATE TEMPORARY TABLE data_mappings (sku_id VARCHAR(100) PRIMARY KEY)');
    $db->exec("INSERT INTO data_mappings VALUES('LCALPSH6')");
    $db->exec("UPDATE print_jobs SET status='completed' WHERE status='submitted'");
    (new ReflectionProperty(PrintService::class,'pathResolver'))->setValue($printing,new HostPathResolver());
    (new ReflectionProperty(PrintService::class,'settingsCache'))->setValue($printing,['visible'=>[PersonalManualPrint::PRINTER]]);
    $beforeCount=(int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn();
    rejectManual(fn()=>$printing->queueOrderItem('',1,PersonalManualPrint::PRINTER,'test',['page_from'=>1,'page_to'=>60]));
    checkManual((int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn()===$beforeCount,'Ambiguous old reprint queued a full pack.');
    $legacyJob=$printing->queueOrderItem('',1,PersonalManualPrint::PRINTER,'test',['page_from'=>1,'page_to'=>16,'copies'=>1,'parity'=>'even','manual_profile'=>true]);
    $legacySettings=$db->query('SELECT print_settings FROM print_jobs WHERE id='.(int)$legacyJob['id'])->fetchColumn();
    checkManual($legacySettings===PersonalManualPrint::settings('even',1,1,8),'Real legacy order request ignored pages 1-16.');
    checkManual((int)$service->active()[0]['sheet_count']===8,'Legacy request did not persist eight replacement sheets.');
    $service->action($legacyJob['session_id'],'cancel',$realEnqueue);
    echo "Personal manual: lock release, worker isolation, phase ordering, replacement ranges, duplicate requests, damage history, automatic finish and preserved completion passed.\n";
} finally {
    foreach(['data_mappings','orders','order_process','print_jobs','personal_manual_replacements','personal_manual_sessions'] as $table)$db->exec('DROP TEMPORARY TABLE IF EXISTS '.$table);
}
