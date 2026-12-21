<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Directors invite people and set their role: Director, Supplier or MNGP.
 * There is no public sign-up.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'role' => ['nullable', Rule::enum(UserRole::class)],
        ]);

        return Inertia::render('admin/users', [
            'users' => User::query()
                ->with('company')
                ->withCount(['projects', 'actionItems as open_flags_count' => fn (Builder $q) => $q->whereNull('resolved_at')])
                ->when($filters['role'] ?? null, fn (Builder $q, $role) => $q->where('role', $role))
                ->when(filled($filters['q'] ?? null), fn (Builder $q) => $q->where(fn (Builder $s) => $s
                    ->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('email', 'like', '%'.$filters['q'].'%')))
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => [
                    ...$user->toSummary(),
                    'company_id' => $user->company_id,
                    'job_title' => $user->job_title,
                    'projects_count' => $user->projects_count,
                    'open_flags_count' => $user->open_flags_count,
                    'created_at' => $user->created_at?->toIso8601String(),
                ]),
            'filters' => array_filter($filters),
            'roles' => array_map(fn (UserRole $role) => ['value' => $role->value, 'label' => $role->label(), 'description' => $role->description()], UserRole::cases()),
            'companies' => Company::query()->orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $user = User::create([...$data, 'password' => Str::password(32)]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->sendInvite($user);

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && $data['role'] !== UserRole::Director->value) {
            throw ValidationException::withMessages(['role' => 'You can’t remove your own director access.']);
        }

        $user->update($data);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} updated."]);

        return back();
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'You can’t delete your own account here.']);
        }

        $user->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} removed."]);

        return back();
    }

    public function invite(User $user): RedirectResponse
    {
        $this->sendInvite($user);

        return back();
    }

    /**
     * Email a set-your-password link, and also hand the link to the director
     * so they can send it another way if email isn't set up yet.
     */
    private function sendInvite(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $url = route('password.reset', ['token' => $token, 'email' => $user->email]);

        $user->sendPasswordResetNotification($token);

        Inertia::flash('invite', ['name' => $user->name, 'email' => $user->email, 'url' => $url]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Invite sent to {$user->email}."]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role' => ['required', Rule::enum(UserRole::class)],
            'company_id' => ['nullable', 'integer', Rule::exists('companies', 'id')],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]);
    }
}
