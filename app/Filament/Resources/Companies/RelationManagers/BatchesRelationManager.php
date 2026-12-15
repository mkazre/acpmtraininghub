<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Support\AccessForm;
use App\Models\TokenBatch;
use App\Notifications\LmsNotification;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

class BatchesRelationManager extends RelationManager
{
    protected static string $relationship = 'batches';

    protected static ?string $title = 'Tokens';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Added')->date('j M Y'),
                TextColumn::make('scope')->label('For')->state(fn (TokenBatch $r) => ucfirst($r->coverage_label))->wrap(),
                TextColumn::make('quantity')->label('Tokens'),
                TextColumn::make('left')->state(fn (TokenBatch $r) => $r->voided_at ? 'Cancelled' : $r->available())->weight('semibold'),
                TextColumn::make('expires_at')->label('Use before')->date('j M Y')->placeholder('No end date'),
                TextColumn::make('note')->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('add')->label('Add tokens')->icon(Heroicon::OutlinedPlus)
                    ->modalDescription('One token opens one programme for one person. Use this for tokens paid by invoice, or given for free.')
                    ->schema([
                        TextInput::make('quantity')->label('How many tokens?')->numeric()->integer()->minValue(1)->maxValue(100000)->required(),
                        Radio::make('scope')->label('What can they be used for?')->options(['all' => 'Any programme', 'category' => 'Programmes in certain categories', 'courses' => 'Programmes from a list'])->default('all')->required()->live(),
                        ...AccessForm::programmes(fn (Get $get) => (string) $get('scope')),
                        DatePicker::make('expires_at')->label('Use before (optional)')->native(false)->minDate(today()),
                        TextInput::make('note')->label('Internal note, for example the invoice number')->maxLength(250),
                    ])
                    ->action(function (array $data) {
                        $company = $this->getOwnerRecord();
                        $company->batches()->create([
                            'quantity' => $data['quantity'], 'scope' => $data['scope'],
                            'course_ids' => array_map('intval', $data['course_ids'] ?? []) ?: null, 'category_ids' => array_map('intval', $data['category_ids'] ?? []) ?: null,
                            'include_closed' => $data['include_closed'] ?? true,
                            'expires_at' => $data['expires_at'] ? Carbon::parse($data['expires_at'])->endOfDay() : null,
                            'note' => $data['note'], 'created_by' => auth()->id(),
                        ]);
                        $company->contact?->notify(new LmsNotification('company_update', [
                            'subject' => $data['quantity'].' training tokens added for '.$company->name,
                            'heading' => 'Your tokens are ready',
                            'lines' => ['ACPM added '.$data['quantity'].' tokens to the corporate account of '.$company->name.'.', 'One token opens one programme for one person. You can give them to your people now.'],
                            'action' => ['Give out tokens', route('company.index', ['company' => $company->id])],
                        ]));
                    })->successNotificationTitle('Tokens added'),
            ])
            ->recordActions([
                Action::make('void')->label('Cancel')->color('danger')->requiresConfirmation()->visible(fn (TokenBatch $r) => ! $r->voided_at)
                    ->modalDescription('The tokens still in this batch can no longer be given out. Tokens people already hold stay valid.')
                    ->action(fn (TokenBatch $r) => $r->update(['voided_at' => now()])),
            ]);
    }
}
