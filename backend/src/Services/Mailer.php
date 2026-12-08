<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * Slanje e-pošte bez vanjskih biblioteka.
 *
 * Načini rada (config mail.transport):
 *  - 'log'  (zadano u razvoju): poruka se sprema kao .eml u storage/mail – otvara se u bilo kojem klijentu e-pošte;
 *  - 'smtp': slanje preko SMTP poslužitelja (STARTTLS ili SSL, AUTH LOGIN), npr. Mailpit u razvoju ili pravi poslužitelj;
 *  - 'none': slanje isključeno.
 *
 * Slanje nikad ne ruši zahtjev: pogreška se zapisuje u log, a send() vraća false.
 */
final class Mailer
{
    /** @var list<array{to:string,subject:string}> poslane poruke u ovom zahtjevu (za testove) */
    private static array $sent = [];

    public static function send(string $to, string $subject, string $body): bool
    {
        $to = self::clean($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log("Mailer: neispravna adresa primatelja");
            return false;
        }
        $transport = (string) Config::get('mail.transport', 'log');
        if ($transport === 'none') {
            return true;
        }
        $message = self::build($to, $subject, $body);
        try {
            $ok = match ($transport) {
                'smtp'  => self::sendSmtp($to, $message),
                default => self::writeLog($message),
            };
        } catch (\Throwable $e) {
            error_log('Mailer: ' . $e->getMessage());
            $ok = false;
        }
        if ($ok) {
            self::$sent[] = ['to' => $to, 'subject' => $subject];
        }
        return $ok;
    }

    /** Za jedinične testove. */
    public static function sent(): array
    {
        return self::$sent;
    }

    /** Sastavlja poruku (RFC 5322): zaglavlja UTF-8 kodirana, tijelo u base64 – bez problema s dugim redcima i dijakriticima. */
    public static function build(string $to, string $subject, string $body): string
    {
        $fromEmail = self::clean((string) Config::get('mail.from', 'no-reply@kvartfix.test'));
        $fromName = self::clean((string) Config::get('mail.from_name', 'KvartFix'));
        $domain = substr(strrchr($fromEmail, '@') ?: '@kvartfix.test', 1);
        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: ' . self::encode($fromName) . " <{$fromEmail}>",
            "To: <{$to}>",
            'Subject: ' . self::encode(self::clean($subject)),
            'Message-ID: <' . bin2hex(random_bytes(12)) . "@{$domain}>",
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Auto-Submitted: auto-generated',
        ];
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", $body)), 76, "\r\n")) . "\r\n";
    }

    /** Uklanja prijelome redaka (zaštita od ubacivanja zaglavlja). */
    private static function clean(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
    }

    private static function encode(string $value): string
    {
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }

    private static function writeLog(string $message): bool
    {
        $dir = (string) Config::get('mail.log_dir', dirname(__DIR__, 2) . '/storage/mail');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Mapa za poruke nije dostupna: {$dir}");
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        return file_put_contents($file, $message) !== false;
    }

    private static function sendSmtp(string $to, string $message): bool
    {
        $host = (string) Config::get('mail.smtp.host', 'localhost');
        $port = (int) Config::get('mail.smtp.port', 1025);
        $encryption = (string) Config::get('mail.smtp.encryption', ''); // '', 'tls' (STARTTLS) ili 'ssl'
        $user = (string) Config::get('mail.smtp.username', '');
        $pass = (string) Config::get('mail.smtp.password', '');
        $timeout = (int) Config::get('mail.smtp.timeout', 10);
        $from = self::clean((string) Config::get('mail.from', 'no-reply@kvartfix.test'));

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout);
        if ($socket === false) {
            throw new \RuntimeException("SMTP veza nije uspjela ({$errno}): {$errstr}");
        }
        stream_set_timeout($socket, $timeout);
        try {
            self::expect($socket, 220);
            $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
            self::command($socket, $ehlo, 250);
            if ($encryption === 'tls') {
                self::command($socket, 'STARTTLS', 220);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('STARTTLS nije uspio.');
                }
                self::command($socket, $ehlo, 250);
            }
            if ($user !== '') {
                self::command($socket, 'AUTH LOGIN', 334);
                self::command($socket, base64_encode($user), 334);
                self::command($socket, base64_encode($pass), 235);
            }
            self::command($socket, "MAIL FROM:<{$from}>", 250);
            self::command($socket, "RCPT TO:<{$to}>", [250, 251]);
            self::command($socket, 'DATA', 354);
            // „dot-stuffing”: redak koji počinje točkom dobiva još jednu
            $data = preg_replace('/^\./m', '..', $message) ?? $message;
            self::command($socket, rtrim($data, "\r\n") . "\r\n.", 250);
            self::command($socket, 'QUIT', 221);
            return true;
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private static function command($socket, string $line, int|array $expected): void
    {
        fwrite($socket, $line . "\r\n");
        self::expect($socket, $expected);
    }

    /** @param resource $socket */
    private static function expect($socket, int|array $expected): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, (array) $expected, true)) {
            throw new \RuntimeException('SMTP odgovor ' . trim($response));
        }
    }
}
