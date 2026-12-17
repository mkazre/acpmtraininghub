<?php

namespace App\Services\GlueUp;

use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\User;
use App\Services\CompanyService;
use App\Services\Memberships;
use App\Support\AlertHooks;
use App\Support\IdNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Brings the Excel exports of Glue Up into the Training Hub: companies, members and contacts (leads).
 * It can run as often as needed. Records are recognised by their Glue Up number or email address; what ACPM
 * already has is never overwritten, except the membership itself (type, number, dates) from the members export.
 */
class GlueUpImport
{
    public const FOLDER = 'imports/glue-up';

    /** Typed by people who had no company to enter. */
    private const NO_COMPANY = ['private', 'tbc', 'tba', 'n a', 'na', 'none', 'no', 'nil', 'self', 'self employed', 'selfemployed', 'unemployed', 'individual', 'personal', 'student', 'freelance', 'not applicable', 'test'];

    private const PROVINCES = [
        'Gauteng' => ['gauteng', 'guateng', 'gauten', 'gp'], 'KwaZulu-Natal' => ['kwazulunatal', 'kzn', 'kwazulunatala'], 'Western Cape' => ['westerncape', 'westernacape', 'western', 'wc'],
        'Eastern Cape' => ['easterncape', 'eaterncape', 'essterncape', 'ec'], 'Northern Cape' => ['northerncape', 'nc'], 'Free State' => ['freestate', 'freestatw', 'orangefreestate', 'fs'],
        'North West' => ['northwest', 'nw'], 'Limpopo' => ['limpopo', 'lp'], 'Mpumalanga' => ['mpumalanga', 'mp'],
    ];

    private array $count;

    /** @var array<string, string[]> */
    private array $notes;

    /** @var array<int, int> Glue Up company number => company id */
    private array $companyIds;

    /** @var array<string, int> plain company name => company id */
    private array $companyNames;

    /** @var array<int, true> */
    private array $touchedCompanies;

    private array $staff;

    private string $label;

    public function __construct(private Memberships $memberships, private CompanyService $companies) {}

