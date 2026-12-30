<?php

namespace App\Filament\Candidacy\Resources;

use App\Filament\Candidacy\Concerns\CandidacyStaff;
use App\Services\Candidacy\Access;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ReplicateAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * The lists ACPM sets the programme up with. Every one can be edited, dragged into order,
 * switched between active and draft, duplicated, and added to. Nothing in them is fixed in the code.
 */
abstract class SetupResource extends Resource
{
    use CandidacyStaff;

    protected static string|\UnitEnum|null $navigationGroup = 'Structured Candidacy set-up';

    /** "is_active" (a switch) or "status" (active / draft). */
    protected static string $liveColumn = 'is_active';

    protected static bool $sortable = true;

    abstract protected static function columns(): array;

    public static function table(Table $table): Table
    {
        $manage = Access::canManage(auth()->user());
        $live = static::$liveColumn === 'is_active'
            ? ToggleColumn::make('is_active')->label('Active')->disabled(! $manage)
            : ToggleColumn::make('status')->label('Active')->disabled(! $manage)
                ->getStateUsing(fn ($record) => $record->status === 'active')
                ->updateStateUsing(fn ($record, $state) => $record->update(['status' => $state ? 'active' : 'draft']));

        $table = $table->columns([...static::columns(), $live])
            ->filters([TernaryFilter::make('live')->label('Active or draft')->trueLabel('Active only')->falseLabel('Drafts only')
                ->queries(
                    true: fn ($query) => static::$liveColumn === 'is_active' ? $query->where('is_active', true) : $query->where('status', 'active'),
                    false: fn ($query) => static::$liveColumn === 'is_active' ? $query->where('is_active', false) : $query->where('status', '!=', 'active'),
                )])
            ->recordActions([
                EditAction::make()->slideOver(),
                ReplicateAction::make()->label('Duplicate')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                    ->mutateRecordDataUsing(fn (array $data) => static::duplicateData($data))->visible($manage),
                DeleteAction::make()->modalDescription('Records that use it keep their history. To keep it but stop using it, switch it off instead.'),
            ])
            ->toolbarActions([BulkActionGroup::make([
                BulkAction::make('activate')->label('Make active')->icon(Heroicon::OutlinedCheckCircle)->action(fn (Collection $records) => $records->each(fn ($m) => $m->update(static::$liveColumn === 'is_active' ? ['is_active' => true] : ['status' => 'active']))),
                BulkAction::make('draft')->label('Put on draft')->icon(Heroicon::OutlinedPauseCircle)->action(fn (Collection $records) => $records->each(fn ($m) => $m->update(static::$liveColumn === 'is_active' ? ['is_active' => false] : ['status' => 'draft']))),
                DeleteBulkAction::make(),
            ])->visible($manage)]);

        return static::$sortable ? $table->reorderable('sort', $manage)->defaultSort('sort') : $table;
    }

    protected static function duplicateData(array $data): array
    {
        foreach (['title', 'label', 'name'] as $k) {
            if (isset($data[$k])) {
                $data[$k] .= ' (copy)';
                break;
            }
        }
        $data['sort'] = 0;
        if (static::$liveColumn === 'is_active') {
            $data['is_active'] = false;
        } else {
            $data['status'] = 'draft';
        }

        return $data;
    }
}
