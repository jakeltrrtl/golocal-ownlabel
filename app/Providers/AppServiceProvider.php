<?php

namespace App\Providers;

use Anthropic\Client;
use App\Contracts\DesignAi;
use App\Models\User;
use App\Services\Ai\ClaudeClient;
use App\Services\Ai\ClaudeDesignAi;
use App\Services\Ai\FakeDesignAi;
use Carbon\CarbonImmutable;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ClaudeClient::class, function () {
            $timeout = (int) config('ownlabel.ai.timeout', 900);

            $client = new Client(
                apiKey: config('services.anthropic.key') ?: null,
                requestOptions: [
                    // Long artwork responses stream for minutes; stall after 5 minutes of silence.
                    'streamingTransporter' => new GuzzleClient(['timeout' => $timeout, 'read_timeout' => 300, 'stream' => true]),
                    'maxRetries' => 2,
                ],
            );

            return new ClaudeClient($client, (string) config('ownlabel.ai.model'), (string) config('ownlabel.ai.speed', 'standard'));
        });

        $this->app->bind(DesignAi::class, fn ($app) => config('ownlabel.ai.driver') === 'fake'
            ? $app->make(FakeDesignAi::class)
            : $app->make(ClaudeDesignAi::class));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Directors run the platform: forms, journeys, users and media approval.
        Gate::define('manage-platform', fn (User $user) => $user->isDirector());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
