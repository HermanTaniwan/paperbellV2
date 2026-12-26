<?php
declare(strict_types=1);

require_once __DIR__.'/CourierPrintPolicy.php';
require_once __DIR__.'/PrinterUsageService.php';
require_once __DIR__.'/PersonalManualPrint.php';

final class PrintQueueService
{
    private string $spoolerCacheFile;
    private string $cupsProgressTest;
    private string $cupsPrinterStateTest;
    private ?PrinterUsageService $usage = null;

    public function usage(): PrinterUsageService
    {
        return $this->usage ??= new PrinterUsageService($this->db);
    }

    public function __construct(private PDO $db)
    {
        $root=dirname(__DIR__);
        $this->spoolerCacheFile=$root.'/storage/printer-spooler-cache.json';
        $this->cupsProgressTest=$root.'/tools/cups-job-progress.test';
        $this->cupsPrinterStateTest=$root.'/tools/cups-printer-state.test';
        $this->ensureIncidentTable();
        new PersonalManualPrint($this->db);
    }

    public function overview():array
    {
        $this->usage();
        $spooler=$this->spoolerState();
        $this->reconcileSubmittedJobs($spooler);
        $this->reconcileCancelledRequests();
        $select="SELECT id,job_type,order_sn,order_process_id,original_name,item_name,model_name,status,message,error,printer,print_settings,copies,attempts,created_by,created_at,started_at,completed_at,submitted_at,spooler_job_id FROM (SELECT p.*,m.original_name,o.item_name,o.model_name FROM print_jobs p LEFT JOIN manual_pdfs m ON p.job_type IN ('manual','random') AND p.file_path=m.file_path LEFT JOIN order_process o ON o.id=p.order_process_id) x";
        $activeStatuses="'queued','processing','submitted','moving','cancel_requested'";
        $jobs=$this->db->query("{$select} WHERE status IN ({$activeStatuses}) ORDER BY id DESC")->fetchAll();
        $failed=$this->db->query("{$select} WHERE status='failed' ORDER BY id DESC LIMIT 10")->fetchAll();
        $jobs=array_merge($jobs,$failed);usort($jobs,fn(array $a,array $b):int=>(int)$b['id']<=>(int)$a['id']);
        foreach($jobs as &$row){$row['createdText']=date('d M Y H:i',(int)$row['created_at']);}
        unset($row);
        $appJobsBySpooler=[];
        foreach($jobs as $job){
            $spoolerJobId=(int)($job['spooler_job_id']??0);
            if($spoolerJobId>0&&(string)$job['status']==='submitted')$appJobsBySpooler[(string)$job['printer'].'|'.$spoolerJobId]=[
                'print_job_id'=>(int)$job['id'],
                'order_sn'=>(string)($job['order_sn']??''),
                'item_name'=>(string)($job['item_name']??''),
                'model_name'=>(string)($job['model_name']??''),
            ];
        }
        foreach($spooler['jobs'] as &$spoolerJob){
            $key=(string)($spoolerJob['printer']??'').'|'.(int)($spoolerJob['job_id']??0);
            $spoolerJob=array_merge($spoolerJob,$appJobsBySpooler[$key]??['print_job_id'=>null]);
        }
        unset($spoolerJob);
        $heartbeat=(int)($this->meta('print_worker_heartbeat')?:0);
        $worker=['heartbeat'=>$heartbeat,'online'=>$heartbeat>time()-30,'text'=>$heartbeat?date('d M Y H:i:s',$heartbeat):'Belum pernah aktif'];
        $this->monitor($jobs,$spooler,$worker);
        $incidents=$this->activeIncidents();
        $unacknowledged=count(array_filter($incidents,fn(array $row):bool=>(int)$row['acknowledged_at']===0));
        return[
            'items'=>$jobs,
            'manualSessions'=>(new PersonalManualPrint($this->db))->active(),
            'personalReplacementHistory'=>(new PersonalManualPrint($this->db))->replacementHistory(),
            'spooler'=>$spooler['jobs'],
            'printers'=>$spooler['printers'],
            'spoolerAvailable'=>$spooler['available'],
            'worker'=>$worker,
            'incidents'=>$incidents,
            'incidentCount'=>$unacknowledged,
            'printerUsage'=>$this->usage()->summary(),
        ];
    }

    public function liveProgress():array
    {
        if(PHP_OS_FAMILY==='Windows')return['available'=>false,'jobs'=>[]];
        try{
            $printing=array_keys($this->cupsPrintingRequests($this->cupsCommand(['lpstat','-p','-d'])));if(!$printing)return['available'=>true,'jobs'=>[]];
            $devices=$this->cupsCommand(['lpstat','-v']);$jobs=[];$uriProgress=[];
            foreach($printing as $requestId){
                if(!preg_match('/^(.*)-(\d+)$/',$requestId,$match))continue;$printer=(string)$match[1];$uri=$this->cupsDirectPrinterUri($printer,$devices);if($uri==='')continue;
                if(!array_key_exists($uri,$uriProgress))$uriProgress[$uri]=$this->cupsDeviceImpressions($uri);
                $jobs[]=['printer'=>$printer,'job_id'=>(int)$match[2],'impressions_completed'=>$uriProgress[$uri]];
            }
            return['available'=>true,'jobs'=>$jobs];
        }catch(Throwable){return['available'=>false,'jobs'=>[]];}
    }

