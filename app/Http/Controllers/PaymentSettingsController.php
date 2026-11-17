<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\ResortSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class PaymentSettingsController extends Controller
{
    public function edit(): View
    {
        return view('settings.gcash', ['account' => ResortSetting::paymentAccount('gcash'), 'bankAccount' => ResortSetting::paymentAccount('bank_transfer')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'gcash_number' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\\-\\s]{7,40}$/'],
            'gcash_account_name' => ['required', 'string', 'max:255'],
            'gcash_qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_qr' => ['sometimes', 'boolean'],
        ]);

        return $this->saveAccount($request, ['gcash_number' => $data['gcash_number'], 'gcash_account_name' => $data['gcash_account_name']], 'gcash_qr', 'gcash_qr_path', 'remove_qr', 'GCash');
    }

    public function updateBank(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:255'],
            'bank_account_name' => ['required', 'string', 'max:255'],
            'bank_account_number' => ['required', 'string', 'max:80', 'regex:/^[0-9][0-9 -]{4,79}$/'],
            'bank_qr' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_bank_qr' => ['sometimes', 'boolean'],
        ]);

        return $this->saveAccount($request, ['bank_name' => $data['bank_name'], 'bank_account_name' => $data['bank_account_name'], 'bank_account_number' => $data['bank_account_number']], 'bank_qr', 'bank_qr_path', 'remove_bank_qr', 'Bank');
    }

    /** @param array<string, string> $values */
    private function saveAccount(Request $request, array $values, string $uploadField, string $qrKey, string $removeField, string $label): RedirectResponse
    {
        $oldQrPath = ResortSetting::where('key', $qrKey)->value('value');
        $newQrPath = $oldQrPath;
        if ($request->hasFile($uploadField)) {
            $newQrPath = $request->file($uploadField)->store('uploads/payment-accounts', 'public');
            if (! $newQrPath) {
                return back()->withErrors([$uploadField => 'The QR image could not be saved. Please try again.'])->withInput();
            }
        } elseif ($request->boolean($removeField)) {
            $newQrPath = null;
        }

        try {
            DB::transaction(function () use ($values, $qrKey, $newQrPath, $request, $label): void {
                foreach ($values + [$qrKey => $newQrPath ?? ''] as $key => $value) {
                    ResortSetting::updateOrCreate(['key' => $key], ['value' => $value]);
                }

                Activity::create([
                    'user_id' => $request->user()->id,
                    'type' => $label === 'GCash' ? 'gcash_settings_updated' : 'bank_settings_updated',
                    'description' => 'Updated resort '.$label.' payment details',
                    'subject_type' => ResortSetting::class,
                    'subject_id' => null,
                ]);
            });
        } catch (Throwable $exception) {
            if ($request->hasFile($uploadField) && $newQrPath !== $oldQrPath) {
                Storage::disk('public')->delete($newQrPath);
            }

            throw $exception;
        }

        if ($oldQrPath && $oldQrPath !== $newQrPath) {
            Storage::disk('public')->delete($oldQrPath);
        }

        return redirect(route('settings.gcash').($label === 'Bank' ? '#bank-settings' : ''))->with('status', $label.' account and QR settings saved. Customers can now see these details on confirmed bookings.');
    }
}
