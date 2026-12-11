<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

class DatabaseSeeder extends Seeder
{
    /**
     * Base install: roles, admin, settings, menus, categories, core pages, forms, certificate template, badges.
     * Demo content (placeholder programmes, learners, orders) is seeded only outside production,
     * or with: php artisan db:seed --class=DemoContentSeeder
     */
    public function run(): void
    {
        Notification::fake();
        Mail::fake();

        $this->call([
            RolesAndAdminSeeder::class,
            SettingsSeeder::class,
            CatalogueSeeder::class,
            SiteContentSeeder::class,
        ]);

        if (! app()->isProduction()) {
            $this->call(DemoContentSeeder::class);
        }

        Cache::flush();
    }
}