    public function appAction(int $id,string $action):array
    {
        $stmt=$this->db->prepare('SELECT status,printer,spooler_job_id,job_type,order_sn,print_settings FROM print_jobs WHERE id=?');$stmt->execute([$id]);$job=$stmt->fetch();$status=(string)($job['status']??'');if($status==='')throw new RuntimeException('Job cetak tidak ditemukan.');
        if($action==='cancel'){if(!in_array($status,['queued','processing'],true))throw new RuntimeException('Job ini tidak dapat dibatalkan.');$next=$status==='queued'?'cancelled':'cancel_requested';$stmt=$this->db->prepare("UPDATE print_jobs SET status=?,message='Dibatalkan pengguna',completed_at=? WHERE id=?");$stmt->execute([$next,time(),$id]);}
        elseif($action==='retry'){
            if(str_contains((string)$job['print_settings'],PersonalManualPrint::MARKER)){
                $session=(new PersonalManualPrint($this->db))->active();$valid=false;
                foreach($session as $s)if((int)($s['odd_job_id']?:$s['even_job_id'])===$id)$valid=true;
                if(!$valid)throw new RuntimeException('Fase sesi ini sudah ditutup atau dilanjutkan. Jangan cetak ulang fase lama.');
            }
            CourierPrintPolicy::assertJobAllowed($this->db,$job);
            if(!in_array($status,['failed','cancelled','cancel_requested','submitted'],true))throw new RuntimeException('Hanya job gagal, dibatalkan, atau sudah dikirim yang dapat diulang.');
            if($status==='submitted'&&(int)($job['spooler_job_id']??0)>0){$state=$this->spoolerState();foreach($state['jobs'] as $spoolerJob)if((string)($spoolerJob['printer']??'')===(string)$job['printer']&&(int)($spoolerJob['job_id']??0)===(int)$job['spooler_job_id'])throw new RuntimeException('Job lama masih ada di spooler. Batalkan job spooler terlebih dahulu agar tidak tercetak dobel.');}
            $stmt=$this->db->prepare("UPDATE print_jobs SET status='queued',message='Menunggu worker printer',error='',started_at=NULL,completed_at=NULL,submitted_at=NULL,spooler_job_id=NULL WHERE id=?");$stmt->execute([$id]);
            $resolve=$this->db->prepare("UPDATE printer_incidents SET status='resolved',active_key=NULL,resolved_at=?,healthy_count=2 WHERE print_job_id=? AND status IN ('pending','active')");$resolve->execute([time(),$id]);
        }
        elseif($action==='delete'){if(str_contains((string)$job['print_settings'],PersonalManualPrint::MARKER))throw new RuntimeException('Riwayat fase manual dipertahankan bersama sesinya.');if(in_array($status,['queued','processing','submitted','moving','cancel_requested'],true))throw new RuntimeException('Job aktif tidak dapat dihapus.');$stmt=$this->db->prepare('DELETE FROM print_jobs WHERE id=?');$stmt->execute([$id]);}
        else throw new InvalidArgumentException('Aksi job tidak valid.');return['ok'=>true];
    }

    public function acknowledgeIncident(int $id,string $user):array
    {
        if($id<=0)throw new InvalidArgumentException('Insiden printer tidak valid.');
        $stmt=$this->db->prepare("UPDATE printer_incidents SET acknowledged_at=?,acknowledged_by=? WHERE id=? AND status='active'");
        $stmt->execute([time(),mb_substr($user,0,100),$id]);
        if($stmt->rowCount()===0)throw new RuntimeException('Insiden aktif tidak ditemukan.');
        return['ok'=>true];
    }

    public function clearCompleted():int{$stmt=$this->db->prepare("DELETE FROM print_jobs WHERE status='completed' AND id NOT IN (SELECT COALESCE(even_job_id,0) FROM personal_manual_sessions WHERE status NOT IN ('completed','cancelled')) AND id NOT IN (SELECT COALESCE(odd_job_id,0) FROM personal_manual_sessions WHERE status NOT IN ('completed','cancelled'))");$stmt->execute();return$stmt->rowCount();}

    public function spoolerAction(string $printer,int $jobId,string $action):array
    {
        if(PHP_OS_FAMILY!=='Windows'){
            if($printer===''||$jobId<=0)throw new InvalidArgumentException('Printer dan ID spooler wajib diisi.');
            $request=$printer.'-'.$jobId;
            $command=match($action){'pause'=>['lp','-i',$request,'-H','hold'],'resume'=>['lp','-i',$request,'-H','resume'],'cancel'=>['cancel',$request],default=>throw new InvalidArgumentException('Aksi spooler tidak valid.')};
            $this->cupsCommand($command);if($action==='cancel')$this->markSpoolerJobCancelled($printer,$jobId);@unlink($this->spoolerCacheFile);return['ok'=>true];
        }
        if($printer===''||$jobId<=0)throw new InvalidArgumentException('Printer dan ID spooler wajib diisi.');$verb=match($action){'pause'=>'Suspend-PrintJob','resume'=>'Resume-PrintJob','cancel'=>'Remove-PrintJob',default=>throw new InvalidArgumentException('Aksi spooler tidak valid.')};
        $p64=base64_encode(mb_convert_encoding($printer,'UTF-16LE','UTF-8'));
        $script="\$p=[Text.Encoding]::Unicode.GetString([Convert]::FromBase64String('{$p64}')); ";
        $script.=$action==='cancel'
            ? "Remove-PrintJob -PrinterName \$p -ID {$jobId} -ErrorAction Stop"
            : "Get-PrintJob -PrinterName \$p -ID {$jobId} | {$verb} -ErrorAction Stop";
        $this->powershell($script);if($action==='cancel')$this->markSpoolerJobCancelled($printer,$jobId);@unlink($this->spoolerCacheFile);return['ok'=>true];
    }

    public function enablePrinter(string $printer):array
    {
        $printer=trim($printer);if($printer==='')throw new InvalidArgumentException('Nama printer wajib diisi.');
        $state=$this->spoolerState();if(!(bool)($state['available']??false))throw new RuntimeException('Status spooler tidak tersedia. Coba lagi beberapa saat.');
        $current=$this->resumablePrinter($state['printers']??[],$printer);
        if($current===null)throw new RuntimeException('Printer tidak ditemukan pada konfigurasi Paperbell.');
        if((bool)($current['active']??false))return['ok'=>true,'printer'=>$printer,'already_active'=>true];
        if((string)($current['error_type']??'')!=='paused')throw new RuntimeException('Printer tidak sedang dijeda. Periksa masalah fisik atau koneksi printer terlebih dahulu.');
        if(PHP_OS_FAMILY!=='Windows')$this->cupsCommand(['/usr/bin/sudo','-n','/usr/sbin/cupsenable',$printer]);
        else{
            $p64=base64_encode(mb_convert_encoding($printer,'UTF-16LE','UTF-8'));
            $this->powershell("\$p=[Text.Encoding]::Unicode.GetString([Convert]::FromBase64String('{$p64}')); Resume-Printer -Name \$p -ErrorAction Stop");
        }
        @unlink($this->spoolerCacheFile);$updated=$this->spoolerState();$result=$this->resumablePrinter($updated['printers']??[],$printer);
        if($result===null||!(bool)($result['active']??false))throw new RuntimeException('Antrean sudah dicoba diaktifkan, tetapi printer belum kembali siap. Periksa kondisi printer lalu coba lagi.');
        return['ok'=>true,'printer'=>$printer,'already_active'=>false];
    }

