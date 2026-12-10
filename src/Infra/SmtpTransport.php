<?php
declare(strict_types=1);
namespace Orba\Infra;

use RuntimeException;

/**
 * Minimal SMTP client (ADR-0004): implicit TLS (port 465), STARTTLS (587) or plain (tests only),
 * AUTH LOGIN/PLAIN, UTF-8 subject and body. No external library.
 */
final class SmtpTransport implements MailTransport
{
    /** @param array{host:string,port:int,secure:string,user:string,pass:string,from_email:string,from_name:string} $c secure: ssl|tls|none */
    public function __construct(private array $c, private int $timeout = 15) {}

    public function send(string $toEmail, ?string $toName, string $subject, string $bodyText): void
    {
        $proto = $this->c['secure'] === 'ssl' ? 'ssl://' : '';
        // PHP reports TLS details (e.g. "certificate verify failed") only as warnings, so collect them.
        $warnings = [];
        set_error_handler(static function (int $no, string $msg) use (&$warnings): bool { $warnings[] = $msg; return true; });
        try { $fp = stream_socket_client($proto . $this->c['host'] . ':' . $this->c['port'], $errno, $err, $this->timeout); }
        finally { restore_error_handler(); }
        if (!$fp) { throw new RuntimeException('SMTP connect failed: ' . trim($err . ' ' . implode(' | ', $warnings))); }
        stream_set_timeout($fp, $this->timeout);
        try {
            $this->expect($fp, [220]);
            $this->cmd($fp, 'EHLO orba', [250]);
            if ($this->c['secure'] === 'tls') {
                $this->cmd($fp, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) { throw new RuntimeException('STARTTLS failed'); }
                $this->cmd($fp, 'EHLO orba', [250]);
            }
            if ($this->c['user'] !== '') {
                $this->cmd($fp, 'AUTH LOGIN', [334]);
                $this->cmd($fp, base64_encode($this->c['user']), [334]);
                $this->cmd($fp, base64_encode($this->c['pass']), [235]);
            }
            $this->cmd($fp, 'MAIL FROM:<' . $this->clean($this->c['from_email']) . '>', [250]);
            $this->cmd($fp, 'RCPT TO:<' . $this->clean($toEmail) . '>', [250, 251]);
            $this->cmd($fp, 'DATA', [354]);
            $this->cmd($fp, $this->message($toEmail, $toName, $subject, $bodyText) . "\r\n.", [250]);
            $this->cmd($fp, 'QUIT', [221]);
        } finally {
            fclose($fp);
        }
    }

    /** Strip CR/LF/angle brackets: header injection guard. */
    private function clean(string $v): string { return str_replace(["\r", "\n", '<', '>'], '', $v); }

    private function enc(string $s): string { return '=?UTF-8?B?' . base64_encode($this->clean($s)) . '?='; }

    private function message(string $to, ?string $toName, string $subject, string $body): string
    {
        $h = [
            'Date: ' . date('r'),
            'From: ' . $this->enc($this->c['from_name']) . ' <' . $this->clean($this->c['from_email']) . '>',
            'To: ' . ($toName ? $this->enc($toName) . ' ' : '') . '<' . $this->clean($to) . '>',
            'Subject: ' . $this->enc($subject),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@orba>',
        ];
        return implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    }

    /** @param resource $fp @param list<int> $ok */
    private function cmd($fp, string $line, array $ok): void
    {
        fwrite($fp, $line . "\r\n");
        $this->expect($fp, $ok);
    }

    /** @param resource $fp @param list<int> $ok */
    private function expect($fp, array $ok): void
    {
        do {
            $l = fgets($fp, 1024);
            if ($l === false) { throw new RuntimeException('SMTP connection lost'); }
            $code = (int)substr($l, 0, 3);
        } while (isset($l[3]) && $l[3] === '-');
        if (!in_array($code, $ok, true)) { throw new RuntimeException('SMTP error: ' . trim($l)); }
    }
}
