<?php

namespace App\Services;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use SensitiveParameter;

class MailService
{
    public function enviarEmail(
        string $to,
        string $subject,
        #[SensitiveParameter] string $html,
        #[SensitiveParameter] ?string $pdf = null,
        string $filename = 'planit.pdf',
    ): void {
        if (BuzonDemo::disponible()) {
            BuzonDemo::guardar($to, $subject, $html, $pdf, $filename);

            return;
        }

        $mailer = match (true) {
            app()->environment('testing') => 'array',
            (bool) config('planit.demo') => throw new RuntimeException('El buzón de demo no está disponible. Revisa la sesión y el acceso local.'),
            default => config('mail.default'),
        };

        if ($mailer !== 'smtp') {
            Mail::mailer($mailer)->send(
                ['html' => new HtmlString($html)],
                [],
                function (Message $message) use ($to, $subject, $pdf, $filename): void {
                    $message->to($to)->subject($subject);

                    if ($pdf !== null) {
                        $message->attachData($pdf, $filename, ['mime' => 'application/pdf']);
                    }
                },
            );

            return;
        }

        $mail = new PHPMailer(true);
        $username = (string) config('mail.mailers.smtp.username', '');
        $password = (string) config('mail.mailers.smtp.password', '');

        if ($username === '' || $password === '') {
            throw new RuntimeException('Configuración SMTP incompleta: revisa MAIL_USERNAME y MAIL_PASSWORD en .env');
        }

        try {
            $mail->isSMTP();
            $mail->Timeout = 15;
            $mail->Host = (string) config('mail.mailers.smtp.host', 'smtp.gmail.com');
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->Port = (int) config('mail.mailers.smtp.port', 587);
            $mail->SMTPSecure = match (config('mail.mailers.smtp.scheme')) {
                'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
                'tls', 'smtp' => PHPMailer::ENCRYPTION_STARTTLS,
                default => $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS,
            };
            $mail->CharSet = 'UTF-8';
            $mail->Encoding = 'base64';

            $mail->setFrom((string) config('mail.from.address', 'no-reply@planit.local'), (string) config('mail.from.name', 'Planit'));

            $mail->addAddress($to);

            $mail->isHTML(true);

            $mail->Subject = (string) $subject;
            $mail->Body = (string) $html;

            if ($pdf !== null) {
                $mail->addStringAttachment($pdf, $filename, 'base64', 'application/pdf');
            }
            $mail->send();
        } catch (MailException $e) {
            throw new RuntimeException("Error al enviar email: {$mail->ErrorInfo}", 0, $e);
        }
    }
}
