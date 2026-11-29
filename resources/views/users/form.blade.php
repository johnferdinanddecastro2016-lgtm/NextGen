@php($editing = isset($user))
@php($staffOnly = $staffOnly ?? false)
<form method="POST" action="{{ $editing ? route('users.update', $user) : route('users.store') }}" class="panel">
    @csrf
    @if($editing) @method('PUT') @endif
    <div class="panel-heading"><h2 class="panel-title">{{ $editing ? 'Account information' : ($staffOnly ? 'Staff account details' : 'New account') }}</h2></div>
    <div class="form-grid">
        @foreach($staffOnly && !$editing ? ['username' => 'Username', 'email' => 'Email address'] : ['name' => 'Full name', 'username' => 'Username', 'email' => 'Email address', 'phone' => 'Contact number', 'address' => 'Address'] as $field => $label)
            <div class="form-group">
                <label for="{{ $field }}">{{ $label }}</label>
                <input id="{{ $field }}" name="{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" value="{{ old($field, $user?->{$field} ?? '') }}" maxlength="{{ $field === 'address' ? 2000 : ($field === 'phone' ? 11 : 255) }}" class="input" @required(in_array($field, ['name', 'username', 'email'], true))>
                @error($field)<p class="text-xs text-red-700">{{ $message }}</p>@enderror
            </div>
        @endforeach
        @if($staffOnly && !$editing)
            <div class="form-group"><label>Role</label><div class="input">Staff</div></div>
        @else
            <div class="form-group">
            <label for="role">Role</label>
            <select id="role" name="role" required class="select">
                @foreach(auth()->user()->isOwner() ? ['staff', 'manager', 'user', 'owner'] : ['staff', 'user'] as $role)
                    <option value="{{ $role }}" @selected(old('role', $user?->role ?? 'staff') === $role)>{{ $role === 'owner' ? 'Owner / Admin' : ucfirst($role) }}</option>
                @endforeach
            </select>
            @error('role')<p class="text-xs text-red-700">{{ $message }}</p>@enderror
            </div>
        @endif
        <div class="form-group">
            <label for="password">{{ $editing ? 'New password (optional)' : 'Password' }}</label>
            <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" class="input" @required(!$editing)>
            <p class="text-xs text-slate-500">Use at least 12 characters. {{ $editing ? 'Leave blank to keep the current password.' : '' }}</p>
            @error('password')<p class="text-xs text-red-700">{{ $message }}</p>@enderror
        </div>
        <div class="form-group">
            <label for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="input" @required(!$editing)>
        </div>
    </div>
    <div class="form-actions mt-5"><button class="button button-success" type="submit"><x-icon name="check" /> {{ $staffOnly && !$editing ? 'Create Acc' : 'Save account' }}</button><a href="{{ route('users.index') }}" class="button button-danger-soft">Cancel</a></div>
</form>
