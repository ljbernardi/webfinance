<?php
declare(strict_types=1);

namespace Gf;

use PHPMailer\PHPMailer\PHPMailer;

final class Mailer
{
    public static function enabled(): bool
    {
        return (Config::get('smtp')['host'] ?? '') !== '';
    }

    /** @param array{name:string,type:string,body:string}|null $file anexo */
    public static function send(string $to, string $subject, string $text, ?array $file = null): bool
    {
        if (!self::enabled()) {
            return false;
        }
        $c = Config::get('smtp');
        try {
            $m = new PHPMailer(true);
            $m->isSMTP();
            $m->Host = $c['host'];
            $m->Port = (int) $c['port'];
            $m->SMTPAuth = $c['user'] !== '';
            $m->Username = $c['user'];
            $m->Password = $c['pass'];
            $m->SMTPSecure = match ($c['security']) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $m->SMTPAutoTLS = $c['security'] !== 'none';
            $m->Timeout = 10;
            $m->CharSet = PHPMailer::CHARSET_UTF8;
            $m->setFrom($c['from'], t('Gerenciador Financeiro'));
            $m->addAddress($to);
            $m->Subject = $subject;
            $m->Body = $text;
            if ($file) {
                $m->addStringAttachment($file['body'], $file['name'], PHPMailer::ENCODING_BASE64, $file['type']);
            }
            $m->send();
            return true;
        } catch (\Throwable $e) {
            Log::error($e);
            return false;
        }
    }
}