    private function resumablePrinter(array $printers,string $name):?array
    {
        foreach($printers as $printer)if(is_array($printer)&&(string)($printer['name']??'')===$name)return$printer;
        return null;
    }

    private function reconcileSubmittedJobs(array $spooler):void
    {
        if(!(bool)($spooler['available']??false))return;
        $submitted=$this->db->query("SELECT id,printer,spooler_job_id,submitted_at,file_path,job_type FROM print_jobs WHERE status='submitted'")->fetchAll();
        $complete=$this->db->prepare("UPDATE print_jobs SET status='completed',message=?,completed_at=? WHERE id=? AND status='submitted'");$now=time();
        $message=PHP_OS_FAMILY==='Windows'?'Selesai diproses antrean Windows':'Selesai diproses CUPS';
        $usage=$this->usage();
        foreach($this->completedSubmittedJobIds($submitted,$spooler['jobs']??[]) as $id) {
            $usage->locked(function () use ($id,$complete,$message,$now,$usage): void {
                $find=$this->db->prepare("SELECT * FROM print_jobs WHERE id=? AND status='submitted' FOR UPDATE");
                $find->execute([$id]);$job=$find->fetch();
                if (!$job) return;
                $usage->recordCompleted($job);
                $complete->execute([$message,$now,$id]);
            });
        }
    }

    private function completedSubmittedJobIds(array $submitted,array $spoolerJobs,?bool $windows=null):array
    {
        $windows??=PHP_OS_FAMILY==='Windows';
        $active=[];$byPrinter=[];
        foreach($spoolerJobs as $job){
            $printer=(string)($job['printer']??'');
            $active[$printer.'|'.(int)($job['job_id']??0)]=true;
            $byPrinter[$printer][]=$job;
        }
        $completed=[];$now=time();
        foreach($submitted as $job){
            $printer=(string)$job['printer'];$spoolerJobId=(int)($job['spooler_job_id']??0);
            if($spoolerJobId>0){
                if(!isset($active[$printer.'|'.$spoolerJobId]))$completed[]=(int)$job['id'];
                continue;
            }
            $submittedAt=(int)($job['submitted_at']??0);
            if($submittedAt<=0)continue;
            if(!$windows){if($submittedAt<$now-600)$completed[]=(int)$job['id'];continue;}
            // Give submission a grace period; never finish a live Windows job
            // merely because ten minutes passed without a spooler ID.
            if($submittedAt>$now-30)continue;
            $printerJobs=$byPrinter[$printer]??[];
            if(!$printerJobs){$completed[]=(int)$job['id'];continue;}
            if(!in_array($job['job_type']??'',['product','manual','random'],true))continue;
            $path=strtolower(str_replace('\\','/',(string)($job['file_path']??'')));
            if(!preg_match('~^(?:[a-z]:/|//)~',$path))continue;
            $absent=true;
            foreach($printerJobs as $printerJob){
                $document=strtolower(str_replace('\\','/',(string)($printerJob['document']??'')));
                // Unknown document titles cannot prove that this PDF finished.
                if(!preg_match('~^(?:[a-z]:/|//)~',$document)||$document===$path){$absent=false;break;}
            }
            if($absent)$completed[]=(int)$job['id'];
        }
        return$completed;
    }

    private function markSpoolerJobCancelled(string $printer,int $jobId):void
    {
        $stmt=$this->db->prepare("UPDATE print_jobs SET status='cancelled',message='Dibatalkan dari antrean printer',completed_at=? WHERE printer=? AND spooler_job_id=? AND status='submitted'");
        $stmt->execute([time(),$printer,$jobId]);
    }

    private function reconcileCancelledRequests():void
    {
        $stmt=$this->db->prepare("UPDATE print_jobs SET status='cancelled',message='Pembatalan selesai',completed_at=? WHERE status='cancel_requested' AND completed_at IS NOT NULL AND completed_at<?");
        $now=time();$stmt->execute([$now,$now-600]);
    }

