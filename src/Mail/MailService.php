<?php

declare(strict_types=1);

namespace PpaCarris\Api\Mail;

use PpaCarris\Api\Config\Mail;

class MailService
{
    private string $fromAddress;
    private string $fromName;

    public function __construct()
    {
        $config = Mail::getConfig();
        $this->fromAddress = $config['from_address'];
        $this->fromName = $config['from_name'];
    }

    /**
     * Envia e-mail com o link de login (magic link).
     * Em produção considere usar SMTP (ex: Symfony Mailer, PHPMailer).
     */
    public function sendLoginLink(string $toEmail, string $userName, string $verifyUrl): bool
    {
        $subject = 'Link de acesso - PPA Carris';
        $body = $this->buildLoginEmailBody($userName, $verifyUrl);
        $headers = [
            'MIME-Version: 1.0',
            'Content-type: text/html; charset=UTF-8',
            'From: ' . $this->formatFrom(),
            'Reply-To: ' . $this->fromAddress,
        ];

        return @mail($toEmail, $subject, $body, implode("\r\n", $headers));
    }

    private function formatFrom(): string
    {
        if ($this->fromName !== '') {
            return sprintf('"%s" <%s>', addslashes($this->fromName), $this->fromAddress);
        }
        return $this->fromAddress;
    }

    private function buildLoginEmailBody(string $userName, string $verifyUrl): string
    {
        $name = $userName !== '' ? htmlspecialchars($userName) : 'Utilizador';
        $link = htmlspecialchars($verifyUrl);

        return <<<HTML
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Link de acesso - PPA Carris</title>
</head>
<body style="margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; background-color: #f3f4f6; line-height: 1.6;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color: #f3f4f6; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 520px; background: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.06);">
                    <tr>
                        <td style="background: #ffffff; padding: 28px 40px 24px; text-align: center;">
                            <p style="margin: 0; color: #000000; font-size: 20px; font-weight: 600;">PPA Carris</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 0 40px 8px; background: #ffffff; text-align: center;">
                            <p style="margin: 0; color: #000000; font-size: 14px;">Link de acesso à aplicação</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 0 40px 40px;">
                            <p style="margin: 0 0 16px; color: #000000; font-size: 16px;">Olá <strong>{$name}</strong>,</p>
                            <p style="margin: 0 0 24px; color: #000000; font-size: 15px;">Recebemos um pedido de acesso à aplicação PPA Carris. Utilize o botão abaixo para entrar na sua conta.</p>
                            <p style="margin: 0 0 24px; color: #000000; font-size: 13px;">O link expira em <strong>15 minutos</strong> e só pode ser utilizado <strong>uma vez</strong>.</p>
                            <table role="presentation" cellspacing="0" cellpadding="0" style="margin: 0 auto;">
                                <tr>
                                    <td style="border-radius: 10px; background: #facc15;">
                                        <a href="{$link}" style="display: inline-block; padding: 16px 32px; color: #000000; text-decoration: none; font-size: 16px; font-weight: 600;">Aceder à aplicação</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin: 28px 0 0; color: #000000; font-size: 13px;">Ou copie e cole o seguinte link no seu browser:</p>
                            <p style="margin: 8px 0 0; padding: 12px; background: #f3f4f6; border-radius: 8px; word-break: break-all; color: #000000; font-size: 12px; font-family: monospace;">{$link}</p>
                            <p style="margin: 28px 0 0; padding-top: 24px; border-top: 1px solid #e5e7eb; color: #000000; font-size: 12px;">Se não foi você quem pediu este acesso, pode ignorar este e-mail com segurança.</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 20px 40px; background: #f9fafb; text-align: center;">
                            <p style="margin: 0; color: #000000; font-size: 12px;">© PPA Carris</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
    }
}
