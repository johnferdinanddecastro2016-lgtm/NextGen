@extends('layouts.app')

@section('title', 'User Accounts')

@section('content')
<div class="page-wrap">
    <div class="welcome-row">
        <div>
            <div class="eyebrow">Access management</div>
            <h1 class="page-title">User accounts</h1>
            <div class="welcome-subtitle">Manage staff accounts and their access roles.</div>
        </div>
        <a href="{{ route('users.create') }}" class="button button-dark"><x-icon name="plus" /> Add account</a>
    </div>

    <form method="GET" class="panel filter-panel filter-panel-compact" style="margin-bottom:20px;">
        <div class="form-grid">
            <div class="form-group">
                <label for="q">Search users</label>
                <input id="q" type="text" name="q" value="{{ request('q') }}" class="input" placeholder="Search name, username, or email">
            </div>
            <div class="form-group" style="justify-content:flex-end;">
                <button type="submit" class="button button-secondary" style="margin-top:17px;">Search</button>
            </div>
        </div>
    </form>

    <div class="panel table-panel">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Username</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td><span class="list-title">{{ $user->name }}</span></td>
                        <td>{{ $user->username }}</td>
                        <td>{{ $user->email }}</td>
                        <td><span class="status-pill">{{ $user->role === 'owner' ? 'Admin' : ucfirst($user->role) }}</span></td>
                        <td><span class="status-pill {{ $user->is_active ? 'success' : 'danger' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>
                            @if (!$user->isOwner() && $user->id !== auth()->id() && (auth()->user()->isOwner() || !$user->isManager()))
                                <div class="flex flex-wrap gap-2">
                                    <a href="{{ route('users.edit', $user) }}" class="button button-warning"><x-icon name="edit" /> Edit account</a>
                                    <form method="POST" action="{{ route('users.update-status', $user) }}" onsubmit="return confirm('Change access for this account?')">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">
                                        <button type="submit" class="button {{ $user->is_active ? 'button-danger-soft' : 'button-success' }}"><x-icon name="{{ $user->is_active ? 'close' : 'check' }}" /> {{ $user->is_active ? 'Deactivate' : 'Reactivate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Delete this account? The user will lose access. Existing booking and payment records will be retained.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="button button-danger"><x-icon name="trash" /> Delete account</button>
                                    </form>
                                </div>
                            @else
                                <span class="text-xs text-slate-500">Protected account</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="text-align:center;padding:22px;color:#77847a;">No users found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top:16px;">{{ $users->withQueryString()->links() }}</div>
</div>
@endsection
