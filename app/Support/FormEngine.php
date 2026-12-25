<?php

namespace App\Support;

use App\Models\Company;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Everything a form built in the admin panel can do: steps, fields that show only after certain answers,
 * repeating groups, dropdowns whose choices depend on another answer, and answers saved to the learner's account.
 * Nothing here knows about any particular form.
 */
class FormEngine
{
    /** Item types that hold an answer. */
    public const INPUTS = ['text', 'email', 'tel', 'number', 'date', 'url', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'company', 'group', 'password'];

    /** Account fields an answer can be copied to, so it is filled in on the account too. */
    public const SAVE_TO = [
        'email' => 'Email address (account)', 'first_name' => 'First name', 'last_name' => 'Surname', 'phone' => 'Phone',
        'company' => 'Company', 'member_no' => 'ACPM membership number', 'membership_grade' => 'Membership grade',
        'council' => 'Professional council', 'council_reg_no' => 'Council registration number', 'marketing_opt_in' => 'Agrees to marketing emails',
    ];

    public const OPERATORS = ['is' => 'is', 'is_not' => 'is not', 'any_of' => 'is one of (one per line)', 'filled' => 'is answered', 'empty' => 'is not answered'];

    /** @return list<array{title: ?string, description: ?string, items: list<array>}> */
    public static function steps(FormDefinition $form): array
    {
        $steps = [];
        $current = null;
        foreach ((array) $form->fields as $item) {
            if (($item['type'] ?? '') === 'step') {
                if ($current && ($current['items'] || $current['title'])) {
                    $steps[] = $current;
                }
                $current = ['title' => $item['label'] ?? null, 'description' => $item['description'] ?? null, 'items' => []];

                continue;
            }
            $current ??= ['title' => null, 'description' => null, 'items' => []];
            $current['items'][] = $item;
        }
        if ($current) {
            $steps[] = $current;
        }

        return $steps ?: [['title' => null, 'description' => null, 'items' => []]];
    }

    /** Forms that need the step-by-step page rather than the plain one. */
    public static function isAdvanced(FormDefinition $form): bool
    {
        foreach ((array) $form->fields as $item) {
            if (in_array($item['type'] ?? '', ['step', 'group', 'company', 'password', 'checkboxes', 'paragraph'], true) || ! empty($item['show_if']) || ! empty($item['options_from']) || ! empty($item['save_to'])) {
                return true;
            }
        }

        return (bool) (self::setting($form, 'remember') || self::setting($form, 'account') === 'required');
    }

    public static function setting(FormDefinition $form, string $key, mixed $default = null): mixed
    {
        return Arr::get((array) $form->settings, $key, $default);
    }

