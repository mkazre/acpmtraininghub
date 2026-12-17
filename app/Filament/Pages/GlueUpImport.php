<?php

namespace App\Filament\Pages;

use App\Services\GlueUp\GlueUpException;
use App\Services\GlueUp\GlueUpImport as Import;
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
use Illuminate\Support\Facades\Storage;

/** Upload the Excel exports of Glue Up, see what would happen, then import. */
class GlueUpImport extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static string|\UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Import from Glue Up';

    protected static ?string $slug = 'glue-up-import';

    public ?array $data = [];

    /** The outcome of the last check or import, for the summary. */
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
            Section::make('Excel files from Glue Up')->description('Add the contacts, companies and members exports together, exactly as Glue Up made them. The order does not matter. New files later on only add what is new.')->schema([
                FileUpload::make('files')->hiddenLabel()->multiple()->minFiles(1)->maxFiles(3)->maxSize(20480)->required()
                    ->disk('local')->directory(Import::FOLDER)->visibility('private')->downloadable(false)->openable(false)
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'])
                    ->validationMessages(['required' => 'Please add at least one file.'])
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
                    Action::make('check')->label('Check the files')->submit('check')->color(fn () => $this->checked ? 'gray' : 'primary'),
                    Action::make('import')->label('Import now')->icon(Heroicon::OutlinedCheck)->visible(fn () => $this->checked)
                        ->requiresConfirmation()->modalHeading('Import these records?')
                        ->modalDescription('Nobody gets an email. Records you already have are kept as they are, and the files are deleted from the website afterwards.')
                        ->action('import'),
                ])]),
            View::make('filament.glue-up-import-result')->visible(fn () => (bool) $this->result),
        ]);
    }

    public function check(Import $import): void
    {
        $this->result = $this->attempt($import, true);
        $this->checked = (bool) $this->result;
    }

    public function import(Import $import): void
    {
        if (! $this->checked || ! $this->result = $this->attempt($import, false)) {
            return;
        }
        Storage::disk('local')->delete($this->files()); // personal details are not left lying around
        $this->checked = false;
        $this->form->fill();
        Notification::make()->title('Imported')->success()->send();
    }

    private function attempt(Import $import, bool $try): ?array
    {
        $this->form->getState(); // checks and stores the uploads
        set_time_limit(600);
        try {
            return $import->run(array_map(fn ($f) => Storage::disk('local')->path($f), $this->files()), $try);
        } catch (GlueUpException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Something went wrong. Nothing was imported.')->body('Please send your developer the newest error in storage/logs.')->danger()->persistent()->send();
        }

        return null;
    }

    /** @return string[] only files inside the import folder, whatever the browser sends */
    private function files(): array
    {
        return array_values(array_filter((array) ($this->data['files'] ?? []), fn ($f) => is_string($f) && preg_match('#^'.preg_quote(Import::FOLDER, '#').'/[A-Za-z0-9._-]+$#', $f)));
    }
}
