<?php

namespace App\Notifications;

use App\Services\Desk;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountMessage extends Notification
{
    public function __construct(public string $subject, public string $message, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->subject)
            ->salutation(Desk::brand()['name'])
            ->line($this->message);
        if ($this->url) {
            $mail->action('Accept invitation', $this->url);
        }

        return $mail->line('If you did not expect this message, ignore it. Do not forward this email.');
    }
}
