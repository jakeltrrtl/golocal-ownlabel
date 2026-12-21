<?php

namespace App\Http\Middleware;

use App\Enums\MediaStatus;
use App\Models\MediaAsset;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn () => $this->auth($request),
            'badges' => fn () => $request->user() ? [
                'inbox' => $request->user()->actionItems()->open()->count(),
                'unread' => $request->user()->unreadNotifications()->count(),
                'media_pending' => $request->user()->isDirector()
                    ? MediaAsset::query()->where('status', MediaStatus::Pending)->count()
                    : 0,
            ] : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auth(Request $request): array
    {
        $user = $request->user()?->loadMissing('company');

        return [
            'user' => $user ? [
                ...$user->only(['id', 'name', 'email', 'email_verified_at', 'created_at', 'updated_at', 'job_title']),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'role' => $user->role->value,
                'role_label' => $user->role->label(),
                'company' => $user->company?->name,
                'is_director' => $user->isDirector(),
            ] : null,
        ];
    }
}
