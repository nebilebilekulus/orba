<?php
declare(strict_types=1);
namespace Orba\Infra;

interface MailTransport
{
    /** @throws \RuntimeException on any delivery failure */
    public function send(string $toEmail, ?string $toName, string $subject, string $bodyText): void;
}
