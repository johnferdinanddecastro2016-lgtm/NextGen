<?php

namespace App\Http\Controllers;

use App\BookingWorkflow;
use App\Models\Booking;
use App\Models\ResortSetting;
use App\Models\Resource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function book(Request $request): View
    {
        $request->validate(['resource_id' => ['nullable', 'integer', 'exists:resources,id']]);

        return view('bookings.create', [
            'selfBooking' => true,
            'resources' => Resource::where('is_active', true)->whereIn('status', ['available', 'booked'])->orderBy('name')->get(),
            'selectedResourceId' => $request->integer('resource_id'),
            'policies' => ResortSetting::values(),
            'guest' => $request->user()?->isUser() ? $request->user() : null,
        ]);
    }

    public function requestBooking(Request $request, BookingWorkflow $workflow): RedirectResponse
    {
        $rules = PublicBookingController::rules();
        unset($rules['customer_id'], $rules['customer_user_id']);
        $booking = $workflow->createForCustomer($request->validate($rules), $request->user());
        $request->session()->put('guest_reservation_id', $booking->id);

        return redirect()->route('customer.reservation')->with('status', 'Booking '.$booking->reference.' submitted. Your booking is awaiting staff confirmation. We will email payment instructions after confirmation.');
    }

    public function show(Resource $resource): View
    {
        abort_unless($resource->is_active, 404);
        $resource->load(['images', 'availabilityBookings']);

        return view('customer.show', ['resource' => $resource, 'policies' => ResortSetting::values()]);
    }

    public function reservation(Request $request): View
    {
        $booking = $request->session()->has('guest_reservation_id') ? Booking::with('resource')->find($request->session()->get('guest_reservation_id')) : null;

        return view('customer.reservation', ['booking' => $booking, 'notice' => session('status')]);
    }

    public function lookup(Request $request): RedirectResponse
    {
        $booking = $this->verifyBooking($request);

        $request->session()->put('guest_reservation_id', $booking->id);

        return to_route('customer.reservation');
    }

    public function change(Request $request, BookingWorkflow $workflow): RedirectResponse
    {
        $booking = $this->verifyBooking($request);
        $data = $request->validate([
            'action' => ['required', 'in:cancel,reschedule'],
            'check_in' => ['required_if:action,reschedule', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'check_out' => ['required_if:action,reschedule', 'nullable', 'date_format:Y-m-d', 'after_or_equal:check_in'],
        ]);
        $workflow->update($booking, $data['action'] === 'cancel' ? ['status' => 'cancelled'] : ['check_in' => $data['check_in'], 'check_out' => $data['check_out']], null);

        $request->session()->put('guest_reservation_id', $booking->id);

        return to_route('customer.reservation')->with('status', 'Your booking was '.($data['action'] === 'cancel' ? 'cancelled' : 'rescheduled').'.');
    }

    private function verifyBooking(Request $request): Booking
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:40'], 'phone' => ['required', 'string', 'max:40']]);
        $booking = Booking::with('resource')->where('reference', $data['reference'])->first();
        $normalize = static function (string $phone): string {
            $digits = preg_replace('/\D/', '', $phone);

            return strlen($digits) === 12 && str_starts_with($digits, '63') ? '0'.substr($digits, 2) : $digits;
        };
        abort_unless($booking && filled($booking->guest_phone) && hash_equals($normalize($booking->guest_phone), $normalize($data['phone'])), 404, 'Booking not found. Check your reference and registered contact number.');

        return $booking;
    }
}
