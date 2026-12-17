<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Services\Bunny\Bunny;
use App\Services\Bunny\BunnyException;
use App\Services\Bunny\FileMover;
use App\Services\Bunny\VideoLibrary;
use App\Support\AlertHooks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Connection to ACPM's Bunny account, and moving the files that are still on the hosting. */
class BunnyStorage extends Page
{
    use AdminOnly;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowUp;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Bunny storage';

    protected static ?string $slug = 'bunny';

    public ?array $data = [];

    private const DEFAULTS = [
        'bunny_private_zone' => null, 'bunny_private_host' => 'jh.storage.bunnycdn.com', 'bunny_public_zone' => null, 'bunny_public_host' => 'jh.storage.bunnycdn.com',
        'bunny_cdn_host' => null, 'bunny_library_id' => null, 'bunny_on' => false,
    ];

    public function mount(): void
    {
        $this->form->fill(collect(self::DEFAULTS)->map(fn ($default, $key) => Setting::get($key, $default))->all());
    }

    public function form(Schema $schema): Schema
    {
        $secret = fn (string $name, string $label, string $where) => TextInput::make($name)->label($label)->password()->autocomplete('new-password')->maxLength(500)
            ->placeholder(fn () => Setting::get($name) ? 'Saved. Leave empty to keep it.' : null)->helperText($where);
        $zone = fn (string $kind, string $label) => TextInput::make("bunny_{$kind}_zone")->label($label)->maxLength(63)->regex('/^[A-Za-z0-9-]+$/');
        $region = fn (string $kind) => Select::make("bunny_{$kind}_host")->label('Main region')->options(Bunny::HOSTS)->selectablePlaceholder(false);

        return $schema->statePath('data')->components([
            Section::make('Private files')->description('Materials, certificates, invoices, assignments and backups. Do not connect a pull zone to this storage zone.')->columns(3)->schema([
                $zone('private', 'Storage zone name')->placeholder('acpm-private'), $region('private'), $secret('bunny_private_password', 'Password', 'In Bunny: the storage zone, Access.'),
            ]),
            Section::make('Public files')->description('Programme images, profile photos, logos and the media library.')->columns(3)->schema([
                $zone('public', 'Storage zone name')->placeholder('acpm-public'), $region('public'), $secret('bunny_public_password', 'Password', 'In Bunny: the storage zone, Access.'),
                TextInput::make('bunny_cdn_host')->label('Pull zone address')->placeholder('acpm-media.b-cdn.net')->maxLength(190)
                    ->dehydrateStateUsing(fn ($state) => Str::of((string) $state)->trim()->replaceMatches('#^https?://|/.*$#i', '')->lower()->toString() ?: null)
                    ->rule('regex:#^(https?://)?[A-Za-z0-9.-]+\.[A-Za-z]{2,}/?$#')->columnSpanFull(),
            ]),
            Section::make('Videos')->description('The quality is set under System, Settings, Videos.')->columns(3)->schema([
                TextInput::make('bunny_library_id')->label('Video library ID')->regex('/^\d+$/'),
                $secret('bunny_stream_key', 'API key', 'In Bunny: the video library, API.'),
                $secret('bunny_stream_token_key', 'Token authentication key', 'In Bunny: the video library, Security. This is a different key.'),
            ]),
            Section::make()->schema([
                Toggle::make('bunny_on')->label('Save new files at Bunny')->helperText('Both storage zones are tested before this switches on. If Bunny cannot be reached later, new files wait on the hosting and are sent afterwards.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')->keyBindings(['mod+s'])])]),
            View::make('filament.bunny-files')->visible(fn () => Bunny::zone('local') && Bunny::zone('public')),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('test')->label('Test connection')->icon(Heroicon::OutlinedSignal)->color('gray')->action('test')];
    }

    public function save(): void
    {
        $state = $this->form->getState();
        foreach (Bunny::DISKS as $disk => $kind) {
            $old = Setting::get("bunny_{$kind}_zone");
            if ($old && ($old !== ($state["bunny_{$kind}_zone"] ?? null) || Setting::get("bunny_{$kind}_host") !== $state["bunny_{$kind}_host"]) && StoredFile::where('disk', $disk)->exists()) {
                Notification::make()->title('Not saved')->body('Files are already stored in "'.e($old).'". Changing the zone or its region would make them disappear from the website.')->danger()->persistent()->send();

                return;
            }
        }
        AlertHooks::settings('Bunny settings', collect(self::DEFAULTS)->map(fn ($d, $k) => Setting::get($k, $d))->all() + array_fill_keys(Bunny::SECRETS, null), $state, url('/admin/bunny'));
        foreach (Bunny::SECRETS as $key) {
            filled($state[$key] ?? null) && Bunny::storeSecret($key, $state[$key]);
            $this->data[$key] = null;
        }
        $wanted = (bool) $state['bunny_on'];
        $wasOn = Bunny::on();
        foreach (array_keys(self::DEFAULTS) as $key) {
            Setting::put($key, is_string($state[$key] ?? null) ? trim($state[$key]) : ($state[$key] ?? null));
        }
        $problems = $wanted && ! $wasOn ? array_filter([$this->testZone('local'), $this->testZone('public')]) : [];
        $problems && Setting::put('bunny_on', false);
        Bunny::refresh();
        $this->data['bunny_on'] = $wanted && ! $problems;
        $problems
            ? Notification::make()->title('Saved, but not switched on')->body(implode('<br>', array_map('e', $problems)))->danger()->persistent()->send()
            : Notification::make()->title('Saved')->success()->send();
    }

    public function test(VideoLibrary $library): void
    {
        Bunny::refresh();
        $lines = ['Private files: '.($this->testZone('local') ?? 'working'), 'Public files: '.($this->testZone('public') ?? 'working')];
        try {
            $lines[] = 'Videos: working ('.$library->videos(1, 1)['total'].' found)'.(Bunny::secret('bunny_stream_token_key') === '' ? ', but the token authentication key is missing' : '');
        } catch (BunnyException $e) {
            $lines[] = 'Videos: '.$e->getMessage();
        }
        $good = count(preg_grep('/: working( \(\d+ found\))?$/', $lines));
        Notification::make()->title($good === 3 ? 'Bunny is connected' : ($good ? 'Partly connected' : 'Not connected'))
            ->body(implode('<br>', array_map('e', $lines)))->persistent()->{$good === 3 ? 'success' : ($good ? 'warning' : 'danger')}()->send();
    }

    /** Writes, reads and removes a small file. Null when all is well. */
    private function testZone(string $disk): ?string
    {
        $zone = Bunny::zone($disk);
        if (! $zone) {
            return ($disk === 'public' ? 'Public' : 'Private').' files: fill in and save all the details first.';
        }
        $text = 'ACPM connection test '.Str::random(20);
        $path = 'connection-test-'.Str::random(12).'.txt';
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $text);
        try {
            $zone->put($path, $stream, hash('sha256', $text), 'text/plain');
            if (stream_get_contents($zone->get($path)) !== $text) {
                return 'Bunny gave back a different file than we sent.';
            }
            if ($disk === 'public') {
                $res = rescue(fn () => Http::connectTimeout(6)->timeout(20)->get(Bunny::cdn().'/'.$path), null, false);
                if (! $res?->successful() || $res->body() !== $text) {
                    return 'The storage zone works, but '.Bunny::cdn().' does not show its files. Check that the pull zone is connected to this storage zone.';
                }
            }

            return null;
        } catch (BunnyException $e) {
            return $e->getMessage();
        } finally {
            $zone->delete($path);
        }
    }

    /** Numbers for the overview under the form. */
    public function overview(): array
    {
        $bunny = StoredFile::where('delete_pending', false)->selectRaw('count(*) as n, coalesce(sum(size), 0) as s')->first();

        return app(FileMover::class)->state() + ['bunny' => (int) $bunny->n, 'bunny_size' => (int) $bunny->s, 'old' => count($this->oldBackups()), 'old_size' => array_sum(array_map('filesize', $this->oldBackups()))];
    }

    /** One short step of "Move" or "Free up space"; the page calls it until nothing is left. */
    public function step(string $what): array
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($what, ['copy', 'free'], true), 422);
        set_time_limit(400);
        $result = app(FileMover::class)->{$what}();
        $state = $this->overview();
        $left = $state[$what === 'copy' ? 'waiting' : 'copied'];
        if ($left === 0 && ! $result['failed']) {
            Setting::put($what === 'copy' ? 'bunny_moved_at' : 'bunny_freed_at', now()->toIso8601String());
        }

        return $result + ['left' => $left, 'state' => $state];
    }

    public function deleteOldBackups(): array
    {
        abort_unless(static::canAccess(), 403);
        foreach ($this->oldBackups() as $file) {
            File::delete($file);
        }

        return $this->overview();
    }

    /** Daily copies of the whole website, which used to pile up on the hosting. */
    private function oldBackups(): array
    {
        return glob(config('filesystems.disks.local.root').'/'.config('app.name').'/*.zip') ?: [];
    }
}
