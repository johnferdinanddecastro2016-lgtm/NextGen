@extends('layouts.app')

@section('title', 'GCash & Bank Settings')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Owner settings</div>
            <h1 class="page-title">GCash &amp; Bank Settings</h1>
            <div class="welcome-subtitle">Add the account information customers need to pay without contacting the resort.</div>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <form action="{{ route('settings.gcash.update') }}" method="POST" enctype="multipart/form-data" class="panel flex flex-col gap-5">
            @csrf
            @method('PUT')
            <div class="panel-heading"><h2 class="panel-title">GCash details</h2></div>

            <div class="form-group">
                <label for="gcash_account_name">GCash account name *</label>
                <input id="gcash_account_name" name="gcash_account_name" type="text" maxlength="255" required value="{{ old('gcash_account_name', $account['account_name']) }}" class="input" autocomplete="name">
                @error('gcash_account_name')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="form-group">
                <label for="gcash_number">GCash mobile number *</label>
                <input id="gcash_number" name="gcash_number" type="tel" maxlength="40" required value="{{ old('gcash_number', $account['number']) }}" class="input" autocomplete="tel" placeholder="09XX XXX XXXX">
                <p class="mt-1 text-xs text-slate-500">Use the number customers should pay. It will be visible on confirmed bookings.</p>
                @error('gcash_number')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>

            <div class="form-group">
                <label for="gcash_qr">GCash QR image</label>
                <input id="gcash_qr" name="gcash_qr" type="file" accept="image/jpeg,image/png,image/webp" class="input">
                <p class="mt-1 text-xs text-slate-500">JPG, PNG, or WebP, up to 4 MB. Uploading a new QR replaces the current one.</p>
                @error('gcash_qr')<p class="text-xs text-red-700" role="alert">{{ $message }}</p>@enderror
            </div>

            @if (filled($account['qr_path']))
                <div class="flex flex-wrap items-start gap-4 rounded-xl border border-slate-200 p-4">
                    <img src="{{ Storage::disk('public')->url($account['qr_path']) }}" alt="Current resort GCash QR code" class="h-40 w-40 rounded-lg border border-slate-200 bg-white object-contain p-2">
                    <label class="mt-2 flex items-center gap-2 text-sm text-red-700">
                        <input type="checkbox" name="remove_qr" value="1" @checked(old('remove_qr'))>
                        Remove current QR image
                    </label>
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5">
                <button type="submit" class="button button-success"><x-icon name="check" /> Save GCash details</button>
                <a href="{{ route('owner.dashboard') }}" class="button button-secondary">Back to dashboard</a>
            </div>
        </form>

    <section id="bank-settings" class="scroll-mt-24">
        <form action="{{ route('settings.bank.update') }}" method="POST" enctype="multipart/form-data" class="panel flex flex-col gap-5">
            @csrf @method('PUT')
            <div class="panel-heading"><h2 class="panel-title">Bank transfer details</h2></div>
            <div class="flex flex-col gap-5">
                <div class="form-group"><label for="bank_name">Bank name *</label><input id="bank_name" name="bank_name" required maxlength="255" value="{{ old('bank_name', $bankAccount['bank_name']) }}" class="input" placeholder="e.g. BDO, BPI, or Metrobank">@error('bank_name')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                <div class="form-group"><label for="bank_account_name">Account name *</label><input id="bank_account_name" name="bank_account_name" required maxlength="255" value="{{ old('bank_account_name', $bankAccount['account_name']) }}" class="input">@error('bank_account_name')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                <div class="form-group"><label for="bank_account_number">Account number *</label><input id="bank_account_number" name="bank_account_number" required maxlength="80" inputmode="numeric" value="{{ old('bank_account_number', $bankAccount['number']) }}" class="input">@error('bank_account_number')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
                <div class="form-group"><label for="bank_qr">Bank QR image</label><input id="bank_qr" name="bank_qr" type="file" accept="image/jpeg,image/png,image/webp" class="input"><p class="text-xs text-slate-500">JPG, PNG, or WebP, up to 4 MB. A new QR replaces the current image.</p>@error('bank_qr')<p class="text-xs text-red-700">{{ $message }}</p>@enderror</div>
            </div>
            @if (filled($bankAccount['qr_path']))
                <div class="flex flex-wrap items-start gap-4 rounded-xl border border-slate-200 p-4"><img src="{{ Storage::disk('public')->url($bankAccount['qr_path']) }}" alt="Current resort bank QR code" class="h-40 w-40 rounded-lg border border-slate-200 bg-white object-contain p-2"><label class="mt-2 flex items-center gap-2 text-sm text-red-700"><input type="checkbox" name="remove_bank_qr" value="1" @checked(old('remove_bank_qr'))>Remove current bank QR image</label></div>
            @endif
            <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-5"><button class="button button-success" type="submit"><x-icon name="check" /> Save bank details</button></div>
        </form>
    </section>
    </div>
</div>
@endsection
