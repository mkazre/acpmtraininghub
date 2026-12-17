<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Pages\GlueUpImport;
use App\Filament\Resources\Leads\LeadResource;
use App\Models\Lead;
use App\Support\LeadImport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

class ManageLeads extends ManageRecords
{
    protected static string $resource = LeadResource::class;

    public function getTabs(): array
    {
        return [
            'open' => Tab::make('Leads')->badge(Lead::open()->count())->modifyQueryUsing(fn ($query) => $query->open()),
            'ready' => Tab::make('Applied, waiting for payment')->badge(Lead::open()->where('stage', 'applied')->count())->badgeColor('warning')->modifyQueryUsing(fn ($query) => $query->open()->where('stage', 'applied')),
            'converted' => Tab::make('Became members')->badge(Lead::whereNotNull('converted_at')->count())->badgeColor('success')->modifyQueryUsing(fn ($query) => $query->whereNotNull('converted_at')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('glueup')->label('Import from Glue Up')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')->url(fn () => GlueUpImport::getUrl()),
            Action::make('import')->label('Import another list (CSV)')->icon(Heroicon::OutlinedArrowUpTray)->color('gray')
                ->modalDescription('For lists that do not come from Glue Up, such as event registrations. The file needs a column called "Email"; first name, last name, phone and company are used when present. People who are members or already have an account are skipped.')
                ->schema([
                    FileUpload::make('file')->label('CSV file')->disk('local')->directory('imports')->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])->required(),
                    Toggle::make('consented')->label('Everyone in this file agreed to marketing from ACPM')->live()->helperText('Leave off if you are not sure. You can then ask them for permission once, from this list.'),
                    TextInput::make('proof')->label('How did they agree?')->placeholder('For example: ticked the box on the 2026 summit registration form')->maxLength(200)->required()->visible(fn (Get $get) => $get('consented')),
                ])
                ->action(function (array $data) {
                    set_time_limit(300);
                    $count = LeadImport::run(Storage::disk('local')->path($data['file']), (bool) $data['consented'], $data['proof'] ?? null);
                    Storage::disk('local')->delete($data['file']); // personal details are not left lying around
                    $count === null ? Notification::make()->title('No "Email" column found')->body('Please check the first row of the file.')->danger()->send()
                        : Notification::make()->title($count['added'].' added, '.$count['updated'].' updated, '.$count['skipped'].' skipped')->success()->send();
                }),
            CreateAction::make()->slideOver()->mutateDataUsing(fn (array $data) => $data + ['source' => 'Added by hand', 'consent_at' => $data['consent'] === 'unknown' ? null : now()]),
        ];
    }
}
