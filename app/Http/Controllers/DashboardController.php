<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Booking;
use App\Models\NotificationDelivery;
use App\Models\Payment;
use App\Models\Resource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $role = Auth::user()->role;

        return match ($role) {
            'owner' => $this->owner(),
            'manager' => $this->owner(),
            'staff' => $this->staff(),
            'user' => redirect()->route('resources.index'),
            default => redirect('/'),
        };
    }

    public function owner(): View
    {
        return view('dashboard.owner', $this->buildDashboardData());
    }

    public function staff(): View
    {
        if (Auth::user()->isManager()) {
            return $this->owner();
        }

        return view('dashboard.staff', $this->buildDashboardData());
    }

    public function reports(Request $request): View|StreamedResponse
    {
        $request->validate([
            'period' => ['nullable', 'in:daily,weekly,monthly'],
            'report_type' => ['nullable', 'in:summary,availability,bookings,revenue'],
            'from' => ['nullable', 'required_with:to', 'date_format:Y-m-d'],
            'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['nullable', 'in:csv'],
        ]);
        $data = $this->buildDashboardData();
        $data['reportType'] = $request->input('report_type') ?: 'summary';
        $bookings = Booking::query();
        $payments = Payment::where('status', 'paid');
        if ($request->filled('from')) {
            $bookings->whereDate('created_at', '>=', $request->from)->whereDate('created_at', '<=', $request->to);
            $payments->whereDate('paid_at', '>=', $request->from)->whereDate('paid_at', '<=', $request->to);
            $data['availableRooms'] = Resource::availableBetween($request->from, $request->to)->count();
            $data['bookedRooms'] = Resource::where('is_active', true)->whereHas('bookings', fn ($query) => $query->whereIn('status', ['confirmed', 'checked-in'])->overlapping($request->from, $request->to))->count();
        }
        $period = $request->input('period') ?: 'monthly';
        $expression = $this->periodExpression('paid_at', $period);
        $data['totalBookings'] = (clone $bookings)->count();
        $data['confirmedBookings'] = (clone $bookings)->where('status', 'confirmed')->count();
        $data['pendingBookings'] = (clone $bookings)->where('status', 'pending')->count();
        $data['totalRevenue'] = (clone $payments)->sum('amount');
        $data['monthlyRevenue'] = (clone $payments)->selectRaw($expression.' as month, SUM(amount) as revenue')->groupByRaw($expression)->orderBy('month')->get();
        $bookingExpression = $this->periodExpression('created_at', $period);
        $bookingReport = $bookings->selectRaw($bookingExpression.' as period, COUNT(*) as total')->groupByRaw($bookingExpression)->orderBy('period')->get();
        $data['bookingReport'] = $bookingReport;
        $data['availabilityReport'] = collect();
        if ($data['reportType'] === 'availability') {
            $from = $request->input('from') ?: today()->toDateString();
            $to = $request->input('to') ?: today()->addDay()->toDateString();
            $availableIds = Resource::availableBetween($from, $to)->pluck('id');
            $data['availabilityReport'] = Resource::where('is_active', true)->orderBy('name')->get()->map(fn (Resource $resource): array => [
                'name' => $resource->name, 'type' => $resource->type,
                'availability' => $availableIds->contains($resource->id) ? 'Available' : ($resource->status === 'maintenance' ? 'Maintenance' : 'Booked / reserved'),
            ]);
        }
        if ($request->input('format') === 'csv') {
            return response()->streamDownload(function () use ($data, $bookingReport): void {
                $stream = fopen('php://output', 'w');
                if ($data['reportType'] === 'availability') {
                    fputcsv($stream, ['Room / facility', 'Type', 'Availability'], ',', '"', '');
                    foreach ($data['availabilityReport'] as $row) {
                        fputcsv($stream, array_map(fn (string $value): string => preg_match('/^[=+@\-\t\r]/', $value) ? "'".$value : $value, $row), ',', '"', '');
                    }
                    fclose($stream);

                    return;
                }
                if ($data['reportType'] === 'bookings') {
                    fputcsv($stream, ['Period', 'Bookings'], ',', '"', '');
                    foreach ($bookingReport as $row) {
                        fputcsv($stream, [$row->period, $row->total], ',', '"', '');
                    }
                    fclose($stream);

                    return;
                }
                if ($data['reportType'] === 'revenue') {
                    fputcsv($stream, ['Period', 'Paid revenue'], ',', '"', '');
                    foreach ($data['monthlyRevenue'] as $row) {
                        fputcsv($stream, [$row->month, $row->revenue], ',', '"', '');
                    }
                    fclose($stream);

                    return;
                }
                fputcsv($stream, ['Metric', 'Value'], ',', '"', '');
                foreach (['totalBookings', 'confirmedBookings', 'pendingBookings', 'totalRevenue', 'availableRooms', 'bookedRooms'] as $metric) {
                    fputcsv($stream, [$metric, $data[$metric]], ',', '"', '');
                }
                fputcsv($stream, ['Period', 'Paid revenue'], ',', '"', '');
                foreach ($data['monthlyRevenue'] as $row) {
                    fputcsv($stream, [$row->month, $row->revenue], ',', '"', '');
                }
                fputcsv($stream, ['Period', 'Bookings'], ',', '"', '');
                foreach ($bookingReport as $row) {
                    fputcsv($stream, [$row->period, $row->total], ',', '"', '');
                }
                fclose($stream);
            }, 'resort-report-'.$period.'.csv', ['Content-Type' => 'text/csv']);
        }

        return view('dashboard.reports', $data);
    }

    private function periodExpression(string $column, string $period): string
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'mysql') {
            $format = match ($period) {
                'daily' => '%Y-%m-%d', 'weekly' => '%x-W%v', default => '%Y-%m'
            };

            return 'DATE_FORMAT('.$column.", '".$format."')";
        }
        if ($driver === 'pgsql') {
            $format = match ($period) {
                'daily' => 'YYYY-MM-DD', 'weekly' => 'IYYY-"W"IW', default => 'YYYY-MM'
            };

            return 'TO_CHAR('.$column.", '".$format."')";
        }
        $format = match ($period) {
            'daily' => '%Y-%m-%d', 'weekly' => '%G-W%V', default => '%Y-%m'
        };

        return "strftime('".$format."', ".$column.')';
    }

    public function activityLog(Request $request): View
    {
        $filters = $request->validate($this->logFilterRules($request));
        $activities = $this->filterLogDates(Activity::with('user'), $filters)
            ->latest('id')->paginate(10)->withQueryString();

        return view('dashboard.activity-log', compact('activities'));
    }

    public function notifications(Request $request): View
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'channel' => ['nullable', 'in:email,sms'],
            ...$this->logFilterRules($request),
        ]);
        $deliveries = $this->filterLogDates(NotificationDelivery::with('booking:id,reference'), $data)
            ->when($data['channel'] ?? null, fn ($query, $channel) => $query->whereIn('channel', $channel === 'email' ? ['mail', 'email'] : ['sms']))
            ->when($data['q'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('status', 'like', '%'.$search.'%')->orWhere('event', 'like', '%'.$search.'%')
                    ->orWhereHas('booking', fn ($booking) => $booking->where('reference', 'like', '%'.$search.'%'));
            }))->latest('id')->paginate(10)->withQueryString();
        $mailDriver = config('mail.default');
        $localMail = in_array($mailDriver, ['log', 'array'], true);
        $smsConfigured = config('sms.enabled') && filled(config('sms.account_sid')) && filled(config('sms.auth_token')) && filled(config('sms.from'));

        return view('dashboard.notifications', compact('deliveries', 'mailDriver', 'localMail', 'smsConfigured'));
    }

    /** @return array<string, array<int, mixed>> */
    private function logFilterRules(Request $request): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
        ];
    }

    /** @param array<string, mixed> $filters */
    private function filterLogDates(Builder $query, array $filters): Builder
    {
        if (! empty($filters['date_from'])) {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['date_from'])->startOfDay());
        }
        if (! empty($filters['date_to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($filters['date_to'])->addDay()->startOfDay());
        }

        return $query;
    }

    protected function buildDashboardData(): array
    {
        return [
            'totalRooms' => Resource::count(),
            'availableRooms' => Resource::available()->count(),
            'bookedRooms' => Resource::where('is_active', true)->whereHas('bookings', fn ($query) => $query->whereIn('status', ['confirmed', 'checked-in'])->overlapping(today()->toDateString(), today()->addDay()->toDateString()))->count(),
            'totalBookings' => Booking::count(),
            'pendingBookings' => Booking::where('status', 'pending')->count(),
            'confirmedBookings' => Booking::where('status', 'confirmed')->count(),
            'cancelledBookings' => Booking::where('status', 'cancelled')->count(),
            'totalRevenue' => Payment::where('status', 'paid')->sum('amount'),
            'todayBookings' => Booking::whereDate('created_at', today())->count(),
            'recentTransactions' => Payment::with('booking')->latest()->take(6)->get(),
            'recentActivities' => Activity::with('user')->latest()->take(8)->get(),
            'recentBookings' => Booking::with('resource')->latest()->take(5)->get(),
            'monthlyRevenue' => Payment::where('status', 'paid')
                ->selectRaw($this->periodExpression('paid_at', 'monthly').' as month, SUM(amount) as revenue')
                ->groupByRaw($this->periodExpression('paid_at', 'monthly'))->orderByDesc('month')->limit(6)->get()->reverse()->values(),
            'statusCounts' => Booking::selectRaw('status, COUNT(*) as total')->groupBy('status')->get(),
        ];
    }
}
