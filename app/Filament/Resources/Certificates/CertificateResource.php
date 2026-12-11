<?php

namespace App\Filament\Resources\Certificates;

use App\Filament\Resources\Certificates\Pages\ListCertificates;
use App\Models\Certificate;
use App\Services\Certificates\CertificateService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;

class CertificateResource extends Resource
{
    protected static ?string $model = Certificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|\UnitEnum|null $navigationGroup = 'Learners';

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'number';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('issued_at', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->copyable()->fontFamily('mono')->weight('semibold'),
                TextColumn::make('recipient_name')->label('Learner')->searchable(),
                TextColumn::make('course_title')->label('Programme')->searchable()->wrap(),
                TextColumn::make('cpd_credits')->label('CPD'),
                TextColumn::make('issued_at')->date('j M Y')->sortable(),
                TextColumn::make('privyseal_status')->label('Seal')->badge()->placeholder('Local')->color(fn ($state) => $state === 'sealed' ? 'success' : 'gray'),
                TextColumn::make('revoked_at')->label('Status')->badge()
                    ->state(fn (Certificate $r) => $r->revoked_at ? 'Revoked' : 'Valid')
                    ->color(fn ($state) => $state === 'Revoked' ? 'danger' : 'success'),
            ])
            ->filters([
                SelectFilter::make('course')->relationship('course', 'title')->searchable()->preload(),
                TernaryFilter::make('revoked_at')->label('Revoked')->nullable(),
            ])
            ->recordActions([
                Action::make('download')->icon(Heroicon::OutlinedArrowDownTray)->label('PDF')
                    ->action(function (Certificate $r, CertificateService $svc) {
                        $path = ($r->pdf_path && Storage::disk('local')->exists($r->pdf_path)) ? $r->pdf_path : $svc->render($r);

                        return response()->download(Storage::disk('local')->path($path), $r->number.'.pdf');
                    }),
                ActionGroup::make([
                    Action::make('verify')->label('Public verify page')->icon(Heroicon::OutlinedCheckBadge)->url(fn (Certificate $r) => route('certificates.verify', $r->number), shouldOpenInNewTab: true),
                    Action::make('regenerate')->label('Regenerate PDF')->icon(Heroicon::OutlinedArrowPath)
                        ->action(function (Certificate $r, CertificateService $svc) {
                            $svc->render($r);
                            Notification::make()->title('PDF regenerated with the current template')->success()->send();
                        }),
                    Action::make('revoke')->label('Revoke')->icon(Heroicon::OutlinedNoSymbol)->color('danger')->visible(fn (Certificate $r) => ! $r->revoked_at)
                        ->schema([Textarea::make('reason')->required()])
                        ->action(fn (Certificate $r, array $data, CertificateService $svc) => $svc->revoke($r, $data['reason'])),
                    Action::make('restore')->label('Reinstate')->icon(Heroicon::OutlinedArrowUturnLeft)->visible(fn (Certificate $r) => (bool) $r->revoked_at)
                        ->requiresConfirmation()->action(fn (Certificate $r) => $r->update(['revoked_at' => null, 'revoked_reason' => null])),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListCertificates::route('/')];
    }
}
