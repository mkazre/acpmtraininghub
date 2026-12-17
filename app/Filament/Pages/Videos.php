<?php

namespace App\Filament\Pages;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Topic;
use App\Services\Bunny\BunnyException;
use App\Services\Bunny\VideoLibrary;
use App\Support\Media;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Illuminate\Support\Number;
use Livewire\Attributes\On;

/** The videos in ACPM's Bunny library. */
class Videos extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFilm;

    protected static string|\UnitEnum|null $navigationGroup = 'Learning';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'videos';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(['admin', 'editor', 'facilitator']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return VideoLibrary::ready();
    }

    #[On('video-uploaded')]
    public function uploaded(): void
    {
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $tools = fn () => auth()->user()->hasAnyRole(['admin', 'editor']);

        return $table
            ->records(function (int $page, int $recordsPerPage, ?string $search): LengthAwarePaginator {
                try {
                    $found = app(VideoLibrary::class)->videos($page, $recordsPerPage, $search);
                } catch (BunnyException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $found = ['total' => 0, 'items' => []];
                }

                return new LengthAwarePaginator(collect($found['items'])->keyBy('guid')->all(), $found['total'], $recordsPerPage, $page);
            })
            ->searchable()->paginationPageOptions([25, 50, 100])->defaultPaginationPageOption(25)
            ->emptyStateHeading('No videos')->emptyStateDescription(VideoLibrary::ready() ? 'Upload one here, or in a lesson.' : 'Add the video library under System, Bunny storage first.')
            ->columns([
                TextColumn::make('title')->wrap()->weight('semibold'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state, array $record) => (VideoLibrary::STATUS[$state] ?? 'Being prepared').(in_array((int) $state, [2, 3]) ? ' '.(int) ($record['encodeProgress'] ?? 0).'%' : ''))
                    ->color(fn ($state) => match ((int) $state) { 4 => 'success', 5, 6 => 'danger', default => 'warning' }),
                TextColumn::make('length')->label('Length')->formatStateUsing(fn ($state) => $state ? gmdate($state >= 3600 ? 'G:i:s' : 'i:s', (int) $state) : '—'),
                TextColumn::make('availableResolutions')->label('Highest quality')->placeholder('—')
                    ->formatStateUsing(fn ($state) => collect(explode(',', (string) $state))->filter()->sortBy(fn ($r) => (int) $r)->last() ?? '—')
                    ->color(fn (array $record) => VideoLibrary::tooHigh($record) ? 'warning' : null)
                    ->tooltip(fn (array $record) => VideoLibrary::tooHigh($record) ? 'Above the quality chosen in Settings' : null),
                TextColumn::make('storageSize')->label('Size')->formatStateUsing(fn ($state) => Number::fileSize((int) $state)),
                TextColumn::make('dateUploaded')->label('Added')->formatStateUsing(fn ($state) => Carbon::parse($state)->format('j M Y')),
            ])
            ->headerActions([
                Action::make('upload')->label('Upload a video')->icon(Heroicon::OutlinedArrowUpTray)->visible(fn () => VideoLibrary::ready())
                    ->modalContent(fn () => view('filament.video-upload'))->modalSubmitAction(false)->modalCancelActionLabel('Close')->closeModalByClickingAway(false),
                Action::make('lowerAll')->label(fn () => 'Lower all to '.VideoLibrary::quality().'p')->icon(Heroicon::OutlinedArrowTrendingDown)->color('gray')
                    ->visible(fn () => VideoLibrary::ready() && auth()->user()->hasRole('admin'))->requiresConfirmation()
                    ->modalDescription(fn () => 'Removes the versions above '.VideoLibrary::quality().'p from every video, which saves storage and viewing costs. This cannot be undone: for a higher quality you would upload the video again.')
                    ->action(fn () => $this->lowerAll(app(VideoLibrary::class))),
            ])
            ->recordActions([
                Action::make('watch')->label('Watch')->icon(Heroicon::OutlinedPlay)->visible(fn (array $record) => (int) $record['status'] === 4)
                    ->modalHeading(fn (array $record) => $record['title'])->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (array $record) => view('filament.video-preview', ['src' => Media::embed(VideoLibrary::link($record['guid']))['src']])),
                Action::make('link')->label('Copy link')->icon(Heroicon::OutlinedLink)->color('gray')->action(fn () => null)
                    ->extraAttributes(fn (array $record) => ['x-on:click.prevent' => 'navigator.clipboard.writeText('.Js::from(VideoLibrary::link($record['guid'])).'); $tooltip(\'Copied. Paste it in a lesson.\', { timeout: 1800 })']),
                Action::make('delete')->label('Delete')->icon(Heroicon::OutlinedTrash)->color('danger')->visible($tools)->requiresConfirmation()
                    ->modalDescription(fn (array $record) => $this->usedIn($record['guid']) ?: 'This video is not used in a lesson or programme. It is deleted at Bunny for good.')
                    ->action(function (array $record) {
                        try {
                            app(VideoLibrary::class)->delete($record['guid']);
                            Notification::make()->title('Video deleted')->success()->send();
                        } catch (BunnyException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    public function lowerAll(VideoLibrary $library): void
    {
        abort_unless(auth()->user()->hasRole('admin'), 403);
        set_time_limit(300);
        $done = 0;
        try {
            for ($page = 1; $page <= 100; $page++) {
                $found = $library->videos($page, 100);
                foreach ($found['items'] as $video) {
                    $library->lower($video) && $done++;
                }
                if ($page * 100 >= $found['total']) {
                    break;
                }
            }
            Notification::make()->title($done ? $done.' '.str('video')->plural($done).' lowered to '.$library::quality().'p' : 'No video is above '.$library::quality().'p')->success()->send();
        } catch (BunnyException $e) {
            Notification::make()->title($e->getMessage())->body($done ? $done.' were done before this.' : null)->danger()->persistent()->send();
        }
    }

    private function usedIn(string $guid): ?string
    {
        $names = Lesson::where('video_url', 'like', "%$guid%")->pluck('title')
            ->merge(Topic::where('video_url', 'like', "%$guid%")->pluck('title'))
            ->merge(Course::where('featured_video_url', 'like', "%$guid%")->orWhere('gallery', 'like', "%$guid%")->pluck('title'));

        return $names->isEmpty() ? null : 'This video is used in: '.$names->unique()->take(5)->implode(', ').'. It will stop playing there.';
    }
}
