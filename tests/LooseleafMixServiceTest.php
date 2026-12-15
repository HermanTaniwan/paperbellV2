<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/src/PrintService.php';
require_once dirname(__DIR__).'/src/HostPathResolver.php';

function mixCheck(bool $condition,string $message): void { if(!$condition)throw new RuntimeException($message); }
function mixRows(string $code='TEST'): array
{
    $rows=[];
    foreach(['DOT','GRI','LIN','BLA'] as $index=>$type){
        $rows[]=['id'=>$index+1,'sku_id'=>'L'.$code.'A'.$type.'A5','product_name'=>'Test looseleaf','variation_name'=>'Desain A,A5 '.['Dot','Grid','Garis','Polos'][$index].' (20 Lubang)',
            'group_name'=>'L','product_code'=>$code,'variant_1'=>'A','variant_2'=>$type,'duplex'=>'L','paper'=>'A5',
            'page_from'=>$index*2+1,'page_to'=>$index*2+2,'copies'=>20,'file_path'=>'source.pdf','printer'=>'Test printer',
            'parent_sku'=>'SHARED','variation'=>'','search_product'=>'Test','search_variant'=>$type,'search_alias'=>'Test'];
    }
    return $rows;
}

$rows=mixRows();$plan=LooseleafMixService::plan($rows);$entry=$plan['items']['LTESTAMIXA5'];
mixCheck(count($entry['components'])===4&&$entry['mapping']['page_to']===40,'Four types must produce twenty duplex sheets');
mixCheck($entry['mapping']['copies']===1&&$entry['mapping']['parent_sku']==='','Mix is one full pack with no shared parent alias');
$holes=array_map(static fn($r)=>array_replace($r,['sku_id'=>$r['sku_id'].'H6','variation_name'=>str_replace('20 Lubang','6 Lubang',$r['variation_name'])]),$rows);
$h20=array_map(static fn($r)=>array_replace($r,['sku_id'=>$r['sku_id'].'H20']),$rows);
$b5=array_map(static fn($r)=>array_replace($r,['sku_id'=>str_replace('A5','B5',$r['sku_id']),'paper'=>'B5','variation_name'=>str_replace(['A5','20 Lubang'],['B5','26 Lubang'],$r['variation_name'])]),$rows);
mixCheck(count(LooseleafMixService::plan([...$rows,...$holes,...$h20,...$b5])['items'])===4,'Hole options and paper sizes must stay separate');
mixCheck(count(LooseleafMixService::plan([$rows[2],$rows[3]])['items']['LTESTAMIXA5']['components'])===2,'Two-type products must contain ten sheets');
foreach(['printer'=>'Different printer','duplex'=>'N','page_to'=>20] as $field=>$value){
    $bad=$rows;$bad[0][$field]=$value;
    mixCheck(!LooseleafMixService::plan($bad)['items'],'Unsafe component settings must block Mix: '.$field);
}
mixCheck(!LooseleafMixService::plan([$rows[0]])['items'],'Single-type products must be skipped');
mixCheck(!LooseleafMixService::plan([...$rows,$rows[0]])['items'],'Duplicate types must be skipped');
$planner=$rows;foreach($planner as &$row)$row['group_name']='U';unset($row);
mixCheck(!LooseleafMixService::plan($planner)['items'],'Planner products must not be included');
$legacy=mixRows('FL2');foreach($legacy as &$row){$row['group_name']='';$row['sku_id']=substr($row['sku_id'],1);$row['product_name']='FLOWER Part 2';}unset($row);
mixCheck(isset(LooseleafMixService::plan($legacy)['items']['LFL2AMIXA5']),'Legacy Flower Part 2 source rows must be grouped without editing their IDs');

