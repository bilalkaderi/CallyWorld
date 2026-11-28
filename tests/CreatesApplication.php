<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;

trait CreatesApplication
{
    /**
     * Creates the application.
     *
     * @return \Illuminate\Foundation\Application
     */
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // The feature tests wipe the database. With a cached config (php artisan
        // config:cache) the DB_DATABASE from phpunit.xml is ignored, so refuse
        // to run rather than wipe the real database.
        $database = $app['config']->get('database.connections.'.$app['config']->get('database.default').'.database');
        if ($database !== 'callyworld_test') {
            throw new \RuntimeException(
                "Tests must run against the callyworld_test database, not [{$database}]. Run php artisan config:clear first."
            );
        }

        return $app;
    }
}
