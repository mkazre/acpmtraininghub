<?php

namespace App\Filament\Support;

use App\Models\Company;
use App\Models\GlueUpMember;
use App\Models\Lead;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/** The fields that leads and members have in common. */
class PersonFields
{
    public const PROVINCES = ['Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'North West', 'Northern Cape', 'Western Cape'];

    /** @return Tab[] */
    public static function tabs(): array
    {
        return [
            Tab::make('Person')->icon(Heroicon::OutlinedUser)->columns(2)->schema([
                TextInput::make('first_name')->maxLength(120), TextInput::make('last_name')->maxLength(120),
                TextInput::make('email')->email()->required()->maxLength(190)->unique(ignoreRecord: true), TextInput::make('phone')->tel()->maxLength(60),
                Select::make('title')->options(array_combine($t = ['Mr', 'Mrs', 'Miss', 'Ms', 'Dr', 'Prof'], $t)), Select::make('gender')->options(array_combine($g = ['Female', 'Male', 'Other'], $g)),
                DatePicker::make('date_of_birth')->native(false)->displayFormat('j F Y')->maxDate(now()),
                TextInput::make('owner')->label('Handled by')->maxLength(120),
            ]),
            Tab::make('Work and address')->icon(Heroicon::OutlinedBuildingOffice2)->columns(2)->schema([
                Select::make('company_id')->label('Company')->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Company::where('name', 'like', '%'.$search.'%')->orderBy('name')->limit(30)->pluck('name', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Company::find($value)?->name),
                TextInput::make('position')->label('Job title')->maxLength(120),
                TextInput::make('address')->maxLength(255)->columnSpanFull(),
                TextInput::make('city')->maxLength(120), TextInput::make('province')->datalist(self::PROVINCES)->maxLength(60),
                TextInput::make('postal_code')->maxLength(30), TextInput::make('country')->maxLength(60),
            ]),
        ];
    }

    public static function marketing(): Tab
    {
        return Tab::make('Marketing and notes')->icon(Heroicon::OutlinedMegaphone)->columns(2)->schema([
            Select::make('consent')->label('Agreed to marketing?')->options(Lead::CONSENT)->default('unknown')->required()->selectablePlaceholder(false),
            TextInput::make('consent_source')->label('How did they answer?')->requiredIf('consent', 'yes')->helperText('POPIA: ACPM must be able to show this.')->maxLength(255),
            Textarea::make('notes')->rows(3)->columnSpanFull(),
            Text::make(fn (Lead|GlueUpMember|null $record) => $record ? self::history($record) : '')->columnSpanFull()->hiddenOn('create'),
        ]);
    }

    private static function history(Lead|GlueUpMember $r): string
    {
        $parts = array_filter([
            $r->lists ? 'Glue Up lists: '.implode(', ', $r->lists) : null,
            $r->events_registered ? 'Registered for '.$r->events_registered.' ACPM '.($r->events_registered === 1 ? 'event' : 'events') : null,
            $r->is_speaker ? 'Has been a speaker' : null,
            $r->glueup_created_at ? 'In Glue Up since '.$r->glueup_created_at->format('j F Y') : null,
            ...collect($r->details)->map(fn ($v, $k) => $k.': '.$v)->values()->all(),
            'Source: '.($r->source ?: 'unknown'),
        ]);

        return implode('. ', $parts).'.';
    }

    /** Writes the chosen records to a CSV file. Cells that Excel would run as a formula are made harmless. */
    public static function csv(string $file, array $head, iterable $rows): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel needs this to show accents
            fputcsv($out, $head);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=@\t\r]|^[+-](?![\d\s()]+$)/', $v) ? "'".$v : $v, $row));
            }
            fclose($out);
        }, $file, ['Content-Type' => 'text/csv']);
    }
}
