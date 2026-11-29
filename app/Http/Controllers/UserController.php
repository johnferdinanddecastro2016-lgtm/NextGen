<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);
        $query = User::query();
        if ($request->user()->isManager()) {
            $query->whereIn('role', ['staff', 'user']);
        }
        if ($request->filled('q')) {
            $query->where(function ($query) use ($request): void {
                $query->where('name', 'like', '%'.$request->q.'%')->orWhere('username', 'like', '%'.$request->q.'%')->orWhere('email', 'like', '%'.$request->q.'%');
            });
        }

        return view('users.index', ['users' => $query->orderBy('role')->orderBy('name')->paginate(10)->withQueryString()]);
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('users.create');
    }

    public function edit(User $user): View
    {
        Gate::authorize('update', $user);

        return view('users.edit', compact('user'));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);
        $data = $request->validate($this->rules());
        abort_if($request->user()->isManager() && ! in_array($data['role'], ['staff', 'user'], true), 403);
        DB::transaction(function () use ($data, $request): void {
            $user = User::create([
                'name' => $data['name'],
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'is_active' => true,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
            ]);
            $this->record($request, $user, 'user_created');
        });

        return back()->with('status', 'Account created successfully.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeChange($request, $user);
        $data = $request->validate($this->rules($user));
        abort_if($request->user()->isManager() && in_array($data['role'], ['owner', 'manager'], true), 403);
        abort_if($user->isOwner() && $data['role'] !== 'owner', 403);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        DB::transaction(function () use ($request, $user, $data): void {
            $user->update($data);
            $this->revokeSessions($user);
            $this->record($request, $user, 'user_updated');
        });

        return back()->with('status', 'Account updated successfully.');
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        $this->authorizeChange($request, $user);
        $data = $request->validate(['role' => ['required', 'in:owner,manager,staff,user']]);
        abort_if($user->isOwner() || ($request->user()->isManager() && in_array($data['role'], ['owner', 'manager'], true)), 403);
        DB::transaction(function () use ($request, $user, $data): void {
            $user->update($data);
            $this->revokeSessions($user);
            $this->record($request, $user, 'user_role_updated');
        });

        return back()->with('status', 'User role updated successfully.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $this->authorizeChange($request, $user);
        abort_if($user->isOwner(), 403);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $user, $data): void {
            $user->update($data);
            $this->revokeSessions($user);
            $this->record($request, $user, $user->is_active ? 'user_reactivated' : 'user_deactivated');
        });

        return back()->with('status', $user->is_active ? 'Account reactivated.' : 'Account deactivated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->authorizeChange($request, $user);
        abort_if($user->isOwner(), 403);
        DB::transaction(function () use ($request, $user): void {
            $user->update(['is_active' => false]);
            $this->revokeSessions($user);
            $this->record($request, $user, 'user_deleted');
            $user->delete();
        });

        return back()->with('status', 'Account deleted. Existing booking and payment records were retained.');
    }

    private function authorizeChange(Request $request, User $user): void
    {
        Gate::authorize('update', $user);
        abort_if($request->user()->id === $user->id, 403, 'You cannot change your own account here.');
        abort_if($request->user()->isManager() && in_array($user->role, ['owner', 'manager'], true), 403);
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(?User $user = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:255', Rule::unique('users')->ignore($user)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:11', 'regex:/^[0-9]+$/'], 'address' => ['nullable', 'string', 'max:2000'],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', 'in:owner,manager,staff,user'],
        ];
    }

    private function revokeSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    private function record(Request $request, User $user, string $type): void
    {
        Activity::create(['user_id' => $request->user()->id, 'type' => $type, 'description' => 'Account #'.$user->id.' '.$type,
            'subject_type' => User::class, 'subject_id' => $user->id]);
    }
}
