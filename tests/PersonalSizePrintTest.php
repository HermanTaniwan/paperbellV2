<?php
declare(strict_types=1);

define('PAPERBELL_PRINT_WORKER_FUNCTIONS_ONLY',true);
require dirname(__DIR__).'/worker/print-worker.php';
require_once dirname(__DIR__).'/src/PrintService.php';

function checkPersonalSize(bool $ok,string $message):void { if (!$ok) throw new RuntimeException($message); }
$service=(new ReflectionClass(PrintService::class))->newInstanceWithoutConstructor();
$normalize=new ReflectionMethod(PrintService::class,'normalizePrintOptions');
$settingsMethod=new ReflectionMethod(PrintService::class,'productSettings');
foreach (['CAT','BEI'] as $design) {
    foreach (['BUN','YEA','MON','WEE','DAY','BLA','LIN','DOT','GRI'] as $type) {
        $mapping=['sku_id'=>'P'.$design.'XX'.$type.'A6','paper'=>'A6','duplex'=>'N','page_from'=>$type==='BUN'?1:11,'page_to'=>$type==='BUN'?30:11,'copies'=>$type==='BUN'?1:30,'printer'=>PersonalManualPrint::PRINTER];
        $o=$normalize->invoke($service,$mapping,['paper'=>'A6','duplex'=>'duplexlong','parity'=>'odd']);
        checkPersonalSize($o['paper']==='PERSONAL'&&$o['duplex']==='simplex'&&$o['parity']==='all','Stale browser settings overrode Personal dimensions.');
        checkPersonalSize(empty($o['manual_profile'])&&!PersonalManualPrint::matches($mapping),'Simplex journal became a two-stage manual print.');
        $s=$settingsMethod->invoke($service,$mapping,90,['paper'=>'A6']);
        checkPersonalSize($s===($type==='BUN'?'1-30':'11').',simplex,noscale,bin=261,paper=PERSONAL,90x','Range, tray, paper or order quantity changed.');
    }
}
$a5=['sku_id'=>'PCATXXBLAA5','paper'=>'A5','duplex'=>'N','page_from'=>9,'page_to'=>9,'copies'=>20,'printer'=>PersonalManualPrint::PRINTER];
checkPersonalSize($settingsMethod->invoke($service,$a5,20)==='9,simplex,noscale,bin=1,paper=A5,20x','Existing A5 profile changed.');
$file='G:/My Drive/Paperbell/Print/Journal/BUNDLING/Cat A6 BUNDLING.pdf';
$job=['job_type'=>'product','file_path'=>$file];
$old='11,simplex,noscale,bin=7,paper=A6,90x';
$fixed=PersonalSizePrint::jobSettings($job,$old);
checkPersonalSize($fixed==='11,90x,simplex,noscale,bin=261,paper=PERSONAL','Saved ISO A6 job was not corrected.');
checkPersonalSize(PersonalSizePrint::jobSettings($job,$fixed)===$fixed,'Settings correction is not stable.');
checkPersonalSize(PersonalSizePrint::jobSettings(array_replace($job,['job_type'=>'label']),$old)===$old,'Label profile changed.');
checkPersonalSize(PersonalSizePrint::jobSettings(['file_path'=>'Cat A5 BUNDLING.pdf'],$old)===$old,'Other PDF changed.');
$command=personalSizePrintCommand('sumatra.exe',PersonalManualPrint::PRINTER,$fixed,$file);
$args=[];
for($i=0;$i<count($command)-1;$i++) if(str_starts_with($command[$i],'-')) $args[$command[$i]]=$command[$i+1];
checkPersonalSize($args['-Paper']==='Personal'&&$args['-InputBin']==='261'&&$args['-Duplex']==='simplex','Native dimensions/tray/duplex not requested.');
checkPersonalSize($args['-Settings']==='11,90x,simplex,noscale,bin=261','Sumatra could override the native custom paper size.');
checkPersonalSize(epson5790PdfPrintSettings(['job_type'=>'product','printer'=>'EPSON WF-C5790 Custom Color'],$fixed)===$fixed,'Personal went through ISO PDF detection.');
try { personalSizePrintCommand('sumatra.exe','Brother Printer',$fixed,$file); throw new LogicException('Unsupported printer accepted.'); }
catch (RuntimeException $e) { checkPersonalSize(str_contains($e->getMessage(),'WF-C5390'),'Unclear printer error.'); }
echo "Personal journal: 95 x 171 mm native profile, rear tray, simplex, original scale; saved A6 jobs corrected; A5 and manual sessions preserved\n";