    public function moveSpoolerJob(string $printer,int $jobId,string $targetPrinter):array
    {
        if((stripos($printer,'5390')!==false||stripos($targetPrinter,'5390')!==false)&&(new PersonalManualPrint($this->db))->active())throw new RuntimeException('WF-C5390 sedang dipakai sesi manual. Selesaikan sesi sebelum memindahkan job.');
        if($printer===''||$jobId<=0||$targetPrinter==='')throw new InvalidArgumentException('Printer asal, printer tujuan, dan ID spooler wajib diisi.');
        if($printer===$targetPrinter)throw new InvalidArgumentException('Pilih printer tujuan yang berbeda.');

        $state=$this->spoolerState();$sourceJob=null;$target=null;
        foreach($state['jobs'] as $row)if((string)($row['printer']??'')===$printer&&(int)($row['job_id']??0)===$jobId){$sourceJob=$row;break;}
        foreach($state['printers'] as $row)if((string)($row['name']??'')===$targetPrinter){$target=$row;break;}
        if(!$sourceJob)throw new RuntimeException('Job sudah tidak ada di spooler. Muat ulang antrean.');
        if(!$target)throw new RuntimeException('Printer tujuan tidak tersedia pada konfigurasi Paperbell.');
        if(!(bool)($target['active']??false))throw new RuntimeException('Printer tujuan sedang bermasalah atau offline. Pilih printer yang aktif.');

        $find=$this->db->prepare("SELECT id,file_path,status FROM print_jobs WHERE printer=? AND spooler_job_id=? AND status='submitted' ORDER BY id DESC LIMIT 1");
        $find->execute([$printer,$jobId]);$appJob=$find->fetch();
        if(!$appJob)throw new RuntimeException('File sumber job spooler ini tidak ditemukan di antrean Paperbell, jadi tidak aman untuk dikirim ulang.');
        if(!is_file((string)$appJob['file_path']))throw new RuntimeException('File PDF sumber sudah tidak tersedia.');

        $appJobId=(int)$appJob['id'];
        $claim=$this->db->prepare("UPDATE print_jobs SET status='moving',message='Memindahkan ke printer lain' WHERE id=? AND status='submitted' AND printer=? AND spooler_job_id=?");
        $claim->execute([$appJobId,$printer,$jobId]);
        if($claim->rowCount()!==1)throw new RuntimeException('Job sedang diperbarui oleh proses lain. Muat ulang antrean.');

        try{$this->spoolerAction($printer,$jobId,'cancel');}
        catch(Throwable $e){
            $restore=$this->db->prepare("UPDATE print_jobs SET status='submitted',message='Diserahkan ke spooler' WHERE id=? AND status='moving'");$restore->execute([$appJobId]);
            throw $e;
        }

        try{
            $queue=$this->db->prepare("UPDATE print_jobs SET printer=?,status='queued',message='Menunggu worker printer (dipindahkan)',error='',started_at=NULL,completed_at=NULL,submitted_at=NULL,spooler_job_id=NULL WHERE id=? AND status='moving'");
            $queue->execute([$targetPrinter,$appJobId]);
            if($queue->rowCount()!==1)throw new RuntimeException('Status job berubah saat dipindahkan.');
            $resolve=$this->db->prepare("UPDATE printer_incidents SET status='resolved',active_key=NULL,resolved_at=?,healthy_count=2 WHERE print_job_id=? AND status IN ('pending','active')");$resolve->execute([time(),$appJobId]);
        }catch(Throwable $e){
            $fail=$this->db->prepare("UPDATE print_jobs SET status='failed',printer=?,message='Gagal mengantrekan ulang setelah spooler lama dibatalkan',error=?,completed_at=? WHERE id=?");
            $fail->execute([$targetPrinter,$e->getMessage(),time(),$appJobId]);
            throw new RuntimeException('Job lama sudah dibatalkan, tetapi gagal masuk antrean printer tujuan. Gunakan Coba lagi pada job aplikasi.',0,$e);
        }
        return['ok'=>true,'print_job_id'=>$appJobId,'printer'=>$targetPrinter];
    }

    private function ensureIncidentTable():void
    {
        $this->db->exec("CREATE TABLE IF NOT EXISTS printer_incidents (id BIGINT AUTO_INCREMENT PRIMARY KEY,incident_key CHAR(64) NOT NULL,active_key CHAR(64) NULL,incident_type VARCHAR(50) NOT NULL,severity VARCHAR(20) NOT NULL DEFAULT 'error',printer VARCHAR(255) NOT NULL DEFAULT '',print_job_id BIGINT NULL,spooler_job_id INT NULL,title VARCHAR(255) NOT NULL,technical_message TEXT NOT NULL,guidance TEXT NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'pending',observed_count INT NOT NULL DEFAULT 1,healthy_count INT NOT NULL DEFAULT 0,acknowledged_at BIGINT NULL,acknowledged_by VARCHAR(100) NOT NULL DEFAULT '',host_notified_at BIGINT NULL,first_seen_at BIGINT NOT NULL,last_seen_at BIGINT NOT NULL,resolved_at BIGINT NULL,UNIQUE KEY uq_printer_incident_active(active_key),INDEX ix_printer_incidents_status(status,last_seen_at),INDEX ix_printer_incidents_job(print_job_id)) ENGINE=InnoDB");
        $this->db->exec('ALTER TABLE print_jobs ADD COLUMN IF NOT EXISTS submitted_at BIGINT NULL AFTER completed_at');
        $this->db->exec('ALTER TABLE print_jobs ADD COLUMN IF NOT EXISTS spooler_job_id INT NULL AFTER submitted_at');
    }

    private function activeIncidents():array
    {
        $rows=$this->db->query("SELECT i.*,p.order_sn,p.original_name FROM printer_incidents i LEFT JOIN (SELECT j.*,m.original_name FROM print_jobs j LEFT JOIN manual_pdfs m ON j.job_type IN ('manual','random') AND j.file_path=m.file_path) p ON p.id=i.print_job_id WHERE i.status='active' AND i.acknowledged_at IS NULL ORDER BY i.last_seen_at DESC,i.id DESC")->fetchAll();
        foreach($rows as &$row){
            $row['createdText']=date('d M Y H:i:s',(int)$row['first_seen_at']);
            $row['acknowledged_at']=(int)($row['acknowledged_at']??0);
            $row['print_job_id']=$row['print_job_id']===null?null:(int)$row['print_job_id'];
            $row['spooler_job_id']=$row['spooler_job_id']===null?null:(int)$row['spooler_job_id'];
        }
        unset($row);return$rows;
    }

