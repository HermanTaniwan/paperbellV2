<?php
declare(strict_types=1);

/** The Personal 30-sheet workflow: even ascending, flip the stack, odd ascending. */
final class PersonalManualPrint
{
    public const PRINTER = 'EPSON WF-C5390 Custom Color';
    public const MARKER = 'personal-manual';

    public static function matches(array $mapping): bool
    {
        return in_array(strtoupper(trim((string)($mapping['sku_id'] ?? ''))), ['LCALPSH6','LWEKA6PSH6'], true);
    }

    public static function settings(string $phase, int $copies): string
    {
        if (!in_array($phase, ['even','odd'], true) || $copies < 1 || $copies > 99) {
            throw new InvalidArgumentException('Fase atau jumlah pak cetak manual tidak valid.');
        }
        return implode(',', range($phase === 'even' ? 2 : 1, 60, 2))
            .','.$phase.',bin=261,noscale,simplex,color,'.$copies.'x,'.self::MARKER.',paper=PERSONAL';
    }

    public static function workerFilter(bool $locked): string
    {
        return $locked
            ? " AND (printer NOT LIKE '%5390%' OR NOT EXISTS (SELECT 1 FROM personal_manual_sessions s WHERE s.status NOT IN ('completed','cancelled') AND print_jobs.id<>COALESCE(s.even_job_id,0) AND print_jobs.id<>COALESCE(s.odd_job_id,0)))"
            : " AND printer NOT LIKE '%5390%'";
    }

    public static function lockName(): string { return 'paperbell:personal-manual:5390'; }

    public static function workerUsesDeviceLock(string $group): bool
    {
        return in_array($group, ['all','wf5390'], true);
    }

