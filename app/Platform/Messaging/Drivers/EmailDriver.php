<?php

namespace App\Platform\Messaging\Drivers;

use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;
use Illuminate\Mail\Message as MailMessage;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends through Laravel's mailer (Mailpit locally). Counted as delivered once the mail server takes it. */
final class EmailDriver implements ChannelDriver
{
    public function channel(): Channel
    {
        return Channel::Email;
    }

    public function provider(): string
    {
        return 'mail';
    }

    public function send(OutgoingMessage $message): SendResult
    {
        if (filter_var($message->to, FILTER_VALIDATE_EMAIL) === false) {
            return SendResult::failed('invalid_address', invalidAddress: true);
        }

        try {
            Mail::raw($message->body, function (MailMessage $mail) use ($message): void {
                $mail->to($message->to)->subject($message->subject ?? config('app.name'));
            });
        } catch (Throwable $exception) {
            report($exception);

            return SendResult::failed('mail_error');
        }

        return SendResult::accepted(null, delivered: true);
    }
}
