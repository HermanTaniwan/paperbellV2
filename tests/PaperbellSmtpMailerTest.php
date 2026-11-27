<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/src/PaperbellSmtpMailer.php';
$smtp = ['host'=>'smtp.example.com', 'port'=>587, 'from'=>'sender@example.com', 'username'=>'sender@example.com', 'password'=>'private-test-password'];
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$text = "Permintaan sampel gratis\nUnicode: \u{1F4E6}\n";
$message = PaperbellSmtpMailer::message($smtp, "Tes\r\nBcc: intruder@example.com", $text, str_repeat('a', 32));
$assert(!str_contains($message, "\r\nBcc:"), 'Subject header injection');
$assert(!str_contains($message, $smtp['password']), 'Password leaked into email');
$assert(str_contains($message, "To: <halohokushop@gmail.com>, <hermantaniwan@gmail.com>\r\n"), 'Both recipients must be present in email headers');
$assert(PaperbellSmtpMailer::recipientAddresses() === ['<halohokushop@gmail.com>', '<hermantaniwan@gmail.com>'], 'SMTP envelope must include both recipients');
$parts = explode("\r\n\r\n", $message, 2);
$assert(base64_decode($parts[1], true) === $text, 'Body Unicode changed');
foreach ([['host'=>"smtp.example.com/path"], ['port'=>25], ['from'=>"sender@example.com\r\nBcc: attacker@example.com"], ['password'=>'']] as $invalid) {
    try { PaperbellSmtpMailer::validate(array_replace($smtp, $invalid)); throw new RuntimeException('Unsafe configuration accepted'); }
    catch (InvalidArgumentException $e) {}
}
echo "SMTP message and configuration tests passed\n";
