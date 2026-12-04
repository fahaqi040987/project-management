<?php

namespace App\Providers;

use App\Events\ProjectMemberAttached;
use App\Events\ProjectMemberDetached;
use App\Listeners\SendProjectAssignmentNotification;
use App\Listeners\SendProjectRemovalNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event to listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        ProjectMemberAttached::class => [
            SendProjectAssignmentNotification::class,
        ],
        ProjectMemberDetached::class => [
            SendProjectRemovalNotification::class,
        ],
    ];

    public function register(): void
    {
        static::disableEventDiscovery();
        parent::register();
    }

    /**
     * Register any events for your application.
     */
    public function boot(): void
    {
        //
    }

    /**
     * Determine if events should be automatically discovered.
     */
    public function shouldDiscoverEvents(): bool
    {
        return false;
    }

    /**
     * Laravel 12 sudah mendaftarkan Illuminate\Foundation\Support\Providers\EventServiceProvider
     * secara otomatis (Application::configure()->withEvents()) dan provider itu juga memasang
     * listener SendEmailVerificationNotification. Karena provider ini adalah subclass-nya,
     * tanpa override listener tersebut terdaftar DUA kali dan user menerima 2 email verifikasi.
     */
    protected function configureEmailVerification()
    {
        //
    }
}