    /**
     * @param  string[]  $paths  the exports, in any order
     * @param  bool  $try  count everything, save nothing
     * @return array{count: array<string, int>, notes: array<string, string[]>, files: string[]}
     */
    public function run(array $paths, bool $try = false): array
    {
        $files = [];
        foreach ($paths as $path) {
            $file = ExportFile::read($path);
            if (isset($files[$file->type])) {
                throw new GlueUpException('There are two '.$file->type.' files. Please add each export once.');
            }
            $files[$file->type] = $file;
        }
        if (! $files) {
            throw new GlueUpException('Please add at least one file.');
        }

        $this->count = array_fill_keys(['companies_new', 'companies_known', 'companies_joined', 'members_new', 'members_known', 'lapsed_new', 'lapsed_known', 'leads_new', 'leads_known', 'leads_converted', 'people_linked', 'id_numbers', 'opted_out'], 0);
        $this->notes = [];
        $this->touchedCompanies = [];
        $this->label = 'Glue Up export '.now()->format('j M Y');

        DB::beginTransaction();
        try {
            $this->loadCompanies();
            isset($files['companies']) && $this->importCompanies($files['companies']->rows);
            isset($files['members']) && $this->importMembers($files['members']->rows);
            isset($files['contacts']) && $this->importContacts($files['contacts']->rows);
            $this->checks();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        $try ? DB::rollBack() : DB::commit();

        if (! $try) {
            $this->connectAccounts();
            $c = $this->count;
            AlertHooks::raise('lead_import', 'Glue Up records imported', [
                'Members added: '.$c['members_new']."\nFormer members added: ".$c['lapsed_new']."\nLeads added: ".$c['leads_new']."\nCompanies added: ".$c['companies_new'],
                auth()->user() ? 'By '.auth()->user()->name.'.' : null,
            ], url('/admin/acpm-members'));
        }

        return ['count' => $this->count, 'notes' => $this->notes, 'files' => array_keys($files)];
    }

    // ── Companies ──

    private function loadCompanies(): void
    {
        $this->companyIds = $this->companyNames = [];
        foreach (Company::orderBy('id')->get(['id', 'search_name', 'glueup_company_id', 'glueup_aliases', 'source']) as $c) {
            foreach (array_filter([$c->glueup_company_id, ...(array) $c->glueup_aliases]) as $id) {
                $this->companyIds[$id] = $c->id;
            }
            // Anyone can open an account under any company name, so a self-made account is never taken for the one in Glue Up
            if (! in_array($c->source, ['signup', 'order'])) {
                $this->companyNames[$c->search_name] ??= $c->id;
            }
        }
        $this->staff = CompanyMember::get(['company_id', 'email'])->mapWithKeys(fn ($m) => [$m->company_id.'|'.$m->email => true])->all();
    }

    private function importCompanies(array $rows): void
    {
        foreach ($rows as $r) {
            $name = $this->companyName($r['company_name']);
            if (! $name) {
                continue;
            }
            $known = $this->companyIds[$r['company_id']] ?? $this->companyNames[Company::normalise($name)] ?? null;
            $company = $known ? Company::find($known) : new Company(['name' => $name, 'source' => 'import', 'is_listed' => false]);
            $type = $this->corporateType($r['membership_type'] ?? null);
            $values = [
                'email' => $this->email($r['email_address'] ?? null), 'website' => $this->url($r['website'] ?? null), 'phone' => $this->text($r['phone'] ?? null, 60),
                'contact_name' => $this->text($r['contact_person'] ?? null), 'contact_phone' => $this->text($r['contact_telephone'] ?? null, 60),
                'address' => $this->text($r['address'] ?? null, 500), 'city' => $this->text($r['city'] ?? null),
                'province' => $this->province($r['state_province'] ?? null) ?? $this->province($r['billing_state_province'] ?? null),
                'country' => $this->text($r['country_region'] ?? null, 60) ?? $this->text($r['billing_country_region'] ?? null, 60),
                'postal_code' => $this->text($r['postal_code_zip_code'] ?? null, 30) ?? $this->text($r['billing_postal_code_zip_code'] ?? null, 30),
                'member_no' => $this->number($r['membership_number'] ?? null), 'is_sponsor' => $this->yes($r['event_sponsor'] ?? null), 'glueup_created_at' => $this->date($r['date_created'] ?? null),
                ...$this->seals($r),
            ];
            if ($company->contact_email || $company->contact_user_id) {
                unset($values['contact_name']); // belongs with the address of the main contact
            }
            $this->memberships->fillBlanks($company, $values);
            if ($type && ! $company->membership_status) {
                $company->fill(['membership_type' => $type, 'membership_status' => $this->yes($r['active_member'] ?? null) ? 'active' : 'lapsed', 'is_listed' => true]);
            }
            if (! $company->glueup_company_id) {
                $company->glueup_company_id = $r['company_id'];
            } elseif ($company->glueup_company_id != $r['company_id']) {
                $company->glueup_aliases = array_values(array_unique([...(array) $company->glueup_aliases, (int) $r['company_id']]));
            }
            $sameFile = $known && isset($this->touchedCompanies[$known]);
            $this->count[$sameFile ? 'companies_joined' : ($company->exists ? 'companies_known' : 'companies_new')]++;
            $company->save();
            $this->touchedCompanies[$company->id] = true;
            $this->companyIds[$r['company_id']] = $company->id;
            $this->companyNames[$company->search_name] ??= $company->id;
        }
    }

    private function companyId(?string $name): ?int
    {
        $name = $this->companyName($name);
        if (! $name) {
            return null;
        }
        if (! isset($this->companyNames[$key = Company::normalise($name)])) {
            $company = Company::create(['name' => $name, 'source' => 'import', 'is_listed' => false]);
            $this->count['companies_new']++;
            $this->companyNames[$key] = $company->id;
        }

        return $this->companyNames[$key];
    }

    private function staffOf(?int $companyId, GlueUpMember|Lead $person): void
    {
        if (! $companyId || ! $person->email || isset($this->staff[$key = $companyId.'|'.$person->email])) {
            return;
        }
        CompanyMember::create(['company_id' => $companyId, 'email' => $person->email, 'first_name' => $person->first_name, 'last_name' => $person->last_name, 'status' => 'listed', 'source' => 'import']);
        $this->staff[$key] = true;
        $this->count['people_linked']++;
    }

    // ── Members ──

    private function importMembers(array $rows): void
    {
        // People with their own and their company's membership appear twice; their own one counts for them
        $rows = collect($rows)->sortBy(fn ($r) => $this->isCorporate($r) ? 1 : 0)->values();
        $seen = [];
        foreach ($rows as $r) {
            $corporate = $this->isCorporate($r);
            $companyId = $corporate ? $this->corporateMember($r) : $this->companyId($r['company_name'] ?? null);
            if (isset($seen[$r['contact_id']])) {
                $corporate && $this->staffOf($companyId, $seen[$r['contact_id']]);

                continue;
            }

            $email = $this->email($r['email_address'] ?? null);
            $email || $this->note('People without a working email address', trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')).' (member)');
            $member = $this->member((int) $r['contact_id'], $email);
            if (! $member && $lead = $this->lead((int) $r['contact_id'], $email)) {
                $member = $this->memberships->convert($lead, ['source' => $this->label], 'Glue Up export');
                $this->count['leads_converted']++;
            }
            $isNew = ! $member;
            $member ??= new GlueUpMember(['source' => $this->label]);
            $class = $this->text($r['internal_membership_type_name'] ?? null);
            $this->memberships->fillBlanks($member, [
                ...$this->person($r), 'email' => $email, 'company_id' => $companyId, 'glueup_contact_id' => (int) $r['contact_id'],
                'nationality' => $this->nationality($r['nationality'] ?? null), 'phone' => $this->phone($r['cellphone_number'] ?? null) ?? $this->phone($r['phone'] ?? null),
                'details' => array_filter(['Payment plan' => $this->real($r['payment_plan'] ?? null), 'Registered in Glue Up' => $this->yes($r['registered_user'] ?? null) ? 'Yes' : null]),
                ...($corporate ? [] : $this->seals($r)),
            ]);
            $until = $this->date($r['expiration_date'] ?? null);
            $member->fill(array_filter([
                'membership_type' => $corporate ? 'Through company: '.$class : ($this->text($r['membership_type'] ?? null) ?? $class),
                'membership_class' => $class,
                'member_no' => $this->number($r['acpm_membership_number'] ?? null),
                'member_since' => $this->date($r['member_since'] ?? null),
            ]));
            // An older file must not shorten a membership that was renewed here since
            if ($isNew || ! $member->expires_at || $until?->startOfDay()->gt($member->expires_at)) {
                $member->fill(['expires_at' => $until, 'ended' => false, 'left_at' => null]);
            }
            if (($id = IdNumber::clean($r['id_or_passport_number'] ?? null)) && ! IdNumber::read($member)) {
                $member->id_number = $id;
                $this->count['id_numbers']++;
                IdNumber::suspicious($id) && $this->note('ID numbers that do not look right', $this->who($member));
            }
            $member->save();
            $seen[$r['contact_id']] = $member;
            $this->count[$isNew ? 'members_new' : 'members_known']++;
            $this->staffOf($companyId, $member);
            if (! $corporate && $class && $this->rank($class) !== $this->rank((string) $member->membership_type)) {
                $this->note('Two different membership types in Glue Up', $this->who($member).': "'.$class.'" and "'.$member->membership_type.'"');
            }
            if (! $corporate && ! $member->member_no) {
                $this->note('Members without a membership number', $this->who($member));
            }
        }
    }

    private function isCorporate(array $r): bool
    {
        return str_contains(strtolower((string) ($r['internal_membership_type_name'] ?? '')), 'corporate');
    }

    /** A company's membership. The person in the row looks after it, so they become the main contact once they sign up. */
    private function corporateMember(array $r): ?int
    {
        $names = array_values(array_filter([$r['name'] ?? null, $r['company_name'] ?? null, $r['admin_contact_company'] ?? null], fn ($n) => (bool) $this->companyName($n)));
        if (! $names) {
            $this->note('Company memberships without a company name', trim($r['first_name'].' '.$r['last_name']));

            return null;
        }
        // Several names may be given. The one that Glue Up marks as a corporate member is the right one.
        $id = collect($names)->map(fn ($n) => $this->companyNames[Company::normalise($n)] ?? null)->filter()
            ->first(fn ($id) => Company::whereKey($id)->whereNotNull('membership_status')->exists()) ?? $this->companyId($names[0]);
        $company = Company::find($id);
        $until = $this->date($r['expiration_date'] ?? null);
        $this->memberships->fillBlanks($company, [
            'member_no' => $this->number($r['membership_number'] ?? null), 'contact_phone' => $this->text($r['contact_telephone'] ?? null, 60),
            'email' => $this->email($r['email_address_2'] ?? null), 'address' => $this->text($r['address_2'] ?? null, 500), 'city' => $this->text($r['city_2'] ?? null),
            'country' => $this->text($r['country_region_2'] ?? null, 60), 'website' => $this->url($r['website'] ?? null), 'member_since' => $this->date($r['member_since'] ?? null),
            ...$this->seals(['seal_url' => $r['seal_url_2'] ?? null, 'certificate_pdf_url' => $r['certificate_pdf_url_2'] ?? null, 'certificate_image_url' => $r['certificate_image_url_2'] ?? null]),
        ]);
        if (! $company->membership_expires_at || $until?->startOfDay()->gt($company->membership_expires_at)) {
            $company->fill(['membership_expires_at' => $until, 'membership_left_at' => null]);
        }
        $company->fill(['membership_type' => $this->corporateType($r['internal_membership_type_name']), 'membership_status' => 'active', 'is_listed' => true]);
        $email = $this->email($r['admin_contact_email'] ?? null) ?? $this->email($r['email_address'] ?? null);
        if (! $company->contact_user_id && ! $company->contact_email && $email) {
            $company->fill(['contact_email' => $email, 'contact_name' => trim($this->text($r['admin_contact_first_name'] ?? null).' '.$this->text($r['admin_contact_last_name'] ?? null)) ?: null]);
        }
        $company->save();

        return $company->id;
    }

    // ── Contacts: leads, former members, and more details about members ──

    private function importContacts(array $rows): void
    {
        foreach ($rows as $r) {
            $email = $this->email($r['email_address'] ?? null);
            if (! $email && ! $this->member((int) $r['contact_id'], null)) {
                $this->note('People without a working email address', trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')).' (not imported)');

                continue;
            }
            $companyId = $this->companyId($r['company'] ?? null);
            $number = $this->number($r['acpm_membership_number'] ?? null);
            $values = [
                ...$this->person($r), 'email' => $email, 'company' => $this->companyName($r['company'] ?? null), 'company_id' => $companyId, 'glueup_contact_id' => (int) $r['contact_id'],
                'phone' => $this->phone($r['phone'] ?? null), 'lists' => $this->lists($r['contact_lists'] ?? null), 'events_registered' => (int) ($r['total_registered_events'] ?? 0),
                'is_speaker' => $this->yes($r['event_speaker'] ?? null), 'owner' => $this->real($r['owner'] ?? null), 'glueup_created_at' => $this->date($r['date_created'] ?? null),
                'details' => array_filter([
                    'Billing address' => $this->text(implode(', ', array_filter([$r['billing_address'] ?? null, $r['billing_city'] ?? null, $r['billing_state_province'] ?? null, $r['billing_postal_code_zip_code'] ?? null, $r['billing_country_region'] ?? null])), 400),
                    'Registered in Glue Up' => $this->yes($r['registered_user'] ?? null) ? 'Yes' : null,
                    'Works for a corporate member' => $this->yes($r['company_is_member'] ?? null) ? 'Yes' : null,
                ]),
            ];
            $unsubscribed = $this->yes($r['unsubscribed'] ?? null);
            if ($unsubscribed || $this->yes($r['suppressed'] ?? null)) {
                $values += ['consent' => 'no', 'consent_at' => now(), 'consent_source' => $unsubscribed ? 'Unsubscribed in Glue Up' : 'Suppressed in Glue Up'];
                $this->count['opted_out']++;
            }
            $member = $this->member((int) $r['contact_id'], $email);
            $lead = $member ? null : $this->lead((int) $r['contact_id'], $email);
            $active = $this->yes($r['active_member'] ?? null);
            // ACPM's rule: a membership number or the Expired Members list means they were a member before
            $former = ! $active && ($number || in_array('Expired Members', $values['lists']));

            if ($lead && $active) {
                $member = $this->memberships->convert($lead, ['source' => $this->label], 'Glue Up export');
                $this->count['leads_converted']++;
                $lead = null;
            }
            if ($member || (! $lead && ($active || $former))) {
                $isNew = ! $member;
                $member ??= new GlueUpMember(['source' => $this->label, 'ended' => $former]);
                $this->memberships->fillBlanks($member, $values + ['member_no' => $number, 'membership_type' => $this->text($r['membership_type'] ?? null), ...$this->seals($r)]);
                $member->save();
                $former ? $this->count[$isNew ? 'lapsed_new' : 'lapsed_known']++ : $isNew && $this->count['members_new']++;
                $this->staffOf($companyId, $member);

                continue;
            }
            $isNew = ! $lead;
            $lead ??= new Lead(['source' => $this->label]);
            $this->memberships->fillBlanks($lead, $values + ['interest' => $this->text($r['membership_type'] ?? null)]);
            $lead->save();
            $this->count[$isNew ? 'leads_new' : 'leads_known']++;
            $this->staffOf($companyId, $lead);
        }
    }

    private function member(int $id, ?string $email): ?GlueUpMember
    {
        return GlueUpMember::where('glueup_contact_id', $id)->first()
            ?? ($email ? GlueUpMember::where('email', $email)->whereNull('glueup_contact_id')->first() : null);
    }

    private function lead(int $id, ?string $email): ?Lead
    {
        return Lead::open()->where('glueup_contact_id', $id)->first() ?? ($email ? Lead::open()->where('email', $email)->first() : null);
    }

    // ── Afterwards ──

    private function checks(): void
    {
        $twice = GlueUpMember::whereNotNull('member_no')->get(['id', 'member_no', 'first_name', 'last_name', 'email'])->groupBy('member_no')->filter(fn (Collection $g) => $g->count() > 1);
        foreach ($twice as $number => $people) {
            $this->note('The same membership number for more than one person', $number.': '.$people->map(fn ($m) => $this->who($m))->implode(' and '));
        }
        $twice = Company::whereNotNull('member_no')->get(['id', 'name', 'member_no', 'membership_status'])->groupBy('member_no')->filter(fn (Collection $g) => $g->count() > 1);
        foreach ($twice as $number => $companies) {
            $this->note('The same corporate number for two companies (merge them if they are one)', $number.': '.$companies->map(fn ($c) => $c->name.' ('.$c->membership_status.')')->implode(' and '));
        }
        $lapsed = User::where('is_member', true)->whereNotNull('email_verified_at')->whereIn('email', GlueUpMember::where('is_active', false)->whereNotNull('email')->select('email'))->get();
        foreach ($lapsed as $user) {
            $this->note('Training Hub accounts that lose member prices, because the membership has lapsed', $user->name.' ('.$user->email.')');
        }
    }

    private function connectAccounts(): void
    {
        $this->memberships->linkAll();
        User::whereNotNull('email_verified_at')
            ->where(fn ($q) => $q->whereIn('email', CompanyMember::where('source', 'import')->where('status', 'listed')->select('email'))
                ->orWhereIn('email', Company::whereNull('contact_user_id')->whereNotNull('contact_email')->select('contact_email')))
            ->eachById(fn (User $user) => $this->companies->linkUser($user));
        Lead::open()->whereNull('user_id')->whereIn('email', User::select('email'))->get()
            ->each(fn (Lead $l) => $l->update(['user_id' => User::where('email', $l->email)->value('id')]));
    }

    /** Uploaded exports hold personal details: whatever was not imported within a day is removed. */
    public static function forgetOldFiles(): void
    {
        rescue(function () {
            $disk = Storage::disk('local');
            // half-finished uploads too: these files hold personal details
            foreach ([...$disk->files(self::FOLDER), ...$disk->files('livewire-tmp')] as $file) {
                $disk->lastModified($file) < now()->subDay()->timestamp && $disk->delete($file);
            }
        });
    }

    // ── Cleaning ──

    private function person(array $r): array
    {
        [$first, $last] = $this->names($this->text($r['first_name'] ?? null), $this->text($r['last_name'] ?? null));

        return [
            'first_name' => $first, 'last_name' => $last, 'company' => $this->companyName($r['company_name'] ?? null),
            'title' => collect(['Mr', 'Mrs', 'Miss', 'Ms'])->first(fn ($t) => filled($r['title_'.strtolower($t)] ?? null)),
            'position' => $this->real($r['title_position'] ?? null), 'gender' => $this->gender($r['gender'] ?? null), 'date_of_birth' => $this->birthday($r['date_of_birth'] ?? null),
            'address' => $this->text($r['address'] ?? null, 255), 'city' => $this->real($r['city'] ?? null), 'province' => $this->province($r['state_province'] ?? null),
            'country' => $this->real($r['country_region'] ?? null, 60), 'postal_code' => $this->real($r['postal_code_zip_code'] ?? null, 30),
        ];
    }

    /** THABO MOKOENA becomes Thabo Mokoena, and a full name that was typed into both fields is divided over them. */
    private function names(?string $first, ?string $last): array
    {
        if ($first && $last && mb_strtolower($first) === mb_strtolower($last) && substr_count($first, ' ') === 1) {
            [$first, $last] = explode(' ', $first);
        }
        $tidy = fn (?string $name) => $name && mb_strlen($name) > 3 && mb_strtoupper($name) === $name && $name !== 'ACPM' ? mb_convert_case($name, MB_CASE_TITLE) : $name;

        return [$tidy($first), $tidy($last)];
    }

    private function text(mixed $value, int $max = 120): ?string
    {
        $value = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** Text, unless it only says that there is nothing to say. */
    private function real(mixed $value, int $max = 120): ?string
    {
        $value = $this->text($value, $max);

        return $value !== null && in_array(strtolower(trim($value, ' .-/')), ['', 'n/a', 'na', 'none', 'tbc', 'tba', 'nil', 'null']) ? null : $value;
    }

    private function yes(mixed $value): bool
    {
        return strtolower((string) $this->text($value)) === 'yes';
    }

    private function number(mixed $value): ?string
    {
        return $this->real($value, 60);
    }

    private function email(mixed $value): ?string
    {
        $email = strtolower((string) $this->text($value, 190));

        // "tbc1@email.com" was typed to get past a form, and may be the mailbox of a stranger
        return filter_var($email, FILTER_VALIDATE_EMAIL) && ! preg_match('/^(tbc|tba|none|noemail|unknown)[\d._-]*@|@example\./', $email) ? $email : null;
    }

    private function phone(mixed $value): ?string
    {
        $phone = $this->real($value, 60);

        return $phone && strlen(preg_replace('/\D/', '', $phone)) >= 7 ? $phone : null;
    }

    private function url(mixed $value): ?string
    {
        $url = (string) $this->text($value, 1000);

        return strlen($url) <= 190 && preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) ? $url : null;
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::parse($value->format('Y-m-d H:i:s'));
        }
        $value = $this->text($value);

        return $value && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) ? rescue(fn () => Carbon::parse($value), null, false) : null;
    }

    private function birthday(mixed $value): ?string
    {
        $date = $this->date($value);

        return $date && $date->year > 1915 && $date->lt(now()->subYears(14)) ? $date->toDateString() : null;
    }

    private function gender(mixed $value): ?string
    {
        $value = strtolower((string) $this->text($value));

        return match (true) {
            str_starts_with($value, 'f') => 'Female',
            in_array($value, ['m', 'male', 'make', 'nale']) => 'Male',
            default => null,
        };
    }

    private function nationality(mixed $value): ?string
    {
        $value = $this->real($value, 60);

        return $value === 'South Africa' ? 'South African' : $value;
    }

    /** One spelling for each South African province; anything else stays as typed. */
    private function province(mixed $value): ?string
    {
        $value = $this->real($value, 60);
        $plain = preg_replace('/(province|region|town)$/', '', preg_replace('/[^a-z]/', '', strtolower((string) $value)));
        foreach (self::PROVINCES as $name => $spellings) {
            if (in_array($plain, $spellings, true)) {
                return $name;
            }
        }

        return $value && ! is_numeric($value) ? $value : null;
    }

    private function companyName(mixed $value): ?string
    {
        $name = $this->text($value, 190);
        $plain = $name === null ? '' : Company::normalise($name);

        return $plain === '' || in_array($plain, self::NO_COMPANY, true) ? null : $name;
    }

    private function corporateType(mixed $value): ?string
    {
        $value = strtolower((string) $this->text($value));

        return $value === '' ? null : (str_contains($value, 'assoc') ? 'Associate Corporate Member' : 'Full Corporate Member');
    }

    /** Full, associate, affiliate …: enough to notice that two fields of Glue Up disagree. */
    private function rank(string $type): string
    {
        return collect(['associate', 'affiliate', 'graduate', 'full'])->first(fn ($r) => str_contains(strtolower($type), $r), '');
    }

    private function lists(mixed $value): array
    {
        return array_values(array_filter(array_map('trim', explode(';', (string) $value))));
    }

    /** Only links to PrivySeal: some people pasted paths on their own computer or private cloud folders. */
    private function seals(array $r): array
    {
        $link = function (mixed $value) {
            $url = (string) $this->text($value, 1000);
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));

            return strlen($url) <= 300 && str_starts_with(strtolower($url), 'https://') && ($host === 'privyseal.io' || str_ends_with($host, '.privyseal.io')) ? $url : null;
        };

        return ['seal_url' => $link($r['seal_url'] ?? null), 'certificate_url' => $link($r['certificate_pdf_url'] ?? null), 'certificate_image_url' => $link($r['certificate_image_url'] ?? null)];
    }

    private function who(GlueUpMember $m): string
    {
        return $m->name.($m->email && $m->name !== $m->email ? ' ('.$m->email.')' : '');
    }

    private function note(string $what, string $who): void
    {
        $this->notes[$what][] = Str::limit($who, 200);
    }
}
