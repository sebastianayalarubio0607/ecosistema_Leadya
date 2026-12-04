<?php

namespace App\Providers;

use App\Models\MetaAdAccount;
use App\Models\MetaPage;
use App\Models\MetaWhatsapp;
use App\Observers\MetaAdAccountObserver;
use App\Observers\MetaPageObserver;
use App\Observers\MetaWhatsappObserver;
use App\Services\AccessControl\UserActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Livewire\Livewire::addPersistentMiddleware([\App\Http\Middleware\AuthorizeWebPermission::class]);
        MetaAdAccount::observe(MetaAdAccountObserver::class);
        MetaPage::observe(MetaPageObserver::class);
        MetaWhatsapp::observe(MetaWhatsappObserver::class);

        foreach (['created' => 'crear', 'updated' => 'actualizar', 'deleted' => 'eliminar'] as $event => $action) {
            Event::listen("eloquent.{$event}: *", function (string $eventName, array $models) use ($action): void {
                $model = $models[0] ?? null;
                if (! $model instanceof Model) {
                    return;
                }

                $fields = match ($action) {
                    'crear' => array_keys($model->getAttributes()),
                    'actualizar' => array_keys($model->getChanges()),
                    default => [],
                };

                app(UserActivityLogger::class)->recordModelMutation($action, $model, $fields);
            });
        }
    }
}
