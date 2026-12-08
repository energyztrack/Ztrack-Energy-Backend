<?php

namespace App\Providers;

use App\Services\Telemetry\RequestTelemetryContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Model::preventLazyLoading(!app()->isProduction());

        config()->set(
            'firebase.projects.app.http_client_options.timeout',
            (float) env('FIREBASE_HTTP_CLIENT_TIMEOUT', 4.0)
        );

        // Failed queue jobs => critical log => Slack/Telegram alert channel in production
        Queue::failing(function (JobFailed $event): void {
            Log::critical('queue.job_failed', [
                'job' => $event->job->resolveName(),
                'queue' => $event->job->getQueue(),
                'connection' => $event->connectionName,
                'attempts' => $event->job->attempts(),
                'error' => $event->exception->getMessage(),
            ]);
        });

        DB::listen(function ($query): void {
            if (!app()->bound(RequestTelemetryContext::class)) {
                return;
            }

            /** @var RequestTelemetryContext $ctx */
            $ctx = app(RequestTelemetryContext::class);
            $ctx->recordQuery(
                (string) $query->sql,
                (float) $query->time,
                (int) config('telemetry.slow_query_threshold_ms', 100)
            );
        });
    }
}
