<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Resource;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class BookingSeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::where('role', 'owner')->first();
        $resource1 = Resource::where('name', 'Ocean View Deluxe')->first();
        $resource2 = Resource::where('name', 'Garden Family Suite')->first();
        $resource3 = Resource::where('name', 'Laguna Suite')->first();

        $bookings = [
            [
                'resource_id' => $resource1?->id ?? 1,
                'guest_name' => 'Maria Santos',
                'guest_email' => 'maria@example.com',
                'guest_phone' => '09170001111',
                'check_in' => Carbon::today()->subDays(2),
                'check_out' => Carbon::today()->addDays(3),
                'status' => 'confirmed',
                'total_amount' => 12600,
                'deposit_amount' => 4200,
                'source' => 'online',
                'notes' => 'Illustrative development stay with breakfast plan.',
                'created_by' => $owner?->id,
            ],
            [
                'resource_id' => $resource2?->id ?? 2,
                'guest_name' => 'Luis Cruz',
                'guest_email' => 'luis@example.com',
                'guest_phone' => '09170002222',
                'check_in' => Carbon::today()->addDays(1),
                'check_out' => Carbon::today()->addDays(4),
                'status' => 'pending',
                'total_amount' => 16800,
                'deposit_amount' => 5600,
                'source' => 'walkin',
                'notes' => 'Family booking needs confirmation.',
                'created_by' => $owner?->id,
            ],
            [
                'resource_id' => $resource3?->id ?? 3,
                'guest_name' => 'Nina Reyes',
                'guest_email' => 'nina@example.com',
                'guest_phone' => '09170003333',
                'check_in' => Carbon::today()->subDays(7),
                'check_out' => Carbon::today()->subDays(5),
                'status' => 'cancelled',
                'total_amount' => 13600,
                'deposit_amount' => 6800,
                'source' => 'online',
                'notes' => 'Cancelled due to weather advisory.',
                'created_by' => $owner?->id,
            ],
        ];

        foreach ($bookings as $bookingData) {
            $days = max(1, Carbon::parse($bookingData['check_in'])->diffInDays(Carbon::parse($bookingData['check_out'])));
            $bookingData['total_amount'] = round((float) Resource::findOrFail($bookingData['resource_id'])->rate * $days, 2);
            $bookingData['deposit_amount'] = round($bookingData['total_amount'] * config('resort.deposit_percentage') / 100, 2);
            $customer = Customer::firstOrCreate(['email' => $bookingData['guest_email']], ['name' => $bookingData['guest_name'], 'phone' => $bookingData['guest_phone']]);
            $bookingData['customer_id'] = $customer->id;
            $booking = Booking::firstOrCreate(
                [
                    'resource_id' => $bookingData['resource_id'],
                    'guest_email' => $bookingData['guest_email'],
                    'check_in' => $bookingData['check_in'],
                ],
                $bookingData
            );

            if ($booking->status === 'confirmed' || $booking->status === 'pending') {
                Payment::firstOrCreate(
                    ['booking_id' => $booking->id, 'status' => 'paid'],
                    [
                        'amount' => $booking->deposit_amount,
                        'method' => 'cash',
                        'status' => 'paid',
                        'paid_at' => Carbon::today()->subDay(),
                        'notes' => 'Initial payment received.',
                    ]
                );
            }
        }
    }
}
