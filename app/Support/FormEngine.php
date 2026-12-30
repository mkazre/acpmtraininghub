<?php

namespace App\Support;

use App\Models\Company;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\User;
use App\Services\ProgrammeSessions;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Everything a form built in the admin panel can do: steps, fields that show only after certain answers,
 * repeating groups, dropdowns whose choices depend on another answer, file uploads, date ranges,
 * durations that work themselves out, fields only staff fill in, and answers saved to the learner's account
 * or to a candidate's case. Nothing here knows about any particular form.
 */
class FormEngine
{
    /** Item types that hold an answer. */
    public const INPUTS = ['text', 'email', 'tel', 'number', 'date', 'daterange', 'url', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'company', 'file', 'group', 'password', 'duration', 'sessions'];

    /** Item types that can sit inside a repeating group. */
    public const NESTABLE = ['heading', 'paragraph', 'text', 'email', 'tel', 'number', 'date', 'daterange', 'url', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'company', 'file', 'duration'];

    /** Account fields an answer can be copied to, so it is filled in on the account too. */
    public const SAVE_TO = [
        'email' => 'Email address (account)', 'first_name' => 'First name', 'last_name' => 'Surname', 'phone' => 'Phone',
        'company' => 'Company', 'member_no' => 'ACPM membership number', 'membership_grade' => 'Membership grade',
        'council' => 'Professional council', 'council_reg_no' => 'Council registration number', 'marketing_opt_in' => 'Agrees to marketing emails',
    ];

    /** Candidate case fields an answer can fill in, when the form is on the Structured Candidacy register. */
    public const CASE_FIELDS = [
        'stream_claimed' => 'Intended stream (CM / CPM)', 'council_status_claimed' => 'Council registration status',
        'council_category' => 'Council category', 'registration_number' => 'Council registration number',
        'employer' => 'Current employer', 'job_title' => 'Job title', 'province' => 'Province',
    ];

    public const OPERATORS = ['is' => 'is', 'is_not' => 'is not', 'any_of' => 'is one of (one per line)', 'filled' => 'is answered', 'empty' => 'is not answered'];

    /** File types allowed when a file field does not say. */
    public const DEFAULT_FILE_TYPES = 'pdf, doc, docx, jpg, jpeg, png';

