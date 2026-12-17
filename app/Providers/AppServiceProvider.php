<?php

namespace App\Providers;

use App\Services\Bunny\Bunny;
use App\Services\Bunny\HybridDisk;
use App\Services\Certificates\CertificateSigner;
use App\Services\Certificates\LocalSigner;
use App\Services\Certificates\PrivySealSigner;
use App\Services\Commerce\CartService;
use App\Services\StaffAlerts;
use App\Support\AlertHooks;
use App\Support\PendingMigrations;
use Filament\Forms\Components\FileUpload;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CartService::class);
        $this->app->singleton(StaffAlerts::class);

        // Files may live at Bunny, see System, Bunny. Without its details these are ordinary folders.
        $this->callAfterResolving('filesystem', function ($files) {
            $files->extend('local', function ($app, array $config) use ($files) {
                $name = $config['name'] ?? 'local';
                $disk = $files->createLocalDriver($config, $name);
                $zone = isset($config['name']) ? rescue(fn () => Bunny::zone($name), null, false) : null;

                return $zone ? HybridDisk::make($disk->getAdapter(), $zone, $name, $config) : $disk;
            });
        });

        $this->app->bind(CertificateSigner::class, function () {
            $c = config('services.privyseal');

            return ($c['driver'] ?? 'local') === 'privyseal' && ! empty($c['api_key'])
                ? new PrivySealSigner((string) $c['base_url'], (string) $c['api_key'])
                : new LocalSigner;
        });
    }

    public function boot(): void
    {
        // Livewire stops every upload above 12 MB by default, below what our file fields allow (50 MB)
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:51200'], 'livewire.temporary_file_upload.max_upload_time' => 15]);

        if (! $this->app->runningInConsole()) {
            $this->app->booted(fn () => PendingMigrations::run());
        }

        // The upload field reads existing files with a script, which a browser only allows from our own address
        FileUpload::configureUsing(fn (FileUpload $field) => $field->getUploadedFileUsing(function (FileUpload $component, string $file, $storedFileNames) {
            $info = $component->getUploadedFile($file, $storedFileNames);
            $cdn = Bunny::cdn();

            return $info && $cdn && str_starts_with((string) $info['url'], $cdn.'/') ? ['url' => route('admin.file', ['path' => $file])] + $info : $info;
        }));

        Paginator::defaultView('components.pagination');

        // Admins can do everything
        Gate::before(fn ($user) => $user->hasRole('admin') ? true : null);

        Event::listen(Login::class, function (Login $e) {
            $e->user->forceFill(['last_login_at' => now(), 'active_session_id' => session()->getId()])->saveQuietly();
            $old = session()->pull('guest_session_id');
            if ($old) {
                app(CartService::class)->mergeGuestCart($old, $e->user->id);
            }
        });

        AlertHooks::register(); // emails to ACPM staff, see System, Notifications

        View::composer(['components.layout.*', 'layouts.*'], function ($view) {
            $view->with('cartCount', rescue(fn () => app(CartService::class)->count(), 0, false));
        });
    }
}