    private function monitor(array $jobs,array $spooler,array $worker):void
    {
        $signals=[];
        foreach($jobs as $job)if((string)$job['status']==='failed'){
            $message=trim((string)$job['error'])?:'Worker printer melaporkan kegagalan tanpa detail.';
            $type=str_contains(strtolower($message),'sumatra')?'sumatra_failed':(str_contains(strtolower($message),'file pdf')?'file_missing':'job_failed');
            $guidance=$type==='file_missing'?'Pastikan file PDF masih ada dan storage dapat dibaca, lalu klik Coba lagi.':($type==='sumatra_failed'?'Periksa path SumatraPDF dan printer tujuan, lalu klik Coba lagi.':'Periksa pesan teknis, koneksi printer, dan antrean host sebelum mencoba lagi.');
            $signals[]=$this->signal($type,(string)$job['printer'],(int)$job['id'],null,'Job cetak gagal',$message,$guidance);
        }
        if(!$worker['online'])$signals[]=$this->signal('worker_offline','',null,null,'Print worker tidak aktif','Heartbeat terakhir: '.$worker['text'],'Paperbell mencoba mengaktifkan worker otomatis setiap 1 menit. Jika pesan ini tetap muncul, periksa task Paperbell Auto Start serta MariaDB.','critical',90);

        if($spooler['available']){
            foreach($spooler['printers'] as $printer){
                $type=(string)($printer['error_type']??'');if($type==='')continue;
                // Printer yang sengaja dimatikan/offline bukan insiden operasional.
                // Statusnya tetap terlihat di panel, tetapi tidak memicu notifikasi.
                if($type==='printer_offline')continue;
                $guidance=match($type){
                    'paper_jam'=>'Buka jalur kertas, keluarkan kertas yang tersangkut, lalu tutup kembali printer.',
                    'out_of_paper'=>'Isi tray kertas yang sesuai dan pastikan paper guide terpasang rapat.',
                    'paused'=>'Buka antrean Windows dan nonaktifkan Pause Printing.',
                    'printer_connection'=>'Minta operator mematikan lalu menyalakan kembali printer, pastikan printer tersambung ke jaringan, kemudian klik Coba lagi.',
                    default=>'Periksa panel printer, koneksi, driver Windows, dan antrean cetak.',
                };
                $signals[]=$this->signal($type,(string)$printer['name'],null,null,'Printer '.$printer['status'],(string)$printer['diagnostic'],$guidance);
            }
            foreach($spooler['jobs'] as $job){
                $mask=(int)($job['status_mask']??0);$age=(int)($job['age_seconds']??0);$printing=($mask&16)!==0;$progressing=(bool)($job['progress_observed']??false);$type='';$title='';$guidance='';$activationDelay=0;
                if(($mask&64)!==0){$type='spooler_paper_out';$title='Spooler kehabisan kertas';$guidance='Isi tray printer, lalu resume job dari antrean Windows.';}
                elseif(($mask&(32|512|1024))!==0){$type='spooler_error';$title='Job Windows memerlukan tindakan';$guidance='Periksa printer dan detail antrean Windows; cancel job bila perlu sebelum retry.';}
                elseif(($mask&2)!==0&&!($printing&&$progressing)){
                    $type='spooler_error';$title=$printing?'Job Windows tetap error saat mencetak':'Job Windows memerlukan tindakan';$guidance='Periksa printer dan detail antrean Windows; cancel job bila perlu sebelum retry.';
                    // Driver Windows kadang mengirim "Error | Printing" sesaat walau job
                    // tetap bergerak. Tahan alarmnya agar gangguan singkat tidak menjadi toast.
                    if($printing)$activationDelay=90;
                }
                elseif($age>120&&!$printing){$type='spooler_stalled';$title='Job Windows tidak bergerak';$guidance='Periksa antrean Windows dan printer tujuan; pause/resume atau cancel sebelum retry.';}
                if($type!==''){$appJobId=null;foreach($jobs as $appJob)if((string)($appJob['printer']??'')===(string)($job['printer']??'')&&(int)($appJob['spooler_job_id']??0)===(int)($job['job_id']??0)){$appJobId=(int)$appJob['id'];break;}$pageProgress=(int)($job['total_pages']??0)>0?' · halaman '.(int)($job['pages_printed']??0).'/'.(int)$job['total_pages']:'';$signals[]=$this->signal($type,(string)($job['printer']??''),$appJobId,(int)($job['job_id']??0),$title,(string)($job['status']??'Status spooler tidak normal').' ('.$age.' detik)'.$pageProgress,$guidance,'error',$activationDelay);}
            }
        }
        $seen=[];foreach($signals as $signal){$seen[$signal['key']]=true;$this->observe($signal);}
        $this->healMissing(array_keys($seen),$spooler['available']);
    }

    private function signal(string $type,string $printer,?int $printJobId,?int $spoolerJobId,string $title,string $message,string $guidance,string $severity='error',int $activationDelaySeconds=0):array
    {
        $identity=implode('|',[$type,mb_strtolower(trim($printer)),(string)($printJobId??0),(string)($spoolerJobId??0)]);
        return['key'=>hash('sha256',$identity),'type'=>$type,'printer'=>$printer,'print_job_id'=>$printJobId,'spooler_job_id'=>$spoolerJobId,'title'=>$title,'message'=>mb_substr($message,0,4000),'guidance'=>mb_substr($guidance,0,2000),'severity'=>$severity,'activation_delay_seconds'=>max(0,$activationDelaySeconds)];
    }

    private function observe(array $signal):void
    {
        $now=time();$find=$this->db->prepare("SELECT id,status,observed_count,first_seen_at FROM printer_incidents WHERE active_key=? LIMIT 1");$find->execute([$signal['key']]);$row=$find->fetch();
        if(!$row){$insert=$this->db->prepare("INSERT INTO printer_incidents(incident_key,active_key,incident_type,severity,printer,print_job_id,spooler_job_id,title,technical_message,guidance,status,observed_count,first_seen_at,last_seen_at) VALUES(?,?,?,?,?,?,?,?,?,?,'pending',1,?,?)");$insert->execute([$signal['key'],$signal['key'],$signal['type'],$signal['severity'],$signal['printer'],$signal['print_job_id'],$signal['spooler_job_id'],$signal['title'],$signal['message'],$signal['guidance'],$now,$now]);return;}
        $count=(int)$row['observed_count']+1;$delay=(int)($signal['activation_delay_seconds']??0);$confirmed=$count>=2&&$now-(int)$row['first_seen_at']>=$delay;$status=(string)$row['status']==='pending'&&$confirmed?'active':(string)$row['status'];
        $update=$this->db->prepare('UPDATE printer_incidents SET status=?,observed_count=?,healthy_count=0,last_seen_at=?,technical_message=?,guidance=? WHERE id=?');$update->execute([$status,$count,$now,$signal['message'],$signal['guidance'],$row['id']]);
    }

    private function healMissing(array $seen,bool $spoolerAvailable):void
    {
        $rows=$this->db->query("SELECT id,incident_key,incident_type,healthy_count FROM printer_incidents WHERE status IN ('pending','active')")->fetchAll();$now=time();$seenMap=array_flip($seen);
        foreach($rows as $row){
            if(isset($seenMap[(string)$row['incident_key']]))continue;
            $type=(string)$row['incident_type'];if(!$spoolerAvailable&&(str_starts_with($type,'spooler_')||in_array($type,['paper_jam','out_of_paper','paused','printer_offline','printer_error'],true)))continue;
            $healthy=(int)$row['healthy_count']+1;if($healthy>=2){$stmt=$this->db->prepare("UPDATE printer_incidents SET status='resolved',active_key=NULL,healthy_count=?,resolved_at=? WHERE id=?");$stmt->execute([$healthy,$now,$row['id']]);}else{$stmt=$this->db->prepare('UPDATE printer_incidents SET healthy_count=? WHERE id=?');$stmt->execute([$healthy,$row['id']]);}
        }
    }

