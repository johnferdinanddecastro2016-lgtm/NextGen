<?php

namespace App\Providers;

use App\BookingStatusNotification;
use App\Models\NotificationDelivery;
use App\Services\BrevoTransport;
use App\Services\EmailJsTransport;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('brevo', fn (array $config): BrevoTransport => new BrevoTransport((string) config('services.brevo.key')));
        Mail::extend('emailjs', fn (array $config): EmailJsTransport => new EmailJsTransport(
            (string) config('services.emailjs.service_id'),
            (string) config('services.emailjs.template_id'),
            (string) config('services.emailjs.public_key'),
            (string) config('services.emailjs.private_key'),
        ));

        DB::prohibitDestructiveCommands(app()->isProduction());
        Queue::looping(function (): void {
            Cache::put('operations:queue_heartbeat', now()->timestamp, now()->addMinutes(10));
        });
        Event::listen(DiagnosingHealth::class, function (): void {
            DB::connection()->select('SELECT 1');
        });
        View::composer('layouts.app', function (\Illuminate\View\View $view): void {
            $user = Auth::user();
            $view->with('unreadCustomerNotifications', $user?->isUser() ? $user->notifications()->where('title', 'Booking confirmed')->where('is_read', false)->count() : 0);
            $view->with('unreadPayments', $user && in_array($user->role, ['owner', 'manager', 'staff'], true) ? $user->unreadPaymentsCount() : 0);
        });
        Event::listen(NotificationSent::class, function ($event): void {
            $notification = $event->notification;
            if ($notification instanceof BookingStatusNotification && $notification->deliveryId) {
                $transport = config('mail.mailers.'.config('mail.default').'.transport');
                $localTransport = in_array($transport, ['log', 'array'], true);
                $compositeTransport = in_array($transport, ['failover', 'roundrobin'], true);
                NotificationDelivery::whereKey($notification->deliveryId)->update([
                    'status' => $localTransport ? 'not_configured' : ($compositeTransport ? 'outcome_unknown' : 'accepted_by_transport'),
                    'error' => $localTransport ? 'Local mail transport only; no external delivery attempted.' : ($compositeTransport ? 'Composite mail transport used. Verify external acceptance with the provider before resending.' : null),
                ]);
            }
        });
    }
}
