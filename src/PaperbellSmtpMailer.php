<?php
declare(strict_types=1);

/** Direct SMTP submission from the Paperbell host; no Codex/Gmail connector. */
final class PaperbellSmtpMailer
{
    public const RECIPIENTS = ['halohokushop@gmail.com', 'hermantaniwan@gmail.com'];

    public static function validate(array $config): void
    {
        if (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', (string)($config['host'] ?? ''))
            || !in_array((int)($config['port'] ?? 0), [465, 587], true)
            || !filter_var($config['from'] ?? '', FILTER_VALIDATE_EMAIL)
            || preg_match('/[\r\n]/', (string)$config['from'])
            || trim((string)($config['username'] ?? '')) === ''
            || (string)($config['password'] ?? '') === '') {
            throw new InvalidArgumentException('SMTP configuration is incomplete.');
        }
    }

    public static function message(array $config, string $subject, string $text, string $id): string
    {
        self::validate($config);
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) throw new InvalidArgumentException('Invalid message ID.');
        return 'Date: '.date(DATE_RFC2822)."\r\n"
            .'From: Paperbell <'.$config['from'].">\r\n"
            .'To: '.implode(', ', self::recipientAddresses())."\r\n"
            .'Message-ID: <'.$id."@paperbell.local>\r\n"
            .'Subject: =?UTF-8?B?'.base64_encode($subject)."?=\r\n"
            ."MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            .chunk_split(base64_encode($text), 76, "\r\n");
    }

    /** A failure after uploading DATA may be ambiguous; caller must not retry blindly. */
    public static function send(array $config, string $message): array
    {
        self::validate($config);
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $message); rewind($stream);
        $scheme = (int)$config['port'] === 465 ? 'smtps' : 'smtp';
        $ch = curl_init($scheme.'://'.$config['host'].':'.(int)$config['port']);
        try {
            curl_setopt_array($ch, [
                CURLOPT_USERNAME=>(string)$config['username'], CURLOPT_PASSWORD=>(string)$config['password'],
                CURLOPT_USE_SSL=>CURLUSESSL_ALL, CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_MAIL_FROM=>'<'.$config['from'].'>', CURLOPT_MAIL_RCPT=>self::recipientAddresses(),
                CURLOPT_UPLOAD=>true, CURLOPT_INFILE=>$stream, CURLOPT_INFILESIZE=>strlen($message),
                CURLOPT_CONNECTTIMEOUT=>15, CURLOPT_TIMEOUT=>60, CURLOPT_RETURNTRANSFER=>true,
            ]);
            $result = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $uploaded = (int)curl_getinfo($ch, CURLINFO_SIZE_UPLOAD);
            $ok = $result !== false && $code === 250;
            return ['accepted'=>$ok, 'smtp_code'=>$code, 'curl_errno'=>curl_errno($ch),
                'uncertain'=>!$ok && $uploaded > 0 && $code < 400];
        } finally { curl_close($ch); fclose($stream); }
    }

    public static function recipientAddresses(): array
    {
        return array_map(static fn(string $email): string => '<'.$email.'>', self::RECIPIENTS);
    }

    public static function alertText(array $pending): string
    {
        $text = "Permintaan sampel gratis Shopee Paperbell\n\n";
        $text .= "Berikut NOTIFIKASI permintaan sampel. Notifikasi ringkasan dan detail dapat merujuk permintaan yang sama.\n";
        $text .= "Status persetujuan saat ini belum diperiksa; perhatikan tenggat pada isi notifikasi.\n\n";
        foreach ($pending as $item) {
            $text .= $item['title']."\nWaktu: ".$item['created_at']."\n".$item['content']."\n".$item['url']."\nID: ".$item['notification_id']."\n\n";
        }
        return $text."Dikirim otomatis oleh server Paperbell. Tidak ada permintaan yang disetujui atau ditolak otomatis.\n";
    }
}
