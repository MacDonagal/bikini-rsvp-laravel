<?php

namespace App\Providers;

use App\Support\Site;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Mêmes garde-fous que la version Python : pas de démarrage avec des secrets faibles.
        if (! $this->app->runningInConsole()) {
            if (strlen((string) config('app.key')) < 32) {
                throw new RuntimeException('Définissez APP_KEY (php artisan key:generate).');
            }
            $password = (string) config('bikini.admin_password');
            if (strlen($password) < 12 || $password === 'change-moi-maintenant') {
                throw new RuntimeException("Définissez ADMIN_PASSWORD avec un mot de passe unique d'au moins 12 caractères.");
            }
        }

        View::composer('*', function ($view) {
            foreach (Site::viewDefaults() as $key => $value) {
                if (! array_key_exists($key, $view->getData())) {
                    $view->with($key, $value);
                }
            }
        });
    }
}