    private function spoolerState():array
    {
        $cached=$this->readSpoolerCache();
        if($cached!==null&&(int)($cached['saved_at']??0)>=time()-15)return $cached['data']+['available'=>true];
        if(PHP_OS_FAMILY!=='Windows')return $this->cupsSpoolerState($cached);
        $script="\$now=Get-Date; \$jobs=@(Get-CimInstance Win32_PrintJob -ErrorAction Stop | ForEach-Object { \$parts=\$_.Name -split ', '; \$submitted=try{if(\$_.TimeSubmitted -is [datetime]){\$_.TimeSubmitted}else{[Management.ManagementDateTimeConverter]::ToDateTime(\$_.TimeSubmitted)}}catch{\$now}; \$jobStatus=if(\$_.JobStatus){\$_.JobStatus}else{\$_.Status}; [pscustomobject]@{printer=(\$parts[0]);job_id=([int](\$parts[-1]));document=\$_.Document;status=([string]\$jobStatus);status_mask=([int]\$_.StatusMask);size=([int64]\$_.Size);pages_printed=([int]\$_.PagesPrinted);total_pages=([int]\$_.TotalPages);age_seconds=([int][Math]::Max(0,(\$now-\$submitted).TotalSeconds))} }); \$printers=@(Get-CimInstance Win32_Printer -ErrorAction Stop | ForEach-Object { [pscustomobject]@{name=\$_.Name;status_code=([int]\$_.PrinterStatus);extended_status=([int]\$_.ExtendedPrinterStatus);error_state=([int]\$_.DetectedErrorState);printer_state=([int]\$_.PrinterState);work_offline=([bool]\$_.WorkOffline);is_default=([bool]\$_.Default);port=\$_.PortName} }); [pscustomobject]@{jobs=\$jobs;printers=\$printers} | ConvertTo-Json -Depth 4 -Compress";
        try{
            $raw=$this->powershell($script);$data=json_decode(trim($raw),true);if(!is_array($data))throw new RuntimeException('Respons spooler tidak valid.');
            $jobs=is_array($data['jobs']??null)?$data['jobs']:[];$printerRows=is_array($data['printers']??null)?$data['printers']:[];
            $previousJobs=[];foreach(($cached['data']['jobs']??[]) as $previousJob){$previousKey=(string)($previousJob['printer']??'').'|'.(int)($previousJob['job_id']??0);$previousJobs[$previousKey]=$previousJob;}
            foreach($jobs as &$job){$jobKey=(string)($job['printer']??'').'|'.(int)($job['job_id']??0);$previous=$previousJobs[$jobKey]??null;$job['progress_observed']=is_array($previous)&&(int)($job['pages_printed']??0)>(int)($previous['pages_printed']??0);}unset($job);
            $visibleRaw=(string)($this->db->query("SELECT setting_value FROM printer_settings WHERE setting_key='visible_printers'")->fetchColumn()?:'');$visible=json_decode($visibleRaw,true);$visible=is_array($visible)?array_flip(array_map('strval',$visible)):[];
            $jobCounts=[];foreach($jobs as $job){$name=(string)($job['printer']??'');$jobCounts[$name]=($jobCounts[$name]??0)+1;}
            $printers=[];
            foreach($printerRows as $printer){$name=(string)($printer['name']??'');if($name===''||($visible&&!isset($visible[$name])))continue;[$code,$state,$errorState,$offline,$errorType,$status]=$this->windowsPrinterStatus($printer);
                $diagnostic="PrinterStatus={$code}; ExtendedPrinterStatus=".(int)($printer['extended_status']??0)."; DetectedErrorState={$errorState}; PrinterState={$state}; WorkOffline=".($offline?'true':'false');
                $printers[]=['name'=>$name,'active'=>$errorType==='','status'=>$status,'status_code'=>$code,'error_type'=>$errorType,'diagnostic'=>$diagnostic,'is_default'=>(bool)($printer['is_default']??false),'port'=>(string)($printer['port']??''),'queue_count'=>(int)($jobCounts[$name]??0)];
            }
            usort($printers,fn($a,$b)=>(int)$b['active']<=>(int)$a['active']?:strnatcasecmp($a['name'],$b['name']));$result=['jobs'=>$jobs,'printers'=>$printers,'available'=>true];$this->writeSpoolerCache($result);return$result;
        }catch(Throwable){return($cached['data']??['jobs'=>[],'printers'=>[]])+['available'=>false];}
    }

    private function windowsPrinterStatus(array $printer):array
    {
        $statusLabels=[1=>'Terhubung',2=>'Status tidak diketahui',3=>'Siap',4=>'Sedang mencetak',5=>'Pemanasan',6=>'Berhenti',7=>'Offline'];$errorLabels=[3=>['low_paper','Kertas hampir habis'],4=>['out_of_paper','Kertas habis'],5=>['low_toner','Tinta/toner hampir habis'],6=>['out_of_toner','Tinta/toner habis'],7=>['printer_error','Pintu printer terbuka'],8=>['paper_jam','Kertas tersangkut'],9=>['printer_offline','Offline'],10=>['printer_error','Memerlukan servis'],11=>['printer_error','Output tray penuh']];
        $code=(int)($printer['status_code']??0);$state=(int)($printer['printer_state']??0);$errorState=(int)($printer['error_state']??0);$offline=(bool)($printer['work_offline']??false)||in_array($code,[6,7],true);$errorType='';$status=$statusLabels[$code]??'Status tidak diketahui';if($offline){$errorType='printer_offline';$status='Offline';}elseif(($state&1)!==0){$errorType='paused';$status='Dijeda';}elseif(($state&8)!==0){$errorType='paper_jam';$status='Kertas tersangkut';}elseif(($state&(16|64))!==0){$errorType='out_of_paper';$status='Kertas habis atau salah dimuat';}elseif(($state&1048576)!==0){$errorType='printer_error';$status='Printer memerlukan tindakan';}elseif(isset($errorLabels[$errorState])){[$errorType,$status]=$errorLabels[$errorState];}elseif(($state&2)!==0||(int)($printer['extended_status']??0)===9){$errorType='printer_error';$status='Printer error';}
        return [$code,$state,$errorState,$offline,$errorType,$status];
    }

