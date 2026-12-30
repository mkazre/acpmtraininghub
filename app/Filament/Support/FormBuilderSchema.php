<?php

namespace App\Filament\Support;

use App\Models\FormDefinition;
use App\Support\FormEngine;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;

/**
 * Turns fields built under Website, Forms into admin-panel fields, so staff-only sections of a form
 * (such as "ACPM review before IDP release") are filled in by staff exactly as they were built.
 */
class FormBuilderSchema
{
    /** @return array Filament components, one section per step, with state under $statePath. */
    public static function components(FormDefinition $form, string $audience = 'staff', string $statePath = 'staff'): array
    {
        $sections = [];
        foreach (FormEngine::steps($form, $audience) as $i => $step) {
            $fields = array_values(array_filter(array_map(fn ($item) => self::field($item, $statePath), $step['items'])));
            if ($fields) {
                $sections[] = Section::make($step['title'] ?: ($audience === 'staff' ? 'ACPM review' : 'Answers'))
                    ->description($step['description'])->columns(2)->schema($fields)->key('fb_'.$i);
            }
        }

        return $sections;
    }

    private static function field(array $item, string $statePath, bool $nested = false): mixed
    {
        $type = $item['type'] ?? 'text';
        $name = $item['name'] ?? null;
        $label = $item['label'] ?? $name;
        $path = $nested ? $name : $statePath.'.'.$name;
        $full = ($item['width'] ?? 'full') === 'full';

        if ($type === 'heading') {
            return Text::make($label)->weight('semibold')->columnSpanFull();
        }
        if ($type === 'paragraph') {
            return Text::make((string) ($item['help'] ?? $label))->columnSpanFull();
        }
        if (! $name || in_array($type, ['password', 'file', 'duration', 'step'], true)) {
            return null; // not something staff fill in here
        }
        $choices = collect(FormEngine::options($item, []))->mapWithKeys(fn ($o) => [$o => $o])->all();

        $field = match ($type) {
            'textarea' => Textarea::make($path)->rows(3)->autosize(),
            'select', 'company' => Select::make($path)->options($choices)->native(false),
            'radio' => Radio::make($path)->options($choices),
            'checkboxes' => CheckboxList::make($path)->options($choices)->columns(2),
            'checkbox' => Checkbox::make($path),
            'date' => DatePicker::make($path)->native(false)->displayFormat('d/m/Y'),
            'daterange' => Grid::make(2)->schema([
                DatePicker::make($path.'.from')->label($label.' (from)')->native(false)->displayFormat('d/m/Y'),
                DatePicker::make($path.'.to')->label($label.' (to)')->native(false)->displayFormat('d/m/Y'),
            ]),
            'number' => TextInput::make($path)->numeric(),
            'email' => TextInput::make($path)->email(),
            'url' => TextInput::make($path)->url(),
            'group' => Repeater::make($path)->schema(array_values(array_filter(array_map(fn ($s) => self::field($s, $statePath, true), (array) ($item['fields'] ?? [])))))->columns(2)
                ->addActionLabel($item['add_label'] ?? 'Add another')->maxItems(max(1, (int) ($item['max_rows'] ?? 10)))->defaultItems(0),
            default => TextInput::make($path)->maxLength(500),
        };
        if ($field instanceof Grid) {
            return $field->columnSpanFull();
        }
        $field->label($label);
        if (! empty($item['help'])) {
            $field->helperText($item['help']);
        }
        if (! empty($item['required'])) {
            $field->required();
        }

        return ($full || in_array($type, ['textarea', 'group', 'checkboxes', 'radio'], true)) ? $field->columnSpanFull() : $field;
    }
}
