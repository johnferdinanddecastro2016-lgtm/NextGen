<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerNotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->where('title', 'Booking confirmed')->with([
            'booking' => fn ($query) => $query->forCustomer($request->user())
                ->withSum(['payments as paid_amount' => fn ($payments) => $payments->where('status', 'paid')], 'amount')
                ->withSum(['payments as pending_amount' => fn ($payments) => $payments->where('status', 'pending')], 'amount'),
        ])->latest('id')->paginate(10)->withQueryString();

        return view('customer.notifications', compact('notifications'));
    }

    public function read(Request $request, Notification $notification): RedirectResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->update(['is_read' => true]);
        if ($notification->booking && $notification->booking->belongsToCustomer($request->user())) {
            return redirect(route('bookings.show', $notification->booking).'#booking-payment');
        }

        return to_route('customer.notifications');
    }
}