    private function cupsSpoolerState(?array $cached):array
    {
        try{
            $printerOutput=$this->cupsCommand(['lpstat','-p','-d']);
            $jobOutput=$this->cupsCommand(['lpstat','-W','not-completed','-l','-o']);
            $deviceOutput=$this->cupsCommand(['lpstat','-v']);
            $visibleRaw=(string)($this->db->query("SELECT setting_value FROM printer_settings WHERE setting_key='visible_printers'")->fetchColumn()?:'');
            $visible=json_decode($visibleRaw,true);$visible=is_array($visible)?array_flip(array_map('strval',$visible)):[];
            $default='';if(preg_match('/^system default destination:\s*(\S+)/mi',$printerOutput,$match))$default=$match[1];
            $printingRequests=$this->cupsPrintingRequests($printerOutput);
            preg_match_all('/^printer\s+(\S+)\s+/mi',$printerOutput,$availableMatches);$availableNames=$availableMatches[1]??[];
            if($visible&&!array_intersect(array_keys($visible),$availableNames))$visible=[];
            $printerStates=[];
            if(is_file($this->cupsPrinterStateTest)&&is_executable('/usr/bin/ipptool')){
                foreach($availableNames as $printerName){
                    if($visible&&!isset($visible[$printerName]))continue;
                    try{$printerStates[$printerName]=$this->cupsPrinterStateRows($this->cupsCommand(['ipptool','-c',$this->cupsLocalPrinterUri($printerName),$this->cupsPrinterStateTest]));}catch(Throwable){}
                }
            }
            $printers=[];$connectionErrors=[];
            foreach($printingRequests as $requestId=>$_unused){
                if(!preg_match('/^(.*)-\d+$/',(string)$requestId,$requestMatch))continue;
                $printingPrinter=(string)$requestMatch[1];
                $deviceUri=$this->cupsDirectPrinterUri($printingPrinter,$deviceOutput);
                if($deviceUri==='')continue;
                try{$this->cupsDeviceImpressions($deviceUri);}catch(Throwable $e){$connectionErrors[$printingPrinter]=trim($e->getMessage())?:'Printer tidak dapat dihubungi.';}
            }
            foreach(preg_split('/\R/',trim($printerOutput))?:[] as $line){
                if(!preg_match('/^printer\s+(\S+)\s+(.+)$/i',trim($line),$match))continue;
                $name=$match[1];if($visible&&!isset($visible[$name]))continue;$detail=trim($match[2]);$lower=strtolower($detail);
                $disabled=str_contains($lower,'disabled');$errorType='';$status='Siap';
                if(str_contains($lower,'printing'))$status='Sedang mencetak';
                elseif($disabled){$status='Dijeda';$errorType='paused';}
                if(str_contains($lower,'paper jam')){$status='Kertas tersangkut';$errorType='paper_jam';}
                elseif(str_contains($lower,'out of paper')||str_contains($lower,'media-empty')){$status='Kertas habis';$errorType='out_of_paper';}
                elseif(str_contains($lower,'offline')||str_contains($lower,'unable to locate')){$status='Offline';$errorType='printer_offline';}
                $ipp=$printerStates[$name]??[];$reason=strtolower((string)($ipp['printer-state-reasons']??''));$message=trim((string)($ipp['printer-state-message']??''));
                if(preg_match('/(?:media-empty|media-needed|out[- ]of[- ]paper)/',$reason.' '.$message)){$status='Kertas habis';$errorType='out_of_paper';}
                elseif(preg_match('/(?:media-jam|paper-jam|jammed)/',$reason.' '.$message)){$status='Kertas tersangkut';$errorType='paper_jam';}
                elseif(str_contains($reason,'paused')){$status='Dijeda';$errorType='paused';}
                elseif(preg_match('/(?:door-open|shutdown|stopped|other-error)/',$reason)){$status='Printer memerlukan tindakan';$errorType='printer_error';}
                if($message!==''&&strtolower($message)!==strtolower($detail))$detail.=' · IPP: '.$message;
                if($reason!==''&&$reason!=='none')$detail.=' · Alasan IPP: '.$reason;
                if(isset($connectionErrors[$name])){$status='Koneksi printer gagal';$errorType='printer_connection';$detail.=' · '.$connectionErrors[$name];}
                $printers[]=['name'=>$name,'active'=>$errorType==='','status'=>$status,'status_code'=>$disabled?6:3,'error_type'=>$errorType,'diagnostic'=>$detail,'is_default'=>$name===$default,'port'=>'CUPS','queue_count'=>0];
            }
            $printerNames=array_column($printers,'name');usort($printerNames,fn($a,$b)=>strlen($b)<=>strlen($a));$jobs=[];$jobCounts=[];$pageProgress=$this->cupsPageProgress($jobOutput);
            foreach(preg_split('/\R/',trim($jobOutput))?:[] as $line){
                $line=trim($line);if($line===''||!preg_match('/^(\S+)-(\d+)\s+(\S+)\s+(\d+)\s*(.*)$/',$line,$match))continue;
                $requestName=$match[1];$printer=$requestName;foreach($printerNames as $candidate)if($candidate===$requestName){$printer=$candidate;break;}
                if($visible&&!isset($visible[$printer]))continue;$jobId=(int)$match[2];$jobCounts[$printer]=($jobCounts[$printer]??0)+1;
                $requestId=$requestName.'-'.$jobId;$printed=(int)($pageProgress[$requestId]??0);$jobs[]=['printer'=>$printer,'job_id'=>$jobId,'document'=>$requestId,'status'=>isset($printingRequests[$requestId])?'Sedang mencetak':'Menunggu di CUPS','status_mask'=>0,'size'=>(int)$match[4],'pages_printed'=>$printed,'total_pages'=>0,'age_seconds'=>0,'progress_observed'=>$printed>0];
            }
            foreach($printers as &$printer)$printer['queue_count']=(int)($jobCounts[$printer['name']]??0);unset($printer);
            usort($printers,fn($a,$b)=>(int)$b['active']<=>(int)$a['active']?:strnatcasecmp($a['name'],$b['name']));
            $result=['jobs'=>$jobs,'printers'=>$printers,'available'=>true];$this->writeSpoolerCache($result);return$result;
        }catch(Throwable){return($cached['data']??['jobs'=>[],'printers'=>[]])+['available'=>false];}
    }

