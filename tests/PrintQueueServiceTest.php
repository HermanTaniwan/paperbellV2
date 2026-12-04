<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/PrintQueueService.php';

$service=(new ReflectionClass(PrintQueueService::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod(PrintQueueService::class,'cupsPrintingRequests');
$requests=$method->invoke($service,implode("\n",[
    'printer EPSON_WF_C5390_Series now printing EPSON_WF_C5390_Series-68. enabled since Sun 06 Sep 2026 09:20:00 PM WIB',
    'printer Label_Printer is idle. enabled since Sun 06 Sep 2026 09:10:00 PM WIB',
    'printer Backup is now printing Backup-7 enabled since Sun 06 Sep 2026 09:22:00 PM WIB',
]));

assert($requests === [
    'EPSON_WF_C5390_Series-68'=>true,
    'Backup-7'=>true,
]);

$progressMethod=new ReflectionMethod(PrintQueueService::class,'cupsPageProgress');
$progress=$progressMethod->invoke($service,implode("\n",[
    'EPSON_WF_C5390_Series-119 www-data 3325952 Mon Sep 7 05:10:57 2026',
    '    Status: cfFilterGhostscript: Processing page 10...',
    '    Alerts: job-printing',
    'EPSON_WF_C5390_Series-120 www-data 3325952 Mon Sep 7 05:10:58 2026',
    '    Alerts: none',
]));
assert($progress === ['EPSON_WF_C5390_Series-119'=>10]);

$deviceUriMethod=new ReflectionMethod(PrintQueueService::class,'cupsDirectPrinterUri');
$deviceUri=$deviceUriMethod->invoke($service,'EPSON_WF_C5390_Series',implode("\n",[
    'device for EPSON_WF-C5390: ipp://192.168.1.6/ipp/print',
    'device for EPSON_WF_C5390_Series: implicitclass://EPSON_WF_C5390_Series/',
]));
assert($deviceUri === 'ipp://192.168.1.6/ipp/print');

$ippProgressMethod=new ReflectionMethod(PrintQueueService::class,'cupsDeviceImpressionsRows');
$ippProgress=$ippProgressMethod->invoke($service,implode("\n",[
    'job-id,job-state,job-impressions-completed,job-media-sheets-completed',
    '63,processing,10,',
    '120,pending,0,0',
]));
assert($ippProgress === 10);

$printerStateMethod=new ReflectionMethod(PrintQueueService::class,'cupsPrinterStateRows');
$printerState=$printerStateMethod->invoke($service,implode("\n",[
    'printer-state,printer-state-reasons,printer-state-message',
    '5,media-empty,Load paper in Tray 1',
]));
assert($printerState === [
    'printer-state'=>'5',
    'printer-state-reasons'=>'media-empty',
    'printer-state-message'=>'Load paper in Tray 1',
]);

$printerUriMethod=new ReflectionMethod(PrintQueueService::class,'cupsLocalPrinterUri');
assert($printerUriMethod->invoke($service,'EPSON WF-C5390') === 'ipp://localhost:631/printers/EPSON%20WF-C5390');

$resumablePrinterMethod=new ReflectionMethod(PrintQueueService::class,'resumablePrinter');
$pausedPrinter=['name'=>'EPSON_WF-C5390','active'=>false,'error_type'=>'paused'];
assert($resumablePrinterMethod->invoke($service,[$pausedPrinter],'EPSON_WF-C5390') === $pausedPrinter);
assert($resumablePrinterMethod->invoke($service,[$pausedPrinter],'Printer_Lain') === null);

$completedMethod=new ReflectionMethod(PrintQueueService::class,'completedSubmittedJobIds');
$completed=$completedMethod->invoke($service,[
    ['id'=>101,'printer'=>'EPSON_WF_C5390_Series','spooler_job_id'=>68],
    ['id'=>102,'printer'=>'EPSON_WF_C5390_Series','spooler_job_id'=>69],
    ['id'=>103,'printer'=>'Legacy','spooler_job_id'=>null,'submitted_at'=>time()-601],
    ['id'=>104,'printer'=>'Unknown','spooler_job_id'=>null,'submitted_at'=>time()],
],[
    ['printer'=>'EPSON_WF_C5390_Series','job_id'=>68],
]);
assert($completed === [102,103]);

$windowsJobs=[
    ['id'=>201,'printer'=>'Epson','spooler_job_id'=>null,'submitted_at'=>time()-90,'job_type'=>'product','file_path'=>'G:/Print/finished.pdf'],
    ['id'=>202,'printer'=>'Epson','spooler_job_id'=>null,'submitted_at'=>time()-900,'job_type'=>'product','file_path'=>'G:/Print/live.pdf'],
    ['id'=>203,'printer'=>'Idle','spooler_job_id'=>null,'submitted_at'=>time()-90],
    ['id'=>204,'printer'=>'Idle','spooler_job_id'=>null,'submitted_at'=>time()],
];
$spooler=[['printer'=>'Epson','job_id'=>11,'document'=>'G:\\Print\\live.pdf','status'=>'Printing']];
assert($completedMethod->invoke($service,$windowsJobs,$spooler,true)===[201,203]);
$spooler[0]['document']='Unknown title';
assert($completedMethod->invoke($service,$windowsJobs,$spooler,true)===[203]);
assert($completedMethod->invoke($service,$windowsJobs,[],false)===[202]);

$windowsStatus=new ReflectionMethod(PrintQueueService::class,'windowsPrinterStatus');
// Epson can report PrinterStatus=Other while the Windows error bit is set.
$error=$windowsStatus->invoke($service,['status_code'=>1,'extended_status'=>9,'error_state'=>1,'printer_state'=>2]);
assert($error[4]==='printer_error' && $error[5]==='Printer error');
assert($windowsStatus->invoke($service,['status_code'=>3,'printer_state'=>2])[4]==='printer_error');
assert($windowsStatus->invoke($service,['status_code'=>1,'extended_status'=>9])[4]==='printer_error');
assert($windowsStatus->invoke($service,['status_code'=>3,'printer_state'=>0])[4]==='');
assert($windowsStatus->invoke($service,['status_code'=>4,'printer_state'=>1024])[5]==='Sedang mencetak');
// A specific fault must take precedence over the generic error flag.
assert($windowsStatus->invoke($service,['printer_state'=>2|8])[4]==='paper_jam');
assert($windowsStatus->invoke($service,['printer_state'=>2|16])[4]==='out_of_paper');
assert($windowsStatus->invoke($service,['printer_state'=>2,'error_state'=>7])[5]==='Pintu printer terbuka');

echo "Print queue service tests passed\n";
