<?php

namespace App\Filament\Candidacy\Resources\ProgrammeForms;

use App\Filament\Candidacy\Resources\ProgrammeForms\Pages\ManageProgrammeForms;
use App\Filament\Candidacy\Resources\SetupResource;
use App\Models\Candidacy\ProgrammeForm;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;

/** The form and record register: which form applies, at which stage, who fills it in and who reviews it. Build new forms under Website, Forms and add them here. */
class ProgrammeFormResource extends SetupResource
{
    protected static ?string $model = ProgrammeForm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'form register entry';

    protected static ?string $pluralModelLabel = 'forms register';

    protected static ?string $navigationLabel = 'Forms register';

    protected static ?int $navigationSort = 0;

    protected static string $liveColumn = 'status';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('reference')->required()->maxLength(40)->placeholder('Form 05'),
            TextInput::make('title')->required()->maxLength(190),
            Select::make('handler')->label('How it is filled in')->options(ProgrammeForm::HANDLERS)->required()->live()->native(false)->columnSpanFull(),
            Select::make('form_definition_id')->label('Form')->relationship('form', 'name')->searchable()->preload()->visible(fn (Get $get) => $get('handler') === 'form')->required(fn (Get $get) => $get('handler') === 'form')
                ->helperText('Build or change it under Website, Forms. Answers sent with it join the candidate\'s case.'),
            Toggle::make('is_intake')->label('This is the intake form (it opens the candidate\'s case)')->visible(fn (Get $get) => $get('handler') === 'form'),
            Select::make('stage_id')->label('Applies from stage')->relationship('stage', 'title')->native(false),
            Select::make('filled_by')->label('Filled in by')->options(ProgrammeForm::PEOPLE)->required()->native(false),
            Select::make('reviewed_by')->label('Reviewed by')->options(['none' => 'No review'] + ProgrammeForm::PEOPLE)->required()->native(false),
            Toggle::make('repeatable')->label('Can be sent more than once')->helperText('E.g. periodic or annual records.'),
            Textarea::make('description')->label('When it applies')->rows(2)->columnSpanFull(),
            FileUpload::make('template_path')->label('Template to download (optional)')->disk('public')->directory('candidacy-templates')->storeFileNamesIn('template_name')->maxSize(20480)->columnSpanFull(),
            Select::make('status')->options(['active' => 'Active', 'draft' => 'Draft'])->default('active')->required()->native(false),
        ]);
    }

    protected static function columns(): array
    {
        return [
            TextColumn::make('reference')->weight('semibold'),
            TextColumn::make('title')->wrap()->description(fn ($record) => $record->form?->name),
            TextColumn::make('handler')->label('How')->formatStateUsing(fn ($state) => ProgrammeForm::HANDLERS[$state] ?? $state)->wrap(),
            TextColumn::make('stage.short_title')->label('Stage')->placeholder('—'),
            TextColumn::make('reviewed_by')->label('Reviewed by')->formatStateUsing(fn ($state) => ProgrammeForm::PEOPLE[$state] ?? 'No review'),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageProgrammeForms::route('/')];
    }
}