    private function cupsPrintingRequests(string $printerOutput):array
    {
        preg_match_all('/^printer\s+\S+\s+(?:is\s+)?now\s+printing\s+(\S+?-\d+)(?:\.\s|\s|$)/mi',$printerOutput,$matches);
        return array_fill_keys(array_map('strval',$matches[1]??[]),true);
    }

    private function cupsPageProgress(string $jobOutput):array
    {
        $progress=[];$requestId='';
        foreach(preg_split('/\R/',$jobOutput)?:[] as $line){
            $line=trim($line);
            if(preg_match('/^(\S+-\d+)\s+\S+\s+\d+\s+/',$line,$match)){$requestId=(string)$match[1];continue;}
            if($requestId!==''&&preg_match('/^Status:.*Processing page\s+(\d+)/i',$line,$match))$progress[$requestId]=(int)$match[1];
        }
        return$progress;
    }

    private function cupsLocalPrinterUri(string $printer):string
    {
        return 'ipp://localhost:631/printers/'.rawurlencode($printer);
    }

    private function cupsPrinterStateRows(string $csv):array
    {
        $lines=array_values(array_filter(preg_split('/\R/',trim($csv))?:[],fn(string $line):bool=>trim($line)!==''));if(count($lines)<2)return[];
        $headers=str_getcsv(array_shift($lines));$values=str_getcsv($lines[0]);$row=array_combine($headers,array_slice(array_pad($values,count($headers),''),0,count($headers)));
        return is_array($row)?array_map('strval',$row):[];
    }

    private function cupsDirectPrinterUri(string $printer,string $deviceOutput):string
    {
        $normalize=static fn(string $name):string=>(string)preg_replace('/series$/','',(string)preg_replace('/[^a-z0-9]+/','',strtolower($name)));
        $wanted=$normalize($printer);$best='';$bestScore=0;
        foreach(preg_split('/\R/',$deviceOutput)?:[] as $line){if(!preg_match('/^device for\s+(\S+):\s+(ipps?:\/\/\S+)/i',trim($line),$match))continue;$candidate=$normalize((string)$match[1]);if($candidate===''||$wanted==='')continue;$score=$candidate===$wanted?3:(str_starts_with($wanted,$candidate)||str_starts_with($candidate,$wanted)?2:0);if($score>$bestScore){$bestScore=$score;$best=(string)$match[2];}}
        return$best;
    }

    private function cupsDeviceImpressions(string $uri):int
    {
        if(!is_file($this->cupsProgressTest)||!is_executable('/usr/bin/ipptool'))return 0;
        return$this->cupsDeviceImpressionsRows($this->cupsCommand(['ipptool','-c',$uri,$this->cupsProgressTest]));
    }

    private function cupsDeviceImpressionsRows(string $csv):int
    {
        $lines=array_values(array_filter(preg_split('/\R/',trim($csv))?:[],fn(string $line):bool=>trim($line)!==''));if(count($lines)<2)return 0;
        $headers=str_getcsv(array_shift($lines));$progress=0;
        foreach($lines as $line){$values=array_slice(array_pad(str_getcsv($line),count($headers),''),0,count($headers));$row=array_combine($headers,$values);if(!is_array($row)||(string)($row['job-state']??'')!=='processing')continue;$progress=max($progress,(int)($row['job-impressions-completed']??0));}
        return max(0,$progress);
    }

    private function cupsCommand(array $command):string
    {
        $pipes=[];$process=@proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process))throw new RuntimeException('Perintah CUPS tidak dapat dijalankan.');
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);
        if($exit!==0)throw new RuntimeException(trim((string)($err?:$out))?:'Perintah CUPS gagal.');return(string)$out;
    }
    private function readSpoolerCache():?array{if(!is_file($this->spoolerCacheFile))return null;$data=json_decode((string)@file_get_contents($this->spoolerCacheFile),true);return is_array($data)&&is_array($data['data']??null)?$data:null;}
    private function writeSpoolerCache(array $data):void{@file_put_contents($this->spoolerCacheFile,json_encode(['saved_at'=>time(),'data'=>$data],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),LOCK_EX);}
    private function powershell(string $script):string
    {
        $encoded=base64_encode(mb_convert_encoding($script,'UTF-16LE','UTF-8'));$pipes=[];$process=proc_open(['powershell.exe','-NoProfile','-NonInteractive','-ExecutionPolicy','Bypass','-EncodedCommand',$encoded],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);if(!is_resource($process))throw new RuntimeException('PowerShell tidak dapat dijalankan.');stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$out='';$err='';$deadline=microtime(true)+8;$timedOut=false;
        do{$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);$status=proc_get_status($process);if(!$status['running'])break;if(microtime(true)>=$deadline){$timedOut=true;$pid=(int)($status['pid']??0);proc_terminate($process);if($pid>0){$kp=[];$killer=proc_open(['taskkill.exe','/PID',(string)$pid,'/T','/F'],[1=>['pipe','w'],2=>['pipe','w']],$kp);if(is_resource($killer)){foreach($kp as $pipe)fclose($pipe);proc_close($killer);}}break;}usleep(100000);}while(true);$out.=stream_get_contents($pipes[1]);$err.=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);if($timedOut)throw new RuntimeException('Windows print spooler tidak merespons dalam 8 detik.');if($exit!==0&&$exit!==-1)throw new RuntimeException(trim($err?:$out?:'Perintah printer gagal.'));return$out;
    }
    private function meta(string $key):string{$stmt=$this->db->prepare('SELECT meta_value FROM app_meta WHERE meta_key=?');$stmt->execute([$key]);return(string)($stmt->fetchColumn()?:'');}
}