    /** Advisory locks belong to the connection, even after a transaction rollback. */
    public static function releaseDeviceLock(?PDO &$owner, ?string $name = null): bool
    {
        if ($owner === null) return false;
        $connection = $owner;
        $owner = null;
        $release = $connection->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$name ?? self::lockName()]);
        return (int)$release->fetchColumn() === 1;
    }

    public function __construct(private PDO $db)
    {
        $db->exec("CREATE TABLE IF NOT EXISTS personal_manual_sessions (
            id BIGINT AUTO_INCREMENT PRIMARY KEY, order_process_id BIGINT NULL,
            order_sn VARCHAR(100) NOT NULL DEFAULT '', job_type VARCHAR(30) NOT NULL,
            file_path TEXT NOT NULL, printer VARCHAR(255) NOT NULL, copies INT NOT NULL,
            even_job_id BIGINT NULL, odd_job_id BIGINT NULL,
            status VARCHAR(30) NOT NULL, created_by VARCHAR(100) NOT NULL,
            created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL,
            INDEX ix_personal_session_status(status), INDEX ix_personal_session_line(order_process_id)
        ) ENGINE=InnoDB");
    }

    /** Enqueue is supplied by PrintService so its existing duplicate protection is retained. */
    public function start(array $job, callable $enqueue): array
    {
        if ($job['printer'] !== self::PRINTER) throw new InvalidArgumentException('Personal 30 lembar memakai '.self::PRINTER.'.');
        self::settings('even', (int)$job['copies']);
        $lock = $this->db->prepare('SELECT GET_LOCK(?,5)');
        $lock->execute([self::lockName()]);
        if ((int)$lock->fetchColumn() !== 1) throw new RuntimeException('Printer sedang menyiapkan job. Coba lagi sebentar.');
        try {
            $this->db->beginTransaction();
            $active = $this->db->query("SELECT * FROM personal_manual_sessions WHERE status NOT IN ('completed','cancelled') LIMIT 1 FOR UPDATE")->fetch();
            if ($active) {
                throw new RuntimeException('Selesaikan sesi manual Personal #'.$active['id'].' di panel Printer Job terlebih dahulu.');
            }
            $busy = $this->db->query("SELECT id FROM print_jobs WHERE printer LIKE '%5390%' AND status IN ('processing','submitted','moving','cancel_requested') LIMIT 1 FOR UPDATE")->fetchColumn();
            if ($busy) throw new RuntimeException('Tunggu antrean WF-C5390 selesai sebelum memasukkan kertas Personal.');
            $stmt = $this->db->prepare("INSERT INTO personal_manual_sessions(order_process_id,order_sn,job_type,file_path,printer,copies,status,created_by,created_at,updated_at) VALUES(?,?,?,?,?,?,'even_queued',?,?,?)");
            $stmt->execute([$job['order_process_id'],$job['order_sn'],$job['job_type'],$job['file_path'],$job['printer'],$job['copies'],$job['created_by'],time(),time()]);
            $sessionId = (int)$this->db->lastInsertId();
            $id = $enqueue($job, self::settings('even', (int)$job['copies']));
            $this->db->prepare('UPDATE personal_manual_sessions SET even_job_id=? WHERE id=?')->execute([$id,$sessionId]);
            $this->db->commit();
            return ['ok'=>true,'id'=>$id,'session_id'=>$sessionId,'copies'=>(int)$job['copies'],'printer'=>$job['printer']];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([self::lockName()]);
        }
    }

    public function active(): array
    {
        return $this->db->query("SELECT s.*,e.status even_status,o.status odd_status
            FROM personal_manual_sessions s LEFT JOIN print_jobs e ON e.id=s.even_job_id
            LEFT JOIN print_jobs o ON o.id=s.odd_job_id
            WHERE s.status NOT IN ('completed','cancelled') ORDER BY s.id")->fetchAll();
    }

    public function action(int $id, string $action, callable $enqueue): array
    {
        $this->db->beginTransaction();
        try {
            $stmt=$this->db->prepare('SELECT * FROM personal_manual_sessions WHERE id=? FOR UPDATE');
            $stmt->execute([$id]);$s=$stmt->fetch();
            if (!$s) throw new RuntimeException('Sesi cetak manual tidak ditemukan.');
            if (in_array($s['status'],['completed','cancelled'],true)) throw new RuntimeException('Sesi ini sudah ditutup.');
            if ($action === 'continue' && $s['odd_job_id']) {
                $this->db->commit();return ['ok'=>true,'id'=>(int)$s['odd_job_id']];
            }
            $find=$this->db->prepare('SELECT status FROM print_jobs WHERE id=? FOR UPDATE');
            $find->execute([$s['odd_job_id'] ?: $s['even_job_id']]);$jobStatus=$find->fetchColumn();
            if ($action === 'continue') {
                if (!in_array($jobStatus,['submitted','completed'],true)) throw new RuntimeException('Fase 1 belum dikirim. Periksa job fase 1 terlebih dahulu.');
                if ($s['order_sn'] !== '') CourierPrintPolicy::assertOrderAllowed($this->db,$s['order_sn']);
                $jobId=$enqueue($s,self::settings('odd',(int)$s['copies']));
                $this->db->prepare("UPDATE personal_manual_sessions SET odd_job_id=?,status='odd_queued',updated_at=? WHERE id=?")->execute([$jobId,time(),$id]);
            } elseif ($action === 'finish') {
                if (!$s['odd_job_id'] || !in_array($jobStatus,['submitted','completed'],true)) throw new RuntimeException('Fase 2 belum dikirim.');
                $this->db->prepare("UPDATE personal_manual_sessions SET status='completed',updated_at=? WHERE id=?")->execute([time(),$id]);
                if ($s['order_process_id']) {
                    $this->db->prepare('UPDATE order_process SET printed=1,printed_odd=1,printed_even=1,printed_at=? WHERE id=?')->execute([time(),$s['order_process_id']]);
                    $this->db->prepare('UPDATE orders o SET unprinted_lines=(SELECT COUNT(*) FROM order_process p WHERE p.order_sn=o.order_sn AND p.printed=0),last_printed_at=? WHERE order_sn=?')->execute([time(),$s['order_sn']]);
                }
            } elseif ($action === 'cancel') {
                if (in_array($jobStatus,['processing','submitted','moving','cancel_requested'],true)) throw new RuntimeException('Tunggu job selesai atau batalkan job printer sebelum menutup sesi.');
                $this->db->prepare("UPDATE print_jobs SET status='cancelled',message='Sesi manual dibatalkan',completed_at=? WHERE id IN (?,?) AND status='queued'")->execute([time(),$s['even_job_id'],$s['odd_job_id']]);
                $this->db->prepare("UPDATE personal_manual_sessions SET status='cancelled',updated_at=? WHERE id=?")->execute([time(),$id]);
            } else throw new InvalidArgumentException('Aksi sesi manual tidak valid.');
            $this->db->commit();return ['ok'=>true];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();throw $e;
        }
    }

    public function submitted(int $jobId): void
    {
        $this->db->prepare("UPDATE personal_manual_sessions SET status=CASE WHEN even_job_id=? THEN 'waiting_flip' ELSE 'waiting_check' END,updated_at=? WHERE (even_job_id=? OR odd_job_id=?) AND status NOT IN ('completed','cancelled')")->execute([$jobId,time(),$jobId,$jobId]);
    }

    /** Reservation covers every 5390 alias, not just the Custom Color queue. */
    public static function allows(array $sessions, array $job): bool
    {
        if (stripos((string)$job['printer'],'5390') === false) return true;
        foreach ($sessions as $s) {
            if (!in_array($s['status'],['completed','cancelled'],true)) {
                return in_array((int)$job['id'],[(int)$s['even_job_id'],(int)$s['odd_job_id']],true);
            }
        }
        return true;
    }
}
