<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use LogicException;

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
        if (!$this->app->environment('testing')) {
            return;
        }

        DB::extend('sqlite', static function (array $config, string $name) {
            if (($config['database'] ?? null) !== ':memory:' || !empty($config['url'])) {
                throw new LogicException('Only the disposable in-memory SQLite database is allowed during tests.');
            }

            return app('db.factory')->make($config, $name);
        });

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $driver) {
            DB::extend($driver, static function (array $config, string $name): never {
                throw new LogicException('External database connections are disabled during tests.');
            });
        }
    }
}
