<?php

namespace App\Providers;

use App\Contracts\AiSupportProvider;
use App\Contracts\DatabaseDumper;
use App\Contracts\DatabaseRestorer;
use App\Contracts\DistanceProvider;
use App\Services\Backup\MySqlDumper;
use App\Services\Backup\MySqlRestorer;
use App\Services\Chatbot\GeminiSupportProvider;
use App\Services\Chatbot\NullSupportProvider;
use App\Services\Chatbot\SupportKnowledge;
use App\Services\Distance\OsrmDistanceProvider;
use App\Services\Distance\SimulatorDistanceProvider;
use App\Services\Messaging\SimulatorChannelTransport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DistanceProvider::class, static function (): DistanceProvider {
            return config('support.integrations.maps.driver') === 'osrm'
                ? new OsrmDistanceProvider
                : new SimulatorDistanceProvider;
        });

        $this->app->bind(AiSupportProvider::class, static function (): AiSupportProvider {
            return config('support.ai_support.driver') === 'gemini'
                ? new GeminiSupportProvider
                : new NullSupportProvider(new SupportKnowledge);
        });

        // One simulator instance keeps outbound messages observable in tests.
        $this->app->singleton(SimulatorChannelTransport::class);

        $this->app->bind(DatabaseDumper::class, MySqlDumper::class);
        $this->app->bind(DatabaseRestorer::class, MySqlRestorer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The local WAMP MySQL 8.4 instance uses a 1000-byte index limit.
        // 100 utf8mb4 characters keep two-column string indexes under that limit.
        Schema::defaultStringLength(100);

        JsonResource::withoutWrapping();

        $this->configureDefaults();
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
