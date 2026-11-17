<?php

namespace App\Jobs;

use App\BookingStatusNotification;
use App\Models\NotificationDelivery;
use App\SmsGateway;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Notification;

class DeliverBookingNotification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 300];

    public function __construct(public int $deliveryId) {}

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('booking-notification-'.$this->deliveryId))->releaseAfter(30)->expireAfter(120)];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $delivery = NotificationDelivery::with('booking.resource')->findOrFail($this->deliveryId);
        if ($delivery->status !== 'queued') {
            return;
        }
        if ($delivery->channel === 'sms') {
            (new SmsGateway)->send($delivery);

            return;
        }
        $booking = $delivery->booking;
        $mailer = config('mail.mailers.'.config('mail.default'), []);
        if (($mailer['transport'] ?? null) === 'smtp' && (blank($mailer['username'] ?? null) || blank($mailer['password'] ?? null))) {
            $delivery->increment('attempts');
            $delivery->update(['status' => 'not_configured', 'error' => 'SMTP sender credentials are missing. Configure the sender email and App Password before resending.']);

            return;
        }
        if (! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            $delivery->increment('attempts');
            $delivery->update(['status' => 'not_configured', 'error' => 'A valid mail sender address must be configured before sending email.']);

            return;
        }
        Notification::route('mail', $booking->notificationCustomer()?->email ?? $booking->guest_email)->notifyNow(new BookingStatusNotification(
            $booking->id, $delivery->event, $booking->resource->name, $booking->check_in->toDateString(), $booking->check_out->toDateString(), $delivery->id
        ));
    }

    public function failed(\Throwable $exception): void
    {
        NotificationDelivery::whereKey($this->deliveryId)->update(['status' => 'failed', 'error' => 'Notification failed. Check transport configuration.']);
    }
}
