<?php

namespace App\Filament\Resources\CertificateTemplates;

use App\Filament\Resources\CertificateTemplates\Pages\CreateCertificateTemplate;
use App\Filament\Resources\CertificateTemplates\Pages\EditCertificateTemplate;
use App\Filament\Resources\CertificateTemplates\Pages\ListCertificateTemplates;
use App\Filament\Support\Fields;
use App\Models\CertificateTemplate;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CertificateTemplateResource extends Resource
{
    protected static ?string $model = CertificateTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Design';

    protected static ?string $navigationLabel = 'Certificate designer';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            Section::make('Template')->columnSpan(1)->schema([
                TextInput::make('name')->required(),
                Radio::make('orientation')->options(['landscape' => 'Landscape A4', 'portrait' => 'Portrait A4'])->default('landscape')->live(),
                Fields::image('background', 'Background artwork (optional)', 'certificates')
                    ->helperText('A4 image, 300 dpi. Without one, the ACPM navy & gold frame is used.')->live(),
                Toggle::make('is_default')->label('Default template'),
            ]),
            Section::make('Layout')->columnSpan(3)->description('Drag fields on the canvas to position them. Select a field to style it.')->schema([
                ViewField::make('fields')->hiddenLabel()->view('filament.certificate-designer')
                    ->default(CertificateTemplate::defaultFields()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold'),
            TextColumn::make('orientation')->badge()->color('gray'),
            IconColumn::make('is_default')->label('Default')->boolean(),
            TextColumn::make('courses_count')->counts('courses')->label('Programmes'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCertificateTemplates::route('/'),
            'create' => CreateCertificateTemplate::route('/create'),
            'edit' => EditCertificateTemplate::route('/{record}/edit'),
        ];
    }
}
