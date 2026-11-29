<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ResortSetting;
use App\Services\IntegrationReadiness;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ResortSettingsController extends Controller
{
    public function edit(IntegrationReadiness $readiness): View
    {
        return view('settings.resort', ['settings' => ResortSetting::values(), 'integrationChecks' => $readiness->checks(), 'productionChecks' => $readiness->productionChecks()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'resort_name' => ['required', 'string', 'max:255'], 'introduction' => ['required', 'string', 'max:5000'],
            'contact_phone' => ['required', 'string', 'max:11', 'regex:/^[0-9]+$/'], 'contact_email' => ['required', 'email', 'max:255'], 'address' => ['required', 'string', 'max:2000'],
            'check_in_time' => ['required', 'date_format:H:i'], 'check_out_time' => ['required', 'date_format:H:i'],
            'cancellation_notice_hours' => ['required', 'integer', 'between:0,8760'], 'reschedule_notice_hours' => ['required', 'integer', 'between:0,8760'],
            'booking_terms' => ['required', 'string', 'max:10000'], 'cancellation_policy' => ['required', 'string', 'max:10000'],
            'rescheduling_policy' => ['required', 'string', 'max:10000'], 'privacy_notice' => ['required', 'string', 'max:10000'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            foreach ($data as $key => $value) {
                ResortSetting::updateOrCreate(['key' => $key], ['value' => $value]);
            }
            Activity::create(['user_id' => $request->user()->id, 'type' => 'resort_settings_updated', 'description' => 'Updated resort contacts and booking policies', 'subject_type' => ResortSetting::class, 'subject_id' => null]);
        });

        return to_route('settings.resort')->with('status', 'Resort details and booking policies saved.');
    }
}
