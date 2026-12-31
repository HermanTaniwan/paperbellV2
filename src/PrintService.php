<?php
declare(strict_types=1);

require_once __DIR__.'/CourierPrintPolicy.php';
require_once __DIR__.'/InventoryStock.php';
require_once __DIR__.'/LooseleafMixService.php';
require_once __DIR__.'/PersonalManualPrint.php';
require_once __DIR__.'/PersonalSizePrint.php';

final class PrintService
{
    private const AVAILABLE_FILE_CACHE_TTL = 604800;
    private const MISSING_FILE_CACHE_TTL = 900;

    private ?array $installedCache = null;
    private ?array $settingsCache = null;
    private string $installedCacheFile;
    private string $orderMappingCacheFile;
    private string $fileAvailabilityCacheFile;

    public function __construct(private PDO $db, private string $fallbackLabelPrinter = 'EPSON L3210 Series', private ?HostPathResolver $pathResolver = null)
    {
        $this->pathResolver ??= new HostPathResolver();
        $this->installedCacheFile = dirname(__DIR__) . '/storage/printer-list-cache.json';
        $this->orderMappingCacheFile = dirname(__DIR__) . '/storage/order-mapping-cache.json';
        $this->fileAvailabilityCacheFile = dirname(__DIR__) . '/storage/order-file-availability-cache.json';
    }

    public function installedPrinters(bool $refresh = false): array
    {
        if($this->installedCache!==null&&!$refresh)return $this->installedCache;
        $cached=$this->readInstalledCache();
        if($cached!==null&&!$refresh)
            return $this->installedCache=$cached['printers'];
        if(PHP_OS_FAMILY!=='Windows'){
            $printers=$this->cupsPrinters();
            if($printers===null)return $this->installedCache=$cached['printers']??[];
            $this->writeInstalledCache($printers);
            return $this->installedCache=$printers;
        }
        $script = "\$printers=@(Get-CimInstance Win32_Printer -ErrorAction Stop | Where-Object { -not \$_.WorkOffline -and ([int]\$_.PrinterStatus -notin 6,7) } | Select-Object -ExpandProperty Name); ConvertTo-Json -InputObject \$printers -Compress";
        $command = 'powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -Command ' . escapeshellarg($script);
        $output = shell_exec($command);
        if (!is_string($output) || trim($output) === '')
            return $this->installedCache=$cached['printers']??[];
        $decoded = json_decode(trim($output), true);
        $printers = is_array($decoded) ? $decoded : [$decoded];
        $printers = array_values(array_unique(array_filter(array_map(fn($v)=>trim((string)$v),$printers))));
        natcasesort($printers);
        $printers=array_values($printers);
        $this->writeInstalledCache($printers);
        return $this->installedCache=$printers;
    }