    /** File types a form may ever accept. Programs and scripts are never allowed. */
    public const SAFE_FILE_TYPES = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'ppt', 'pptx', 'txt', 'rtf', 'odt', 'ods', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'zip'];

    /** @return list<array{title: ?string, description: ?string, items: list<array>}> */
    public static function steps(FormDefinition $form, string $audience = 'public'): array
    {
        $steps = [];
        $current = null;
        foreach (self::items($form, $audience) as $item) {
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

    /** The items the applicant fills in ("public"), or only the ones staff fill in ("staff"). */
    public static function items(FormDefinition $form, string $audience = 'public'): array
    {
        return array_values(array_filter((array) $form->fields, fn ($item) => (($item['audience'] ?? 'public') === 'staff') === ($audience === 'staff')));
    }

    public static function hasStaffFields(FormDefinition $form): bool
    {
        return (bool) self::items($form, 'staff');
    }

    /** Forms that need the step-by-step page rather than the plain one. */
    public static function isAdvanced(FormDefinition $form): bool
    {
        foreach ((array) $form->fields as $item) {
            if (in_array($item['type'] ?? '', ['step', 'group', 'company', 'password', 'checkboxes', 'paragraph', 'file', 'daterange', 'duration', 'sessions'], true)
                || ! empty($item['show_if']) || ! empty($item['options_from']) || ! empty($item['save_to']) || ! empty($item['approx'])
                || ! empty($item['case_field']) || ($item['audience'] ?? 'public') === 'staff') {
                return true;
            }
        }

        return (bool) (self::setting($form, 'remember') || self::setting($form, 'drafts') || self::setting($form, 'account') === 'required');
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
        $values = array_map(fn ($v) => mb_strtolower(trim(is_array($v) ? implode(' ', $v) : (string) $v)), is_array($value) ? array_values($value) : [$value]);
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
        if (($item['type'] ?? '') === 'sessions') {
            // sessions still open to choose, worked out when the form shows, so two people cannot take the same hour
            return array_keys(array_filter(app(ProgrammeSessions::class)->choices($item), fn ($c) => $c['open']));
        }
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

    /** File extensions a file field accepts. */
    public static function fileTypes(array $item): array
    {
        $wanted = collect(preg_split('/[\s,;]+/', mb_strtolower((string) ($item['accept'] ?? '') ?: self::DEFAULT_FILE_TYPES)))
            ->map(fn ($e) => ltrim(trim($e), '.'))->filter()->unique()->values()->all();

        return array_values(array_intersect($wanted, self::SAFE_FILE_TYPES)) ?: ['pdf'];
    }

    public static function maxFiles(array $item): int
    {
        return max(1, min(20, (int) ($item['max_files'] ?? 1)));
    }

    public static function maxMegabytes(array $item): int
    {
        return max(1, min(50, (int) ($item['max_mb'] ?? 10)));
    }

    /**
     * "3 years 4 months" between two dates. The end is another answer, or today when left out.
     * Works inside a group too: the row's own answers are looked at first.
     */
    public static function duration(array $item, array $answers, ?array $row = null): ?string
    {
        $pick = function (string $key) use ($answers, $row) {
            if ($key === '') {
                return null;
            }
            [$field, $part] = array_pad(explode('.', $key, 2), 2, null);
            $value = $row !== null && array_key_exists($field, $row) ? $row[$field] : ($answers[$field] ?? null);
            if (is_array($value)) {
                $value = $part ? ($value[$part] ?? null) : ($value['from'] ?? null);
            }

            return $value;
        };
        $fromKey = (string) ($item['from_field'] ?? '');
        $toKey = (string) ($item['to_field'] ?? '');
        // a whole date range with nothing else named: from its start to its end (or today, if it is still going)
        if ($toKey === '' && $fromKey !== '' && ! str_contains($fromKey, '.')) {
            $range = $row !== null && array_key_exists($fromKey, $row) ? $row[$fromKey] : ($answers[$fromKey] ?? null);
            if (is_array($range)) {
                $toKey = $fromKey.'.to';
            }
        }
        $from = self::date($pick($fromKey));
        $to = $toKey === '' ? today() : self::date($pick($toKey));
        if ($toKey !== '' && ! $to) {
            [$field] = explode('.', $toKey);
            $range = $row[$field] ?? $answers[$field] ?? null;
            $to = is_array($range) && ! empty($range['present']) ? today() : null;
        }
        if (! $from || ! $to || $to->lt($from)) {
            return null;
        }
        $months = (int) floor($from->diffInMonths($to));

        return self::monthsText($months);
    }

    public static function monthsText(int $months): string
    {
        $y = intdiv($months, 12);
        $m = $months % 12;
        $parts = array_filter([$y ? $y.' '.($y === 1 ? 'year' : 'years') : null, $m || ! $y ? $m.' '.($m === 1 ? 'month' : 'months') : null]);

        return implode(' ', $parts);
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return rescue(fn () => Carbon::parse($value)->startOfDay(), null, false);
    }

    /** Validation rules for the items of one step that are showing. */
    public static function rules(array $items, array $answers, string $prefix = 'answers.'): array
    {
        $rules = [];
        foreach ($items as $item) {
            $type = $item['type'] ?? 'text';
            $name = $item['name'] ?? null;
            if (! $name || ! in_array($type, self::INPUTS, true) || $type === 'duration' || ! self::visible($item, $answers)) {
                continue;
            }
            $key = $prefix.$name;
            if ($type === 'group') {
                $rows = array_values((array) ($answers[$name] ?? []));
                $min = ! empty($item['required']) ? max(1, (int) ($item['min_rows'] ?? 1)) : 0;
                $rules[$key] = array_filter([$min ? 'required' : 'nullable', 'array', $min ? 'min:'.$min : null, 'max:'.max(1, (int) ($item['max_rows'] ?? 10))]);
                foreach ($rows as $i => $row) {
                    foreach ((array) ($item['fields'] ?? []) as $sub) {
                        if (! empty($sub['name']) && in_array($sub['type'] ?? 'text', self::INPUTS, true) && ($sub['type'] ?? '') !== 'duration' && self::visible($sub, $answers, (array) $row)) {
                            $rules += self::fieldRules($sub, $answers, $key.'.'.$i.'.'.$sub['name'], (array) $row);
                        }
                    }
                }

                continue;
            }
            $rules += self::fieldRules($item, $answers, $key);
        }

        return $rules;
    }

    /** @return array<string, array> rules keyed by the answer's path */
    private static function fieldRules(array $item, array $answers, string $key, ?array $row = null): array
    {
        $type = $item['type'] ?? 'text';
        $required = ! empty($item['required']);
        $base = $required ? ($type === 'checkbox' ? 'accepted' : 'required') : 'nullable';
        $choices = self::options($item, $answers, $row);

        $out = match ($type) {
            'daterange' => [
                $key => ['nullable', 'array'],
                $key.'.from' => [$required ? 'required' : 'nullable', 'date'],
                $key.'.to' => array_filter([($required && empty(($row ?? $answers)[$item['name']]['present'] ?? null)) && empty($item['to_optional']) ? 'required' : 'nullable', 'date', 'after_or_equal:'.$key.'.from']),
                $key.'.present' => ['nullable', 'boolean'],
            ],
            'file' => [
                $key => array_filter([$base, 'array', $required ? 'min:1' : null, 'max:'.self::maxFiles($item)]),
                $key.'.*' => ['string', 'max:64'],
            ],
            'sessions' => [
                $key => array_filter([$base, 'array', $required ? 'min:1' : null, (int) ($item['max'] ?? 0) > 0 ? 'max:'.(int) $item['max'] : null]),
                $key.'.*' => ['string', Rule::in($choices)],
            ],
            'checkboxes' => [
                $key => [$base, 'array'],
                $key.'.*' => $choices ? ['string', Rule::in($choices)] : ['string', 'max:500'],
            ],
            default => [$key => array_merge([$base], match ($type) {
                'email' => ['email:rfc', 'max:190'],
                'number' => ['numeric'],
                'date' => ['date'],
                'url' => ['url', 'max:500'],
                'checkbox' => ['boolean'],
                'textarea' => ['string', 'max:'.max(100, min(20000, (int) ($item['max_length'] ?? 10000)))],
                'password' => ['confirmed', Password::min(8)->letters()->numbers()],
                'select', 'radio' => $choices ? ['string', Rule::in($choices)] : ['string', 'max:500'],
                'company' => ['string', 'max:190'],
                default => ['string', 'max:500'],
            })],
        };
        if (! empty($item['approx']) && in_array($type, ['date', 'daterange'], true)) {
            $out[$key.'_approx'] = ['nullable', 'boolean'];
        }

        return $out;
    }

    /** Only the answers to items that showed, so a changed mind leaves nothing behind. Durations are worked out and kept. */
    public static function clean(FormDefinition $form, array $answers, string $audience = 'public'): array
    {
        $out = [];
        foreach (self::items($form, $audience) as $item) {
            $name = $item['name'] ?? null;
            $type = $item['type'] ?? 'text';
            if (! $name || $type === 'password' || ! in_array($type, self::INPUTS, true) || ! self::visible($item, $answers)) {
                continue;
            }
            if ($type === 'group') {
                $out[$name] = collect((array) ($answers[$name] ?? []))->map(function ($row) use ($item, $answers) {
                    $row = (array) $row;
                    $clean = [];
                    foreach ((array) ($item['fields'] ?? []) as $sub) {
                        if (! empty($sub['name']) && in_array($sub['type'] ?? 'text', self::INPUTS, true) && self::visible($sub, $answers, $row)) {
                            $clean += self::value($sub, $answers, $row);
                        }
                    }

                    return $clean;
                })->filter(fn ($row) => collect($row)->filter(fn ($v) => $v !== null && $v !== '' && $v !== [] && $v !== false)->isNotEmpty())->values()->all();

                continue;
            }
            $out += self::value($item, $answers);
        }

        return $out;
    }

    /** One answer as it is kept, plus its "approximate" mark where the field has one. */
    private static function value(array $item, array $answers, ?array $row = null): array
    {
        $name = $item['name'];
        $source = $row ?? $answers;
        $value = match ($item['type'] ?? 'text') {
            'duration' => self::duration($item, $answers, $row),
            'daterange' => array_filter([
                'from' => $source[$name]['from'] ?? null,
                'to' => ! empty($source[$name]['present']) ? null : ($source[$name]['to'] ?? null),
                'present' => ! empty($source[$name]['present']) ? true : null,
            ], fn ($v) => $v !== null && $v !== '') ?: null,
            'file' => array_values(array_filter((array) ($source[$name] ?? []), 'is_string')),
            default => $source[$name] ?? null,
        };
        $out = [$name => $value];
        if (! empty($item['approx']) && in_array($item['type'] ?? '', ['date', 'daterange'], true)) {
            $out[$name.'_approx'] = ! empty($source[$name.'_approx']);
        }

        return $out;
    }

    /** Ids of every file an answer set refers to. */
    public static function fileIds(FormDefinition $form, array $data, string $audience = 'public'): array
    {
        $ids = [];
        foreach (self::items($form, $audience) as $item) {
            $name = $item['name'] ?? null;
            if (! $name || ! array_key_exists($name, $data)) {
                continue;
            }
            if (($item['type'] ?? '') === 'file') {
                $ids = array_merge($ids, (array) $data[$name]);
            }
            if (($item['type'] ?? '') === 'group') {
                foreach ((array) $data[$name] as $row) {
                    foreach ((array) ($item['fields'] ?? []) as $sub) {
                        if (($sub['type'] ?? '') === 'file' && ! empty($sub['name'])) {
                            $ids = array_merge($ids, (array) ($row[$sub['name']] ?? []));
                        }
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($ids, 'is_string')));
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
        foreach (self::items($form) as $item) {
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
        foreach (self::items($form) as $item) {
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

    /** Answers that fill in fields on a candidate's case. */
    public static function caseValues(FormDefinition $form, array $answers): array
    {
        $values = [];
        foreach (self::items($form) as $item) {
            $to = $item['case_field'] ?? null;
            if ($to && isset(self::CASE_FIELDS[$to]) && array_key_exists($item['name'] ?? '', $answers)) {
                $v = $answers[$item['name']];
                $values[$to] = is_array($v) ? implode(', ', $v) : ($v === null || $v === '' ? null : mb_substr((string) $v, 0, 190));
            }
        }

        return $values;
    }

    /** Follow-up actions a form opens when certain fields are answered (e.g. "I will send my CV later"). */
    public static function followUps(FormDefinition $form, array $answers): array
    {
        $titles = [];
        foreach (self::items($form) as $item) {
            $name = $item['name'] ?? '';
            if (! empty($item['follow_up']) && $name !== '' && self::matches($answers[$name] ?? null, 'filled', '')) {
                $titles[] = (string) $item['follow_up'];
            }
        }

        return array_values(array_unique($titles));
    }

    /** "Label: answer" lines for emails, the admin panel and exports. */
    public static function readable(FormDefinition $form, array $data, array $files = [], string $audience = 'public'): array
    {
        $lines = [];
        foreach (self::items($form, $audience) as $item) {
            $name = $item['name'] ?? null;
            if (! $name || ! array_key_exists($name, $data)) {
                continue;
            }
            $value = $data[$name];
            if (($item['type'] ?? '') === 'group') {
                foreach (array_values((array) $value) as $i => $row) {
                    $parts = collect((array) ($item['fields'] ?? []))->filter(fn ($s) => filled($row[$s['name'] ?? ''] ?? null))
                        ->map(fn ($s) => ($s['label'] ?? $s['name']).': '.self::text($s, $row[$s['name']], $files, $row))->implode('; ');
                    $lines[($item['label'] ?? $name).' '.($i + 1)] = $parts;
                }

                continue;
            }
            $lines[$item['label'] ?? $name] = self::text($item, $value, $files, $data);
        }

        return $lines;
    }

    /** One answer as words. */
    public static function text(array $item, mixed $value, array $files = [], array $context = []): string
    {
        $type = $item['type'] ?? 'text';
        $approx = ! empty($item['approx']) && ! empty($context[($item['name'] ?? '').'_approx']) ? ' (approximate)' : '';

        return match (true) {
            $type === 'file' => collect((array) $value)->map(fn ($id) => $files[$id]['name'] ?? 'file')->implode(', '),
            $type === 'daterange' && is_array($value) => self::niceDate($value['from'] ?? null).' to '.(! empty($value['present']) ? 'present' : self::niceDate($value['to'] ?? null)).$approx,
            $type === 'date' => self::niceDate($value).$approx,
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => implode(', ', array_map(fn ($v) => is_array($v) ? json_encode($v) : (string) $v, $value)),
            default => (string) $value,
        };
    }

    public static function niceDate(mixed $value): string
    {
        $d = self::date($value);

        return $d ? $d->format('d/m/Y') : (string) ($value ?? '');
    }
}
