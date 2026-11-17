<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginOtpNotification extends Notification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(private string $code) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your sign-in verification code')
            ->line('Your one-time sign-in code is: '.$this->code)
            ->line('Enter this code to verify your email and complete sign-in. It expires in 5 minutes.')
            ->line('Do not share this code. If you did not request it, you can ignore this email.');
    }
}
