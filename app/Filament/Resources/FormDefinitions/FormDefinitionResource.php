<?php

namespace App\Filament\Resources\FormDefinitions;

use App\Filament\Resources\FormDefinitions\Pages\CreateFormDefinition;
use App\Filament\Resources\FormDefinitions\Pages\EditFormDefinition;
use App\Filament\Resources\FormDefinitions\Pages\ListFormDefinitions;
use App\Filament\Resources\FormDefinitions\RelationManagers\SubmissionsRelationManager;
use App\Filament\Support\Fields;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class FormDefinitionResource extends Resource
{
    protected static ?string $model = FormDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Forms';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        return FormSubmission::whereNull('read_at')->count() ?: null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Fields')->columnSpan(2)->description('Drag to reorder. Embed with the “Form” block in the page builder.')->schema([
                Repeater::make('fields')->hiddenLabel()->schema([
                    TextInput::make('label')->required()->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, Get $get, ?string $state) => blank($get('name')) ? $set('name', Str::snake((string) $state)) : null),
                    Select::make('type')->options([
                        'text' => 'Text', 'email' => 'Email', 'tel' => 'Phone', 'number' => 'Number', 'date' => 'Date', 'url' => 'Website',
                        'textarea' => 'Paragraph', 'select' => 'Dropdown', 'radio' => 'Radio buttons', 'checkbox' => 'Checkbox / consent', 'heading' => 'Section heading',
                    ])->default('text')->required()->live(),
                    TextInput::make('name')->label('Field key')->required()->rule('alpha_dash'),
                    Select::make('width')->options(['full' => 'Full width', 'half' => 'Half width'])->default('full'),
                    TextInput::make('placeholder'),
                    Toggle::make('required')->inline(false),
                    Textarea::make('options')->helperText('One option per line')->rows(3)->columnSpanFull()
                        ->visible(fn (Get $get) => in_array($get('type'), ['select', 'radio'])),
                ])->columns(3)->reorderable()->collapsible()->cloneable()
                    ->itemLabel(fn (array $state) => ($state['label'] ?? 'Field').(isset($state['type']) ? ' · '.$state['type'] : ''))
                    ->addActionLabel('Add field'),
            ]),
            Section::make('Settings')->columnSpan(1)->schema([
                Fields::title('name', 'Form name'),
                TextInput::make('slug')->required()->rule('alpha_dash'),
                TagsInput::make('notify_emails')->label('Also email submissions to')->placeholder('Add email')->splitKeys([',', ';', ' '])->nestedRecursiveRules(['email'])
                    ->helperText('Extra addresses for this form only. The addresses under System, Notifications are always included.'),
                TextInput::make('submit_label')->default('Submit'),
                Textarea::make('success_message')->default('Thank you. We will be in touch shortly.')->rows(2),
                Fields::active(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->weight('semibold')->description(fn ($record) => 'slug: '.$record->slug),
            TextColumn::make('submissions_count')->counts('submissions')->label('Submissions'),
            ToggleColumn::make('is_active')->label('Active'),
        ])->recordActions([EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [SubmissionsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFormDefinitions::route('/'),
            'create' => CreateFormDefinition::route('/create'),
            'edit' => EditFormDefinition::route('/{record}/edit'),
        ];
    }
}
