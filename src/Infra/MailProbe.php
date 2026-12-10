<?php
declare(strict_types=1);
namespace Orba\Infra;

use Throwable;

/** One-off test message so an admin can check the SMTP settings without waiting for a real notification. */
final class MailProbe
{
    /** @return array{ok:bool,error:?string} error is 'not_configured' or the technical reason from the transport */
    public static function send(mixed $smtp, string $toEmail, ?string $toName, string $subject, string $body, ?MailTransport $transport = null): array
    {
        if ($transport === null) {
            if (!is_array($smtp) || ($smtp['host'] ?? '') === '') { return ['ok' => false, 'error' => 'not_configured']; }
            $transport = new SmtpTransport($smtp);
        }
        try { $transport->send($toEmail, $toName, $subject, $body); }
        catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
        return ['ok' => true, 'error' => null];
    }
}
