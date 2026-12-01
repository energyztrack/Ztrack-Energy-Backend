<?php

namespace App\Providers;

use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectSubsidyAndCollection;
use App\Observers\ProjectEquipmentSerialObserver;
use App\Observers\ProjectSubsidyAndCollectionObserver;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
    ];

    public function boot()
    {
        ProjectEquipmentSerial::observe(ProjectEquipmentSerialObserver::class);
        ProjectSubsidyAndCollection::observe(ProjectSubsidyAndCollectionObserver::class);
    }

    public function shouldDiscoverEvents()
    {
        return false;
    }
}
