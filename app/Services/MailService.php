<?php

namespace App\Services;

use Exception;
use App\Mail\TestEmailSender;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;

class MailService
{
    private const SIGN_IN_REFUSED = 535;

    public function getData(object $request): array
    {
        return [
            "status" => $request->get('status', 0),
            "name" => $request['name'],
            "host" => $request['host'],
            "driver" => $request['driver'],
            "port" => $request['port'],
            "username" => $request['username'],
            "email_id" => $request['email'],
            "encryption" => $request['encryption'],
            "password" => $request['password']
        ];
    }

    public function getMailData(array $mailData): array
    {
        return [
            "status" => 0,
            "name" => $mailData['name'] ?? '',
            "host" => $mailData['host'] ?? '',
            "driver" => $mailData['driver'] ?? '',
            "port" => $mailData['port'] ?? '',
            "username" => $mailData['username'] ?? '',
            "email_id" => $mailData['email_id'] ?? '',
            "encryption" => $mailData['encryption'] ?? '',
            "password" => $mailData['password'] ?? ''
        ];
    }

    public function sendMail(object $request): array
    {
        $status = 0;
        $message = 'success';
        try {
            $emailServicesSmtp = getWebConfig(name: 'mail_config');
            if ($emailServicesSmtp['status'] == 0) {
                $emailServicesSmtp = getWebConfig(name: 'mail_config_sendgrid');
            }
            if ($emailServicesSmtp['status'] == 1) {
                Mail::to($request->email)->send(new TestEmailSender());
                $status = 1;
            }
        } catch (Exception $exception) {
            report($exception);
            $message = $this->whyItWasNotSent(failure: $exception);
            $status = 2;
        }
        return [
            'status' => $status,
            'message' => $message
        ];
    }

    /** What whoever tests the settings can act on, in the shop's own words. What the mail host answered is in the log. */
    private function whyItWasNotSent(Exception $failure): string
    {
        $replyOfTheMailHost = $failure instanceof TransportException ? $failure->getCode() : null;

        return match ($replyOfTheMailHost) {
            self::SIGN_IN_REFUSED => translate('wrong_credential'),
            0 => translate('connection_status_failed'),
            default => translate('something_went_wrong'),
        };
    }
}
