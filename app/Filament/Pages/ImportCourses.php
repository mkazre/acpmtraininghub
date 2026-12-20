<?php

namespace App\Filament\Pages;

use App\Models\VideoFetch;
use App\Services\Bunny\VideoFetcher;
use App\Services\Bunny\VideoLibrary;
use App\Services\CoursePack;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Adds courses from a course file, and shows the videos Bunny is fetching for them. */
class ImportCourses extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 95;

    protected static ?string $title = 'Import courses';

    protected static ?string $slug = 'import-courses';

    public ?array $data = [];

    public ?array $result = null;

    public bool $checked = false;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('admin');
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Course file')->description('The file your developer sends you, ending in .json. Courses that are already on the website are left as they are.')->schema([
                FileUpload::make('file')->hiddenLabel()->maxSize(5120)->required()
                    ->disk('local')->directory(CoursePack::FOLDER)->visibility('private')->downloadable(false)->openable(false)
                    ->acceptedFileTypes(['application/json', 'text/plain', 'application/octet-stream'])
                    ->validationMessages(['required' => 'Please add the course file.'])
                    ->live()->afterStateUpdated(function () {
                        $this->checked = false;
                        $this->result = null;
                    }),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('check')
                ->footer([Actions::make([
                    Action::make('check')->label('Check the file')->submit('check')->color(fn () => $this->checked ? 'gray' : 'primary'),
                    Action::make('import')->label('Import now')->icon(Heroicon::OutlinedCheck)->visible(fn () => $this->checked)
                        ->requiresConfirmation()->modalHeading('Import these courses?')
                        ->modalDescription('They are added as drafts, which learners cannot see. Bunny then fetches the videos, and each course is published once its video is in place.')
                        ->action('import'),
                ])]),
            View::make('filament.import-courses'),
        ]);
    }

    public function check(CoursePack $pack): void
    {
        $this->result = $this->attempt($pack, true);
        $this->checked = (bool) $this->result;
    }

    public function import(CoursePack $pack, VideoFetcher $fetcher): void
    {
        if (! $this->checked || ! $this->result = $this->attempt($pack, false)) {
            return;
        }
        Storage::disk('local')->delete($this->file()); // it holds the quiz answers
        $this->checked = false;
        $this->form->fill();
        $fetcher->tick(20);
        Notification::make()->title('Imported')->body(VideoLibrary::ready() ? 'Bunny has been asked for the videos.' : 'Add the video library under System, Bunny storage so the videos can be fetched.')->success()->send();
    }

    public function checkVideos(VideoFetcher $fetcher): void
    {
        set_time_limit(120);
        if (! VideoLibrary::ready()) {
            Notification::make()->title('Add the video library under System, Bunny storage first.')->warning()->send();

            return;
        }
        $fetcher->tick(20);
        Notification::make()->title('Checked with Bunny')->success()->send();
    }

    public function retry(int $id): void
    {
        VideoFetch::whereKey($id)->where('status', 'failed')->update(['status' => 'waiting', 'tries' => 0, 'message' => null, 'guid' => null]);
        $this->checkVideos(app(VideoFetcher::class));
    }

    public function videoFetches(): Collection
    {
        return VideoFetch::with('lesson.course')->latest('id')->take(100)->get();
    }

    private function attempt(CoursePack $pack, bool $try): ?array
    {
        $this->form->getState();
        $file = $this->file();
        if (! $file) {
            return null;
        }
        try {
            return $pack->run(Storage::disk('local')->path($file), $try);
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Something went wrong. Nothing was imported.')->body('Please send your developer the newest error in storage/logs.')->danger()->persistent()->send();
        }

        return null;
    }

    private function file(): ?string
    {
        $f = collect((array) ($this->data['file'] ?? []))->first();

        return is_string($f) && preg_match('#^'.preg_quote(CoursePack::FOLDER, '#').'/[A-Za-z0-9._-]+$#', $f) ? $f : null;
    }
}