// Exercise the real PDF builder and queue service against an isolated, in-memory DB.
$root=dirname(__DIR__);$config=require $root.'/config.php';
$directory=sys_get_temp_dir().'/paperbell-mix-'.bin2hex(random_bytes(6));mkdir($directory);
$source=$directory.'/source.pdf';$created=[];$code='TEST'.strtoupper(bin2hex(random_bytes(5)));
$sku='L'.$code.'AMIXA5';
$makeFixture=static function(int $offset)use($config,$source): void {
    $script="from pypdf import PdfWriter; import sys; w=PdfWriter(); [w.add_blank_page(width=100+i+int(sys.argv[2]),height=500) for i in range(8)]; w.write(sys.argv[1])";
    $process=proc_open([$config['printing']['python'],'-c',$script,$source,(string)$offset],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if(!is_resource($process))throw new RuntimeException('Cannot generate PDF fixture');
    $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    mixCheck(proc_close($process)===0,'PDF fixture failed: '.$stderr.$stdout);
};
try{
    $makeFixture(0);
    $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->sqliteCreateFunction('GET_LOCK',static fn()=>1);$db->sqliteCreateFunction('RELEASE_LOCK',static fn()=>1);
    // Match MySQL's comparison coercion for the production COALESCE duplicate guard.
    $db->sqliteCreateFunction('COALESCE',static fn($value,$fallback)=>(string)($value??$fallback),2);
    $db->exec('CREATE TABLE data_mappings(id INTEGER PRIMARY KEY,sku_id TEXT,product_name TEXT,variation_name TEXT,group_name TEXT,product_code TEXT,variant_1 TEXT,variant_2 TEXT,duplex TEXT,paper TEXT,page_from INTEGER,page_to INTEGER,copies INTEGER,file_path TEXT,printer TEXT,parent_sku TEXT,variation TEXT,search_product TEXT,search_variant TEXT,search_alias TEXT)');
    $db->exec('CREATE TABLE mapping_aliases(alias_key TEXT,mapping_id INTEGER)');
    $db->exec('CREATE TABLE orders(order_sn TEXT,raw_json TEXT)');
    $db->exec("INSERT INTO orders VALUES('TEST-ORDER','{}')");
    $db->exec('CREATE TABLE order_process(id INTEGER,order_sn TEXT,item_key TEXT,model_sku TEXT,item_sku TEXT,item_name TEXT,model_name TEXT,qty INTEGER,printed INTEGER,printed_odd INTEGER,printed_even INTEGER,status TEXT)');
    $db->exec("CREATE TABLE print_jobs(id INTEGER PRIMARY KEY,job_type TEXT,order_sn TEXT,order_process_id INTEGER,file_path TEXT,printer TEXT,print_settings TEXT,copies INTEGER,status TEXT,message TEXT,error TEXT,created_by TEXT,created_at INTEGER)");
    $rows=mixRows($code);foreach($rows as &$row)$row['file_path']=$source;unset($row);
    foreach($rows as $row){$names=implode(',',array_keys($row));$marks=implode(',',array_fill(0,count($row),'?'));$db->prepare("INSERT INTO data_mappings({$names}) VALUES({$marks})")->execute(array_values($row));}
    $service=new LooseleafMixService($db,$root,$config['printing']['python'],new HostPathResolver());
    $mapping=$service->build($service->catalog()['items'][$sku]);$created[]=$mapping['file_path'];
    $mapping['id']=5;
    $names=implode(',',array_keys($mapping));$marks=implode(',',array_fill(0,count($mapping),'?'));$db->prepare("INSERT INTO data_mappings({$names}) VALUES({$marks})")->execute(array_values($mapping));
    $db->prepare("INSERT INTO order_process VALUES(1,'TEST-ORDER',?,'','','Test','Mix',2,0,0,0,'PROCESSED')")->execute([$sku]);
    $printing=new PrintService($db);
    (new ReflectionProperty(PrintService::class,'settingsCache'))->setValue($printing,['visible'=>['Test printer'],'override_brother'=>'','override_l3210'=>'']);
    $queued=$printing->queueOrderItem('TEST-ORDER',1,'','tester');
    $job=$db->query('SELECT * FROM print_jobs')->fetch();
    mixCheck((int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn()===1,'Mix must produce exactly one job');
    mixCheck($queued['copies']===2&&$job['print_settings']==='1-40,duplexlong,noscale,paper=A5,2x','Qty two must print two full Mix packs');
    $printing->queueOrderItem('TEST-ORDER',1,'','tester');
    mixCheck((int)$db->query('SELECT COUNT(*) FROM print_jobs')->fetchColumn()===1,'Repeated clicks must not duplicate active jobs');
    $mtime=filemtime($mapping['file_path']);$cached=$service->prepare($mapping);
    mixCheck($cached['file_path']===$mapping['file_path']&&filemtime($cached['file_path'])===$mtime,'Unchanged sources must reuse the cached PDF');
    $spacedSource=$directory.'/source .pdf';rename($source,$spacedSource);
    try{
        mixCheck($service->prepare($mapping)['file_path']===$mapping['file_path'],'A unique legacy filename with space before .pdf must resolve');
        $ambiguousSource=$directory.'/source  .pdf';copy($spacedSource,$ambiguousSource);
        try{
            try{$service->prepare($mapping);throw new LogicException('Ambiguous filename accepted');}
            catch(RuntimeException $error){mixCheck(str_contains($error->getMessage(),'PDF sumber tidak ditemukan'),'Ambiguous filenames must block printing');}
        }finally{unlink($ambiguousSource);}
    }
    finally{rename($spacedSource,$source);}
    $makeFixture(10);
    $changed=$service->prepare($mapping);$created[]=$changed['file_path'];
    mixCheck($changed['file_path']!==$mapping['file_path']&&is_file($mapping['file_path']),'Source changes must rebuild without replacing queued PDFs');
    unlink($source);
    try{$service->prepare($mapping);throw new LogicException('Missing source accepted');}catch(RuntimeException $error){mixCheck(str_contains($error->getMessage(),'PDF sumber tidak ditemukan'),'Missing sources must block printing');}
    echo "Looseleaf Mix grouping, PDF cache, source changes and single-job quantity tests passed\n";
}finally{
    foreach($created as $file)if(is_file($file))unlink($file);
    $lock=$root.'/storage/bundles/looseleaf-mix/'.$sku.'.lock';if(is_file($lock))unlink($lock);
    if(is_file($source))unlink($source);rmdir($directory);
}