    private function cupsPrinters():?array
    {
        $pipes=[];$process=@proc_open(['lpstat','-e'],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))return null;
        $stdout=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($process)!==0)return null;
        $printers=array_values(array_unique(array_filter(array_map('trim',preg_split('/\R/',trim((string)$stdout))?:[]))));
        natcasesort($printers);return array_values($printers);
    }

    private function readInstalledCache(): ?array
    {
        if(!is_file($this->installedCacheFile))return null;
        $data=json_decode((string)@file_get_contents($this->installedCacheFile),true);
        return is_array($data)&&is_array($data['printers']??null)?$data:null;
    }

    private function writeInstalledCache(array $printers): void
    {
        @file_put_contents($this->installedCacheFile,json_encode(['saved_at'=>time(),'printers'=>$printers],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
    }

    private function orderMappingCache(): array
    {
        if(is_file($this->orderMappingCacheFile)){$cached=json_decode((string)@file_get_contents($this->orderMappingCacheFile),true);if(is_array($cached)&&is_array($cached['by_key']??null))return$cached['by_key'];}
        $mappingByKey=[];$mappingById=[];
        foreach($this->db->query('SELECT * FROM data_mappings')->fetchAll() as $mapping){$mappingById[(string)$mapping['id']]=$mapping;$key=$this->norm((string)$mapping['sku_id']);if($key!=='')$mappingByKey[$key]=$mapping;}
        foreach($this->db->query('SELECT alias_key,mapping_id FROM mapping_aliases')->fetchAll() as $alias){$mapping=$mappingById[(string)$alias['mapping_id']]??null;if($mapping)$mappingByKey[$this->norm((string)$alias['alias_key'])]=$mapping;}
        @file_put_contents($this->orderMappingCacheFile,json_encode(['saved_at'=>time(),'by_key'=>$mappingByKey],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
        return$mappingByKey;
    }

    private function fileAvailabilityCache(): array
    {
        if(!is_file($this->fileAvailabilityCacheFile))return[];$cached=json_decode((string)@file_get_contents($this->fileAvailabilityCacheFile),true);
        if(!is_array($cached)||!is_array($cached['paths']??null))return[];
        $savedAt=(int)($cached['saved_at']??0);$paths=[];
        foreach($cached['paths'] as $path=>$entry){
            if(is_array($entry))$paths[(string)$path]=['available'=>(bool)($entry['available']??false),'checked_at'=>(int)($entry['checked_at']??$savedAt)];
            else $paths[(string)$path]=['available'=>(bool)$entry,'checked_at'=>$savedAt];
        }
        return$paths;
    }

    private function writeFileAvailabilityCache(array $paths): void
    {
        @file_put_contents($this->fileAvailabilityCacheFile,json_encode(['saved_at'=>time(),'paths'=>$paths],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);
    }

    private function checkFileAvailability(array $paths): array
    {
        $paths=array_values(array_unique(array_filter(array_map('strval',$paths))));$results=[];
        if(!$paths)return$results;
        if(PHP_OS_FAMILY!=='Linux'||!is_executable('/usr/bin/test')){foreach($paths as $path)$results[$path]=is_file($path);return$results;}
        foreach(array_chunk($paths,24) as $batch){$processes=[];
            foreach($batch as $path){$process=@proc_open(['/usr/bin/test','-f',$path],[0=>['file','/dev/null','r'],1=>['file','/dev/null','a'],2=>['file','/dev/null','a']],$pipes,null,null,['bypass_shell'=>true]);if(is_resource($process))$processes[$path]=$process;else$results[$path]=is_file($path);}
            foreach($processes as $path=>$process)$results[$path]=proc_close($process)===0;
        }
        return$results;
    }

    public function printerSettings(bool $refreshInstalled = false): array
    {
        if($this->settingsCache!==null&&!$refreshInstalled)return $this->settingsCache;
        $installed=$this->installedPrinters($refreshInstalled);$saved=$this->settingRows();
        $visible=json_decode((string)($saved['visible_printers']??''),true);
        if(!is_array($visible))$visible=$installed;
        $visible=array_values(array_filter($visible,fn($p)=>in_array((string)$p,$installed,true)));
        if(!$visible&&$installed)$visible=$installed;
        $default=trim((string)($saved['default_label_printer']??$this->fallbackLabelPrinter));
        if(!in_array($default,$visible,true))$default=$visible[0]??'';
        $brother=trim((string)($saved['override_brother']??''));
        $l3210=trim((string)($saved['override_l3210']??''));
        if($brother!==''&&!in_array($brother,$visible,true))$brother='';
        if($l3210!==''&&!in_array($l3210,$visible,true))$l3210='';
        return $this->settingsCache=['installed'=>$installed,'visible'=>$visible,'default_label_printer'=>$default,'override_brother'=>$brother,'override_l3210'=>$l3210,'platform'=>PHP_OS_FAMILY==='Windows'?'windows':'cups'];
    }

    public function configuredPrinters(): array { return $this->printerSettings()['visible']; }
    public function defaultLabelPrinter(): string { return $this->printerSettings()['default_label_printer']; }
    public function labelPrinters(): array
    {
        $printers=$this->configuredPrinters();$default=$this->defaultLabelPrinter();
        if($default!==''&&in_array($default,$printers,true)){
            $printers=array_values(array_filter($printers,fn($printer)=>(string)$printer!==$default));
            array_unshift($printers,$default);
        }
        return$printers;
    }

    public function savePrinterSettings(array $input): array
    {
        $installed=$this->installedPrinters();$visible=array_values(array_unique(array_map('strval',is_array($input['visible']??null)?$input['visible']:[])));
        if(!$visible)throw new InvalidArgumentException('Pilih minimal satu printer yang ditampilkan.');
        foreach($visible as $printer)if(!in_array($printer,$installed,true))throw new InvalidArgumentException('Printer tidak terpasang di host: '.$printer);
        $default=trim((string)($input['default_label_printer']??''));$brother=trim((string)($input['override_brother']??''));$l3210=trim((string)($input['override_l3210']??''));
        if($default===''||!in_array($default,$visible,true))throw new InvalidArgumentException('Printer default label harus termasuk printer yang ditampilkan.');
        foreach([$brother,$l3210] as $override)if($override!==''&&!in_array($override,$visible,true))throw new InvalidArgumentException('Printer override harus termasuk printer yang ditampilkan.');
        $values=['visible_printers'=>json_encode($visible,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),'default_label_printer'=>$default,'override_brother'=>$brother,'override_l3210'=>$l3210];
        $stmt=$this->db->prepare('INSERT INTO printer_settings(setting_key,setting_value,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=VALUES(updated_at)');
        $this->db->beginTransaction();try{foreach($values as $key=>$value)$stmt->execute([$key,$value,time()]);$this->db->commit();}catch(Throwable $e){$this->db->rollBack();throw $e;}
        $this->settingsCache=null;
        return $this->printerSettings();
    }

    public function previewOrder(string $orderSn): array
    {
        $stmt=$this->db->prepare("SELECT id,order_sn,item_key,model_sku,item_sku,item_name,model_name,qty,printed,printed_odd,printed_even,status FROM order_process WHERE order_sn=? ORDER BY id");$stmt->execute([$orderSn]);$items=[];
        $installed=$this->configuredPrinters();
        while($line=$stmt->fetch()){try{$mapping=$this->resolveMapping($line);}catch(RuntimeException $error){$items[]=['line'=>$line,'mapping'=>null,'print_options'=>null,'ready'=>false,'reason'=>$error->getMessage(),'file_name'=>'','default_printer'=>'','printer_available'=>false];continue;}if($mapping)$mapping['file_path']=$this->pathResolver->resolve((string)$mapping['file_path']);$defaultPrinter=$mapping?$this->resolveMappedPrinter((string)$mapping['printer']):'';$printOptions=$mapping?$this->normalizePrintOptions($mapping,[]):null;if($printOptions)$printOptions['copies']=max(1,(int)$line['qty'])*(int)$printOptions['copies'];$items[]=['line'=>$line,'mapping'=>$mapping,'print_options'=>$printOptions,'ready'=>$mapping!==null&&is_file($mapping['file_path']),'reason'=>$mapping===null?'Mapping tidak ditemukan':(!is_file($mapping['file_path'])?'File PDF tidak ditemukan':'Siap'),'file_name'=>$mapping?basename((string)$mapping['file_path']):'','default_printer'=>$defaultPrinter,'printer_available'=>$defaultPrinter!==''&&in_array($defaultPrinter,$installed,true)];}
        return $items;
    }

    public function listOrderItems(array $orderSns): array
    {
        $startedAt=microtime(true);$orderSns=array_values(array_unique(array_filter(array_map('strval',$orderSns))));if(!$orderSns)return[];
        $marks=implode(',',array_fill(0,count($orderSns),'?'));
        $stageStartedAt=microtime(true);$stmt=$this->db->prepare("SELECT id,order_sn,item_key,model_sku,item_sku,item_name,model_name,qty,printed,printed_odd,printed_even,printed_at,status FROM order_process WHERE order_sn IN ($marks) ORDER BY order_sn,id");$stmt->execute($orderSns);$lines=$stmt->fetchAll();$lineQueryMs=(int)round((microtime(true)-$stageStartedAt)*1000);
        $stageStartedAt=microtime(true);$mappingByKey=$this->orderMappingCache();$resolved=[];$inventoryCandidates=[];
        foreach($lines as $line){$mapping=$this->specialPdfMapping((string)$line['item_key']);if($mapping===null)foreach($this->lineKeys($line) as $key)if(isset($mappingByKey[$key])){$mapping=$mappingByKey[$key];break;}if($mapping)$mapping['file_path']=$this->pathResolver->resolve((string)$mapping['file_path']);$resolved[]=['line'=>$line,'mapping'=>$mapping];foreach(InventoryStock::candidates($line,$mapping) as $candidate)if(trim($candidate)!=='')$inventoryCandidates[]=trim($candidate);}
        $mappingMs=(int)round((microtime(true)-$stageStartedAt)*1000);
        $stageStartedAt=microtime(true);
        $inventory=[];$inventoryCandidates=array_values(array_unique($inventoryCandidates));
        if($inventoryCandidates){$inventoryMarks=implode(',',array_fill(0,count($inventoryCandidates),'?'));$inventoryStmt=$this->db->prepare("SELECT item_key,qty FROM product_inventory WHERE item_key IN ($inventoryMarks)");$inventoryStmt->execute($inventoryCandidates);foreach($inventoryStmt->fetchAll() as $stock)$inventory[$this->norm((string)$stock['item_key'])]=(int)$stock['qty'];}
        $inventoryMs=(int)round((microtime(true)-$stageStartedAt)*1000);
        $stageStartedAt=microtime(true);
        $activeLineIds=[];
        $active=$this->db->query("SELECT order_process_id FROM print_jobs WHERE job_type='product' AND order_process_id IS NOT NULL AND status IN ('queued','processing','submitted','moving','cancel_requested')");
        foreach($active->fetchAll(PDO::FETCH_COLUMN) as $lineId)$activeLineIds[(int)$lineId]=true;
        $queueMs=(int)round((microtime(true)-$stageStartedAt)*1000);
        // Listing must never stat product PDFs: a Google Drive mount can block
        // even for printed items. Print and PDF-open actions validate the file.
        $stageStartedAt=microtime(true);$printers=$this->configuredPrinters();$result=[];
        $fileCheckMs=(int)round((microtime(true)-$stageStartedAt)*1000);
        foreach($resolved as $entry){$line=$entry['line'];$mapping=$entry['mapping'];if($mapping&&PersonalManualPrint::matches($mapping))$mapping=$this->prepareMapping($mapping);
            $inventoryAmounts=InventoryStock::quantities(InventoryStock::candidates($line,$mapping),$inventory);
            $inventoryQty=$inventoryAmounts['total'];
            $requiredQty=max(1,(int)$line['qty']);
            $path=(string)($mapping['file_path']??'');
            $ready=$path!=='';
            $defaultPrinter=$mapping?$this->resolveMappedPrinter((string)$mapping['printer']):'';$options=$mapping?$this->normalizePrintOptions($mapping,[]):['page_from'=>1,'page_to'=>0,'parity'=>'all','duplex'=>'simplex','paper'=>'DEFAULT','copies'=>1];$options['copies']=$requiredQty*max(1,(int)$options['copies']);$result[(string)$line['order_sn']][]=['id'=>(int)$line['id'],'order_sn'=>$line['order_sn'],'item_name'=>$line['item_name'],'model_name'=>$line['model_name'],'qty'=>(int)$line['qty'],'printed'=>(bool)$line['printed'],'printed_odd'=>(bool)$line['printed_odd'],'printed_even'=>(bool)$line['printed_even'],'printed_at'=>$line['printed_at']!==null?(int)$line['printed_at']:null,'sku_id'=>$mapping['sku_id']??$line['item_key'],'sku_inti'=>$mapping['parent_sku']??$line['item_sku'],'file_name'=>$mapping?basename((string)$mapping['file_path']):'','has_pdf'=>$ready,'print_ready'=>$ready&&!in_array(strtoupper(trim((string)$line['status'])),['CANCELLED','CANCELED'],true),'print_reason'=>in_array(strtoupper(trim((string)$line['status'])),['CANCELLED','CANCELED'],true)?'Order dibatalkan':($mapping===null?'Mapping tidak ditemukan':(!$ready?'File PDF tidak ditemukan':'Siap')),'default_printer'=>$defaultPrinter,'printer_available'=>$defaultPrinter!==''&&in_array($defaultPrinter,$printers,true),'print_options'=>$options,'inventory_ready_qty'=>$inventoryAmounts['ready'],'inventory_unpunched_qty'=>$inventoryAmounts['unpunched'],'inventory_qty'=>$inventoryQty??0,'has_inventory'=>$inventoryQty!==null&&$inventoryQty>=$requiredQty,'queued'=>isset($activeLineIds[(int)$line['id']])];
        }
        error_log('[paperbell-timing] print.list_order_items '.json_encode(['orders'=>count($orderSns),'lines'=>count($lines),'paths_checked'=>0,'line_query_ms'=>$lineQueryMs,'mapping_ms'=>$mappingMs,'inventory_ms'=>$inventoryMs,'queue_ms'=>$queueMs,'file_printer_ms'=>$fileCheckMs,'total_ms'=>(int)round((microtime(true)-$startedAt)*1000)],JSON_UNESCAPED_SLASHES));
        return$result;
    }

    public function productPdf(int $lineId): array
    {
        if($lineId<=0)throw new InvalidArgumentException('ID item tidak valid.');
        $stmt=$this->db->prepare('SELECT id,order_sn,item_key,model_sku,item_sku,item_name,model_name,qty,printed,printed_odd,printed_even,status FROM order_process WHERE id=? LIMIT 1');
        $stmt->execute([$lineId]);$line=$stmt->fetch();
        if(!$line)throw new RuntimeException('Item order tidak ditemukan.');
        $mapping=$this->resolveMapping($line);
        if($mapping)$mapping['file_path']=$this->pathResolver->resolve((string)$mapping['file_path']);
        if(!$mapping)throw new RuntimeException('Mapping tidak ditemukan');
        $path=(string)$mapping['file_path'];
        if(!is_file($path))throw new RuntimeException('File PDF tidak ditemukan');
        return['path'=>$path,'name'=>basename($path)?:'produk.pdf'];
    }

    public function queueOrder(string $orderSn,string $user,array $printerOverrides=[],array $optionOverrides=[]): array
    {
        CourierPrintPolicy::assertOrderAllowed($this->db,$orderSn);
        $items=$this->previewOrder($orderSn);if(!$items)throw new RuntimeException('Order tidak ditemukan.');$queued=[];$blocked=[];$installed=$this->configuredPrinters();
        foreach($items as $item){$line=$item['line'];if((int)$line['printed']===1)continue;if(in_array(strtoupper(trim((string)$line['status'])),['CANCELLED','CANCELED'],true)){$blocked[]=['id'=>$line['id'],'reason'=>'Order dibatalkan'];continue;}if(!$item['ready']){$blocked[]=['id'=>$line['id'],'reason'=>$item['reason']];continue;}$m=$item['mapping'];$printer=trim((string)($printerOverrides[(string)$line['id']]??$item['default_printer']));if($printer===''||!in_array($printer,$installed,true)){$blocked[]=['id'=>$line['id'],'reason'=>'Printer tidak tersedia: '.($printer?:'(kosong)')];continue;}try{if(PersonalManualPrint::matches($m)){$manual=$this->queueOrderItem($orderSn,(int)$line['id'],$printer,$user);$queued[]=$manual['id'];continue;}$requested=is_array($optionOverrides[(string)$line['id']]??null)?$optionOverrides[(string)$line['id']]:[];$options=$this->normalizePrintOptions($m,array_replace($item['print_options']??[],$requested));$m['printer']=$printer;$copies=(int)$options['copies'];$settings=$this->productSettings($m,$copies,$options);$queued[]=$this->insertJob('product',$orderSn,(int)$line['id'],$m['file_path'],$printer,$settings,$copies,$user);}catch(RuntimeException|InvalidArgumentException $e){$blocked[]=['id'=>$line['id'],'reason'=>$e->getMessage()];}}
        return ['queued'=>$queued,'blocked'=>$blocked];
    }

    public function queueOrderItem(string $orderSn,int $lineId,string $printer,string $user,array $requestedOptions=[]): array
    {
        $stmt=$this->db->prepare('SELECT id,order_sn,item_key,model_sku,item_sku,item_name,model_name,qty,printed,printed_odd,printed_even,status FROM order_process WHERE id=? AND order_sn=? LIMIT 1');$stmt->execute([$lineId,$orderSn]);$line=$stmt->fetch();
        if(!$line)throw new RuntimeException('Item tidak ditemukan pada order ini.');
        if(in_array(strtoupper(trim((string)$line['status'])),['CANCELLED','CANCELED'],true))throw new RuntimeException('Item pada order yang dibatalkan tidak dapat dicetak.');
        CourierPrintPolicy::assertOrderAllowed($this->db,$orderSn);
        $mapping=$this->resolveMapping($line);if(!$mapping)throw new RuntimeException('Mapping tidak ditemukan');
        $mapping['file_path']=$this->pathResolver->resolve((string)$mapping['file_path']);if(!is_file($mapping['file_path']))throw new RuntimeException('File PDF tidak ditemukan');
        $defaultPrinter=$this->resolveMappedPrinter((string)$mapping['printer']);$printer=trim($printer!==''?$printer:$defaultPrinter);
        if($printer===''||!in_array($printer,$this->configuredPrinters(),true))throw new RuntimeException('Printer tidak tersedia atau dinonaktifkan: '.($printer?:'(kosong)'));
        $mapping['printer']=$printer;$defaults=$this->normalizePrintOptions($mapping,[]);$defaults['copies']=max(1,(int)$line['qty'])*(int)$defaults['copies'];$options=$this->normalizePrintOptions($mapping,array_replace($defaults,$requestedOptions));$copies=(int)$options['copies'];
        if (PersonalManualPrint::matches($mapping)) {
            $replacement=PersonalManualPrint::orderReplacement($requestedOptions,(bool)$line['printed']);
            return $this->startPersonalManual('product',$orderSn,$lineId,(string)$mapping['file_path'],$printer,$copies,$user,$replacement);
        }
        $id=$this->insertJob('product',$orderSn,$lineId,(string)$mapping['file_path'],$printer,$this->productSettings($mapping,$copies,$options),$copies,$user);
        return ['ok'=>true,'id'=>$id,'copies'=>$copies,'printer'=>$printer,'options'=>$options];
    }

    public function queueLabel(string $orderSn,string $printer,string $user): int
    {
        CourierPrintPolicy::assertOrderAllowed($this->db,$orderSn);
        $stmt=$this->db->prepare('SELECT pdf_path FROM order_resi WHERE order_sn=?');$stmt->execute([$orderSn]);$path=(string)($stmt->fetchColumn()?:'');if($path===''||!is_file($path))throw new RuntimeException('PDF label belum tersedia.');
        if(trim($printer)==='')$printer=$this->defaultLabelPrinter();
        if(!in_array($printer,$this->configuredPrinters(),true))throw new RuntimeException('Printer tidak tersedia atau dinonaktifkan di konfigurasi: '.$printer);
        return $this->insertJob('label',$orderSn,null,$path,$printer,$this->labelSettings($printer),1,$user);
    }

    public function queueFile(string $type,string $file,string $printer,string $user,array $input=[]): array
    {
        if(!in_array($type,['manual','random'],true))throw new InvalidArgumentException('Jenis PDF manual tidak valid.');if(!is_file($file)||strtolower(pathinfo($file,PATHINFO_EXTENSION))!=='pdf')throw new RuntimeException('File PDF tidak ditemukan.');
        if($printer===''||!in_array($printer,$this->configuredPrinters(),true))throw new RuntimeException('Printer tidak tersedia atau dinonaktifkan.');$mapping=['page_from'=>1,'page_to'=>0,'copies'=>1,'duplex'=>'simplex','paper'=>'DEFAULT','printer'=>$printer];$options=$this->normalizePrintOptions($mapping,$input);$settings=$this->productSettings($mapping,(int)$options['copies'],$options);$id=$this->insertJob($type,'',null,$file,$printer,$settings,(int)$options['copies'],$user);return['ok'=>true,'id'=>$id,'options'=>$options];
    }

    public function queuePaperbell(string $printer, string $paper, int $copies, string $user, string $page = '3'): array
    {
        if (!in_array($paper, ['A5','B5'], true)) throw new InvalidArgumentException('Pilih ukuran A5 atau B5.');
        if ($copies < 1 || $copies > 999) throw new InvalidArgumentException('Jumlah lembar harus 1 sampai 999.');
        if (!in_array($page, ['2','3','calendar'], true)) throw new InvalidArgumentException('Pilih Kartu Paperbell, Kartu Isi Pack, atau Kalender 2027.');
        if (!in_array($printer, $this->configuredPrinters(), true)) throw new InvalidArgumentException('Pilih printer yang tersedia.');
        $file = '';
        $filename = $page === 'calendar'
            ? 'Calendar 2027.pdf'
            : 'Paperbell '.$paper.'.pdf';
        foreach (['M:/My Drive/Paperbell', 'G:/My Drive/Paperbell'] as $directory) {
            $candidate = $directory.'/'.$filename;
            if (is_file($candidate)) { $file = $candidate; break; }
        }
        if ($file === '') throw new RuntimeException($filename.' tidak ditemukan di folder My Drive/Paperbell.');
        $printPage = $page === 'calendar' ? ($paper === 'A5' ? '1' : '2') : $page;
        if ($page === 'calendar') {
            $file = $this->prepareCalendarPdf($file, $paper);
            $printPage = '1';
        }
        $settings = $printPage.',simplex,noscale,paper='.$paper.',bin=7,quality=normal';
        if ($copies > 1) $settings .= ','.$copies.'x';
        $id = $this->insertJob('manual', '', null, $file, $printer, $settings, $copies, $user);
        return ['ok'=>true, 'id'=>$id];
    }

    private function prepareCalendarPdf(string $source, string $paper): string
    {
        $root = dirname(__DIR__);
        $config = require $root.'/config.php';
        $directory = $root.'/storage/print-labels/prepared';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Folder PDF kalender siap cetak tidak dapat dibuat.');
        }
        $output = $directory.'/calendar-'.$paper.'-'.bin2hex(random_bytes(12)).'.pdf';
        $pipes = [];
        try {
            $process = proc_open([$config['printing']['python'], $root.'/tools/prepare_calendar_pdf.py', $source, $output, $paper], [1=>['pipe','w'], 2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
            if (!is_resource($process)) throw new RuntimeException('Proses PDF kalender tidak dapat dijalankan.');
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($process) !== 0 || !is_file($output) || filesize($output) === 0) {
                throw new RuntimeException('Gagal menyiapkan kalender '.$paper.': '.trim($stderr ?: $stdout));
            }
            return $output;
        } catch (Throwable $error) {
            if (is_file($output)) unlink($output);
            throw $error;
        }
    }

    public function mappingPdfChoices(string $query): array
    {
        $query=trim($query);$params=[];$where="file_path<>''";
        if($query!==''){$like='%'.$query.'%';$where.=' AND (sku_id LIKE ? OR parent_sku LIKE ? OR product_name LIKE ? OR variation_name LIKE ? OR search_alias LIKE ? OR file_path LIKE ?)';$params=array_fill(0,6,$like);}
        $stmt=$this->db->prepare("SELECT * FROM data_mappings WHERE {$where} ORDER BY product_name,variation_name LIMIT 100");$stmt->execute($params);$items=[];$printers=$this->configuredPrinters();
        while($mapping=$stmt->fetch()){
            if(PersonalManualPrint::matches($mapping))$mapping=$this->prepareMapping($mapping);
            $path=$this->pathResolver->resolve((string)$mapping['file_path']);if(!is_file($path)||strtolower(pathinfo($path,PATHINFO_EXTENSION))!=='pdf')continue;
            $printer=$this->resolveMappedPrinter((string)$mapping['printer']);$options=$this->normalizePrintOptions($mapping,[]);
            $items[]=['id'=>(int)$mapping['id'],'sku_id'=>(string)$mapping['sku_id'],'parent_sku'=>(string)$mapping['parent_sku'],'product_name'=>(string)$mapping['product_name'],'variation_name'=>(string)$mapping['variation_name'],'file_name'=>basename($path),'default_printer'=>$printer,'printer_available'=>$printer!==''&&in_array($printer,$printers,true),'settings'=>$options];
            if(count($items)>=30)break;
        }
        return $items;
    }

    public function queueMappingFile(int $mappingId,string $printer,string $user,array $input=[],string $jobType='manual',string $reference=''): array
    {
        if(!in_array($jobType,['manual','stock'],true))throw new InvalidArgumentException('Jenis job mapping tidak valid.');
        if($mappingId<=0)throw new InvalidArgumentException('Pilih PDF dari Data Mapping terlebih dahulu.');$stmt=$this->db->prepare('SELECT * FROM data_mappings WHERE id=?');$stmt->execute([$mappingId]);$mapping=$stmt->fetch();
        if(!$mapping)throw new RuntimeException('Data Mapping tidak ditemukan. Silakan pilih ulang setelah sinkronisasi.');
        if(PersonalManualPrint::matches($mapping)&&$jobType==='stock')throw new InvalidArgumentException('Personal memakai 30 lembar dan sesi manual. Cetak melalui Order atau PDF dari Data Mapping.');
        $mapping=$this->prepareMapping($mapping);$file=$this->pathResolver->resolve((string)$mapping['file_path']);if(!is_file($file)||strtolower(pathinfo($file,PATHINFO_EXTENSION))!=='pdf')throw new RuntimeException('File PDF pada Data Mapping tidak ditemukan.');
        $printer=trim($printer!==''?$printer:$this->resolveMappedPrinter((string)$mapping['printer']));if($printer===''||!in_array($printer,$this->configuredPrinters(),true))throw new RuntimeException('Printer tidak tersedia atau dinonaktifkan.');
        $mapping['printer']=$printer;$options=$this->normalizePrintOptions($mapping,$input);$copies=(int)$options['copies'];
        if (PersonalManualPrint::matches($mapping)) return $this->startPersonalManual($jobType,$reference,null,$file,$printer,$copies,$user);
        $id=$this->insertJob($jobType,$reference,null,$file,$printer,$this->productSettings($mapping,$copies,$options),$copies,$user);
        return['ok'=>true,'id'=>$id,'copies'=>$copies,'printer'=>$printer,'options'=>$options];
    }

    private function startPersonalManual(string $type,string $sn,?int $lineId,string $file,string $printer,int $copies,string $user,?array $replacement=null): array
    {
        $session=new PersonalManualPrint($this->db);
        return $session->start(['job_type'=>$type,'order_sn'=>$sn,'order_process_id'=>$lineId,'file_path'=>$file,'printer'=>$printer,'copies'=>$copies,'created_by'=>$user],$this->personalEnqueue(),$replacement);
    }

    private function personalEnqueue(): Closure
    {
        return fn(array $job,string $settings):int => $this->insertJob($job['job_type'],$job['order_sn'],$job['order_process_id'] !== null ? (int)$job['order_process_id'] : null,$job['file_path'],$job['printer'],$settings,(int)$job['copies'],$job['created_by']);
    }

    public function personalManualAction(int $id,string $action,array $input=[],string $user=''): array
    {
        return (new PersonalManualPrint($this->db))->action($id,$action,$this->personalEnqueue(),$input,$user);
    }

    private function insertJob(string $type,string $sn,?int $lineId,string $file,string $printer,string $settings,int $copies,string $user): int
    {
        $lockName='paperbell:print:'.sha1(implode('|',[$type,$sn,(string)($lineId??0),$file]));
        $lock=$this->db->prepare('SELECT GET_LOCK(?,5)');$lock->execute([$lockName]);
        if((int)$lock->fetchColumn()!==1)throw new RuntimeException('Permintaan cetak sedang diproses. Tunggu sebentar lalu muat ulang antrean.');
        try{
            $phaseFilter=str_contains($settings,PersonalManualPrint::MARKER)?' AND print_settings=?':'';
            $dup=$this->db->prepare("SELECT id FROM print_jobs WHERE job_type=? AND order_sn=? AND COALESCE(order_process_id,0)=COALESCE(?,0) AND file_path=?{$phaseFilter} AND status IN ('queued','processing','submitted','moving','cancel_requested') ORDER BY id DESC LIMIT 1");$dup->execute($phaseFilter!==''?[$type,$sn,$lineId,$file,$settings]:[$type,$sn,$lineId,$file]);$id=$dup->fetchColumn();if($id!==false)return(int)$id;
            $stmt=$this->db->prepare("INSERT INTO print_jobs(job_type,order_sn,order_process_id,file_path,printer,print_settings,copies,status,message,error,created_by,created_at) VALUES(?,?,?,?,?,?,?,'queued','Menunggu worker printer','',?,?)");$stmt->execute([$type,$sn,$lineId,$file,$printer,$settings,$copies,$user,time()]);return(int)$this->db->lastInsertId();
        }finally{
            $release=$this->db->prepare('SELECT RELEASE_LOCK(?)');$release->execute([$lockName]);
        }
    }

    private function resolveMapping(array $line): ?array
    {
        if($special=$this->specialPdfMapping((string)($line['item_key']??'')))return$special;
        $keys=$this->lineKeys($line);
        $exact=$this->db->prepare("SELECT * FROM data_mappings WHERE LOWER(REPLACE(sku_id,' ',''))=? LIMIT 1");foreach($keys as $key){$exact->execute([$key]);if($m=$exact->fetch())return $this->prepareMapping($m);}
        $stmt=$this->db->prepare('SELECT m.* FROM mapping_aliases a JOIN data_mappings m ON m.id=a.mapping_id WHERE a.alias_key=? LIMIT 1');foreach($keys as $key){$stmt->execute([$key]);if($m=$stmt->fetch())return $this->prepareMapping($m);}return null;
    }

    public function prepareMapping(array $mapping): array
    {
        if(PersonalManualPrint::matches($mapping)) return array_replace($mapping,['file_path'=>dirname(__DIR__).'/storage/product-pdfs/'.strtoupper(trim((string)$mapping['sku_id'])).'-ready.pdf','printer'=>PersonalManualPrint::PRINTER,'copies'=>1,'page_from'=>1,'page_to'=>60,'paper'=>'PERSONAL','duplex'=>'simplex']);
        if(!LooseleafMixService::isMix($mapping))return $mapping;
        $config=require dirname(__DIR__).'/config.php';
        return (new LooseleafMixService($this->db,dirname(__DIR__),$config['printing']['python'],$this->pathResolver))->prepare($mapping);
    }

    private function specialPdfMapping(string $itemKey): ?array
    {
        if(!preg_match('/^RANDOMPDF:(\d+)(?::(A5|B5))?$/i',trim($itemKey),$match))return null;$stmt=$this->db->prepare("SELECT id,file_path FROM manual_pdfs WHERE id=? AND source_type='random'");$stmt->execute([(int)$match[1]]);$document=$stmt->fetch();if(!$document)return null;
        return['id'=>0,'sku_id'=>$itemKey,'parent_sku'=>'','file_path'=>(string)$document['file_path'],'printer'=>'','page_from'=>1,'page_to'=>0,'copies'=>1,'duplex'=>'simplex','paper'=>strtoupper((string)($match[2]??'DEFAULT'))];
    }

    private function norm(string $value): string{return strtolower(str_replace(' ','',trim($value)));}
    private function lineKeys(array $line): array{return array_values(array_unique(array_filter([$this->norm((string)$line['item_key']),$this->norm((string)$line['model_sku'].(string)$line['item_sku']),$this->norm((string)$line['item_sku'].(string)$line['model_sku']),$this->norm((string)$line['model_sku']),$this->norm((string)$line['item_sku'])])));}

    private function settingRows(): array
    {
        $rows=[];foreach($this->db->query('SELECT setting_key,setting_value FROM printer_settings')->fetchAll() as $row)$rows[(string)$row['setting_key']]=$row['setting_value'];return $rows;
    }

    public function resolveMappedPrinter(string $printer): string
    {
        $settings=$this->printerSettings();$name=trim($printer);
        if(stripos($name,'brother')!==false&&$settings['override_brother']!=='')return $settings['override_brother'];
        if(stripos($name,'l3210')!==false&&$settings['override_l3210']!=='')return $settings['override_l3210'];
        return $name;
    }

    private function normalizePrintOptions(array $mapping,array $input): array
    {
        if (PersonalManualPrint::matches($mapping)) return ['page_from'=>1,'page_to'=>60,'copies'=>(int)($input['copies']??$mapping['copies']??1),'parity'=>'even','duplex'=>'simplex','paper'=>'PERSONAL','manual_profile'=>true];
        if (PersonalSizePrint::matches($mapping)) {
            $mapping['paper']='PERSONAL';
            $input=array_replace($input,['paper'=>'PERSONAL','duplex'=>'simplex','parity'=>'all']);
        }
        $from=(int)($input['page_from']??$mapping['page_from']??1);$to=(int)($input['page_to']??$mapping['page_to']??0);$copies=(int)($input['copies']??$mapping['copies']??1);
        $parity=strtolower(trim((string)($input['parity']??'all')));$duplex=strtolower(trim((string)($input['duplex']??$this->mappingDuplex((string)($mapping['duplex']??'')))));$paper=strtoupper(trim((string)($input['paper']??$mapping['paper']??'DEFAULT')));if($paper===''||$paper==='AUTO')$paper='DEFAULT';
        if ($paper==='PERSONAL') $duplex='simplex';
        if($from<1)throw new InvalidArgumentException('Halaman awal minimal 1.');if($to<0||($to>0&&$to<$from))throw new InvalidArgumentException('Halaman akhir harus kosong/0 atau tidak kurang dari halaman awal.');if($copies<1)throw new InvalidArgumentException('Copies minimal 1.');
        if(!in_array($parity,['all','odd','even'],true))throw new InvalidArgumentException('Pilihan halaman tidak valid.');if(!in_array($duplex,['simplex','duplexlong','duplexshort'],true))throw new InvalidArgumentException('Mode duplex tidak valid.');if(!in_array($paper,['DEFAULT','A4','A5','A6','B5','PERSONAL'],true))throw new InvalidArgumentException('Ukuran kertas tidak valid.');if($parity!=='all')$duplex='simplex';
        return ['page_from'=>$from,'page_to'=>$to,'parity'=>$parity,'duplex'=>$duplex,'paper'=>$paper,'copies'=>$copies];
    }

    private function productSettings(array $mapping,int $copies,array $options=[]): string
    {
        $o=$this->normalizePrintOptions($mapping,$options);$from=$o['page_from'];$to=$o['page_to'];$range=$to<=0?"{$from}-":($to===$from?(string)$from:"{$from}-{$to}");$parts=[$range];if($o['parity']!=='all')$parts[]=$o['parity'];$parts[]=$o['duplex'];$printer=strtoupper((string)$mapping['printer']);
        if ($o['paper']==='PERSONAL') {
            if (!str_contains($printer,'5390')) throw new InvalidArgumentException('Personal 95 x 171 mm memakai printer WF-C5390 dan tray atas.');
            return implode(',',[...$parts,'noscale','bin=261','paper=PERSONAL', $copies.'x']);
        }
        // Sumatra 3.6 replaces the driver's preset with the PDF's standard paper
        // size unless an explicit paper name is supplied. The Brother cover
        // queue needs its borderless paper name and scaling to the expanded area.
        $borderless=str_contains($printer,'COVER BINDER A4 BORDERLESS')&&in_array($o['paper'],['DEFAULT','A4'],true);
        $parts[]=$borderless?'fit':'noscale';
        if($borderless)$parts[]='paper=A4 (Borderless) (210 x 297 mm)';
        // Brother products follow the driver's paper source, as in the desktop app.
        if(!str_contains($printer,'BROTHER')&&str_contains($printer,'WF'))$parts[]=$o['paper']==='B5'?'bin=261':($o['paper']==='A5'?'bin=1':'bin=7');
        if(!$borderless&&in_array($o['paper'],['A4','A5','A6'],true))$parts[]='paper='.$o['paper'];elseif($o['paper']==='B5')$parts[]=str_contains($printer,'BROTHER')?'paper=B5':'paperkind=13';if($copies>1)$parts[]="{$copies}x";return implode(',',$parts);
    }

    private function labelSettings(string $printer): string
    {
        $parts=['1-','simplex','noscale'];
        if(stripos($printer,'Brother DCP')!==false)$parts[]='bin=258';
        elseif(stripos($printer,'WF')!==false)$parts[]='bin=261';
        return implode(',',$parts);
    }

    private function mappingDuplex(string $value): string
    {
        $value=strtolower(trim($value));
        if(in_array($value,['n','no','none','0','-','simplex'],true)||$value==='')return 'simplex';
        if(in_array($value,['l','long'],true)||str_contains($value,'longedge')||str_contains($value,'duplexlong'))return 'duplexlong';
        if(in_array($value,['s','short'],true)||str_contains($value,'shortedge')||str_contains($value,'duplexshort'))return 'duplexshort';
        if(str_contains($value,'duplex')||str_contains($value,'double'))return 'duplexlong';
        return 'simplex';
    }
}