    /** Whether an item shows, given the answers so far. Inside a group, the row's own answers are looked at first. */
    public static function visible(array $item, array $answers, ?array $row = null): bool
    {
        if (($item['type'] ?? '') === 'password' && auth()->check()) {
            return false; // signed-in people already have a password
        }
        foreach ((array) ($item['show_if'] ?? []) as $c) {
            $field = (string) ($c['field'] ?? '');
            if ($field === '') {
                continue;
            }
            $value = $row !== null && array_key_exists($field, $row) ? $row[$field] : ($answers[$field] ?? null);
            if (! self::matches($value, (string) ($c['operator'] ?? 'is'), (string) ($c['value'] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    private static function matches(mixed $value, string $operator, string $expected): bool
    {
        $values = array_map(fn ($v) => mb_strtolower(trim((string) $v)), is_array($value) ? $value : [$value]);
        $filled = collect($values)->filter(fn ($v) => $v !== '' && $v !== '0')->isNotEmpty();
        $list = collect(preg_split('/\r?\n/', $expected))->map(fn ($v) => mb_strtolower(trim($v)))->filter()->values()->all();

        return match ($operator) {
            'filled' => $filled,
            'empty' => ! $filled,
            'is_not' => ! in_array(mb_strtolower(trim($expected)), $values, true),
            'any_of' => (bool) array_intersect($list, $values),
            default => in_array(mb_strtolower(trim($expected)), $values, true),
        };
    }

    /** The choices of a dropdown, radio or checkbox list. They can depend on another answer. */
    public static function options(array $item, array $answers, ?array $row = null): array
    {
        $text = (string) ($item['options'] ?? '');
        if ($from = (string) ($item['options_from'] ?? '')) {
            $chosen = mb_strtolower(trim((string) ($row !== null && array_key_exists($from, $row) ? $row[$from] : ($answers[$from] ?? ''))));
            foreach ((array) ($item['option_sets'] ?? []) as $set) {
                if (mb_strtolower(trim((string) ($set['when'] ?? ''))) === $chosen) {
                    $text = (string) ($set['options'] ?? '');
                    break;
                }
            }
        }

        return collect(preg_split('/\r?\n/', $text))->map(fn ($o) => trim($o))->filter()->unique()->values()->all();
    }

    /** Companies a learner can pick, by name only. */
    public static function companies(): array
    {
        return Company::where('is_listed', true)->where('status', 'active')->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Validation rules for the items of one step that are showing. */
    public static function rules(array $items, array $answers, string $prefix = 'answers.'): array
    {
        $rules = [];
        foreach ($items as $item) {
            $type = $item['type'] ?? 'text';
            $name = $item['name'] ?? null;
            if (! $name || ! in_array($type, self::INPUTS, true) || ! self::visible($item, $answers)) {
                continue;
            }
            $key = $prefix.$name;
            if ($type === 'group') {
                $rows = array_values((array) ($answers[$name] ?? []));
                $rules[$key] = array_filter([! empty($item['required']) ? 'required' : 'nullable', 'array', 'max:'.max(1, (int) ($item['max_rows'] ?? 10))]);
                foreach ($rows as $i => $row) {
                    foreach ((array) ($item['fields'] ?? []) as $sub) {
                        if (! empty($sub['name']) && in_array($sub['type'] ?? 'text', self::INPUTS, true) && self::visible($sub, $answers, (array) $row)) {
                            $rules[$key.'.'.$i.'.'.$sub['name']] = self::fieldRules($sub, $answers, (array) $row);
                        }
                    }
                }

                continue;
            }
            $rules[$key] = self::fieldRules($item, $answers);
            if ($type === 'checkboxes') {
                $choices = self::options($item, $answers);
                $rules[$key.'.*'] = $choices ? ['string', Rule::in($choices)] : ['string', 'max:500'];
            }
        }

        return $rules;
    }

    private static function fieldRules(array $item, array $answers, ?array $row = null): array
    {
        $type = $item['type'] ?? 'text';
        $required = ! empty($item['required']);
        $r = [$required ? ($type === 'checkbox' ? 'accepted' : 'required') : 'nullable'];
        $choices = self::options($item, $answers, $row);

        return array_merge($r, match ($type) {
            'email' => ['email:rfc', 'max:190'],
            'number' => ['numeric'],
            'date' => ['date'],
            'url' => ['url', 'max:500'],
            'checkbox' => ['boolean'],
            'textarea' => ['string', 'max:10000'],
            'password' => ['confirmed', Password::min(8)->letters()->numbers()],
            'checkboxes' => ['array'],
            'select', 'radio' => $choices ? ['string', Rule::in($choices)] : ['string', 'max:500'],
            'company' => ['string', 'max:190'],
            default => ['string', 'max:500'],
        });
    }

    /** Only the answers to items that showed, so a changed mind leaves nothing behind. */
    public static function clean(FormDefinition $form, array $answers): array
    {
        $out = [];
        foreach ((array) $form->fields as $item) {
            $name = $item['name'] ?? null;
            $type = $item['type'] ?? 'text';
            if (! $name || $type === 'password' || ! in_array($type, self::INPUTS, true) || ! self::visible($item, $answers)) {
                continue;
            }
            if ($type === 'group') {
                $out[$name] = collect((array) ($answers[$name] ?? []))->map(function ($row) use ($item, $answers) {
                    $row = (array) $row;

                    return collect((array) ($item['fields'] ?? []))
                        ->filter(fn ($sub) => ! empty($sub['name']) && self::visible($sub, $answers, $row))
                        ->mapWithKeys(fn ($sub) => [$sub['name'] => $row[$sub['name']] ?? null])->all();
                })->filter(fn ($row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])->isNotEmpty())->values()->all();

                continue;
            }
            $out[$name] = $answers[$name] ?? null;
        }

        return $out;
    }

    /** A learner's last answers to a form, or null. */
    public static function latest(FormDefinition $form, ?User $user): ?FormSubmission
    {
        return $user ? $form->submissions()->where('user_id', $user->id)->latest('id')->first() : null;
    }

    /** Answers to start from: the last ones, else what the account already knows. */
    public static function prefill(FormDefinition $form, ?User $user): array
    {
        $answers = [];
        foreach ((array) $form->fields as $item) {
            if (! empty($item['name']) && isset($item['default']) && $item['default'] !== '') {
                $answers[$item['name']] = $item['default'];
            }
            if ($user && ! empty($item['name']) && ($to = $item['save_to'] ?? null) && isset(self::SAVE_TO[$to]) && filled($user->{$to})) {
                $answers[$item['name']] = $to === 'marketing_opt_in' ? (bool) $user->{$to} : (string) $user->{$to};
            }
        }
        if (self::setting($form, 'remember') && $last = self::latest($form, $user)) {
            $answers = array_replace($answers, (array) $last->data);
        }

        return $answers;
    }

    /** Copies answers to the account where the form says so. The email address is never changed here. */
    public static function saveToAccount(FormDefinition $form, array $answers, User $user): void
    {
        $changes = [];
        foreach ((array) $form->fields as $item) {
            $to = $item['save_to'] ?? null;
            if (! $to || $to === 'email' || ! isset(self::SAVE_TO[$to]) || ! array_key_exists($item['name'] ?? '', $answers)) {
                continue;
            }
            $value = $answers[$item['name']];
            $changes[$to] = $to === 'marketing_opt_in' ? (bool) $value : (is_array($value) ? implode(', ', $value) : ($value === null ? null : (string) $value));
        }
        if ($changes) {
            $user->forceFill($changes)->save();
        }
    }

    /** "Label: answer" lines for emails, the admin panel and exports. */
    public static function readable(FormDefinition $form, array $data): array
    {
        $lines = [];
        foreach ((array) $form->fields as $item) {
            $name = $item['name'] ?? null;
            if (! $name || ! array_key_exists($name, $data)) {
                continue;
            }
            $value = $data[$name];
            if (($item['type'] ?? '') === 'group') {
                foreach (array_values((array) $value) as $i => $row) {
                    $parts = collect((array) ($item['fields'] ?? []))->filter(fn ($s) => filled($row[$s['name'] ?? ''] ?? null))
                        ->map(fn ($s) => ($s['label'] ?? $s['name']).': '.self::text($row[$s['name']]))->implode('; ');
                    $lines[($item['label'] ?? $name).' '.($i + 1)] = $parts;
                }

                continue;
            }
            $lines[$item['label'] ?? $name] = self::text($value);
        }

        return $lines;
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => implode(', ', array_map(fn ($v) => is_array($v) ? json_encode($v) : (string) $v, $value)),
            default => (string) $value,
        };
    }
}
