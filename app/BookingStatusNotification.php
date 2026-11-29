<?php

namespace App;

use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\ResortSetting;
use App\Services\PayMongoCheckoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

class BookingStatusNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 300, 600];

    public function __construct(public int $bookingId, public string $status, public string $resourceName, public string $checkIn, public string $checkOut, public ?int $deliveryId = null)
    {
        $this->afterCommit();
        $this->onConnection('database');
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->deliveryId) {
            NotificationDelivery::whereKey($this->deliveryId)->increment('attempts');
        }

        $booking = Booking::find($this->bookingId);
        $customerStatus = $this->status === 'confirmed' && $booking ? $booking->customerStatus() : $this->status;
        $statusLabel = $customerStatus === 'to-pay' ? 'To Pay' : ucfirst($customerStatus);
        $message = (new MailMessage)
            ->subject('Booking #'.$this->bookingId.' - '.$statusLabel)
            ->line('Your booking for '.$this->resourceName.' is '.$statusLabel.'.')
            ->line('Check-in: '.$this->checkIn)
            ->line('Check-out: '.$this->checkOut)
            ->line('Please contact the resort if you need assistance.');

        $reservationPath = $booking?->notificationCustomer()
            ? route('bookings.show', $booking, false)
            : route('customer.reservation', [], false);
        $reservationUrl = rtrim((string) config('app.url'), '/').$reservationPath;
        if ($booking) {
            $message->line('Booking reference: '.$booking->reference)
                ->action('Open your reservation', $reservationUrl);
        }

        if ($this->status === 'pending') {
            $message->line('Your booking request was received and is awaiting staff confirmation. Payment instructions will be sent after confirmation.');
        }

        if ($this->status !== 'confirmed') {
            return $message;
        }

        if (! $booking) {
            return $message;
        }

        if ($booking->payment_method === 'cash') {
            return $message
                ->line('Your selected payment method is cash at the resort. Please settle the amount due with the front desk.');
        }

        if (! in_array($booking->payment_method, ['gcash', 'bank_transfer'], true)) {
            return $message->action('Open your reservation', $reservationUrl);
        }

        $paid = (float) $booking->payments()->where('status', 'paid')->sum('amount');
        $balance = max(0, (float) $booking->total_amount - $paid);
        $method = $booking->payment_method === 'gcash' ? 'GCash' : 'bank transfer';
        $message->subject(($customerStatus === 'to-pay' ? 'Booking approved - To Pay' : 'Booking confirmed').($balance > 0 ? ' - Please pay now' : '').' - '.$booking->reference);
        if ($balance > 0) {
            $message->line(($customerStatus === 'to-pay' ? 'Your booking has been approved. Status: To Pay.' : 'Your booking has been confirmed.').' Please pay now using '.$method.'.')
                ->line('Remaining balance: PHP '.number_format($balance, 2))
                ->line('Open your booking to view payment instructions and submit your payment proof.');
        } else {
            return $message->line('Your booking is fully paid. No further payment is required.');
        }

        if (app(PayMongoCheckoutService::class)->isConfigured()) {
            return $message->action('Open your reservation', $reservationUrl);
        }

        $account = ResortSetting::paymentAccount($booking->payment_method);
        if (filled($account['account_name'] ?? null) && filled($account['number'] ?? null)) {
            $message->line('Account name: '.$account['account_name']);
            if (filled($account['bank_name'] ?? null)) {
                $message->line('Bank: '.$account['bank_name']);
            }
            $message->line('Account number: '.$account['number']);
            if (filled($account['qr_path'] ?? null)) {
                $message->line(($booking->payment_method === 'gcash' ? 'GCash' : 'Bank transfer').' QR code: '.Storage::disk('public')->url($account['qr_path']));
            }
            $settings = ResortSetting::values();
            $contact = collect([$settings['contact_email'] ?? null, $settings['contact_phone'] ?? null])->filter()->implode(' / ');
            $message->line('After transferring, send your receipt and booking reference'.($contact ? ' to '.$contact : ' to the resort using its published contact information').'. Staff will verify the transfer and record it before the system shows the payment as paid.');
        } else {
            $message->line('The resort has not configured payment details for this method yet. Contact the resort using its published contact information before transferring money.');
        }

        return $message->action('Open your reservation', $reservationUrl);
    }

    public function failed(\Throwable $exception): void
    {
        if ($this->deliveryId) {
            NotificationDelivery::whereKey($this->deliveryId)->update(['status' => 'failed', 'error' => 'Mail transport failed. Check protected server logs and configuration.']);
        }
    }
}
