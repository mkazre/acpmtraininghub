<?php

namespace App\Support;

use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Str;

/** Reads a contact export from Glue Up (or any CSV with an email column). */
class LeadImport
{
    private const COLUMNS = [
        'email' => ['email', 'email_address', 'e_mail', 'primary_email', 'work_email'],
        'first_name' => ['first_name', 'firstname', 'given_name', 'name'],
        'last_name' => ['last_name', 'lastname', 'family_name', 'surname'],
        'phone' => ['phone', 'phone_number', 'mobile', 'mobile_number', 'cell', 'cellphone'],
        'company' => ['company', 'company_name', 'organisation', 'organization', 'employer'],
    ];

    /** @return array{added: int, updated: int, skipped: int}|null null when there is no email column */
    public static function run(string $path, bool $consented, ?string $proof): ?array
    {
        $text = (string) file_get_contents($path);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $file = fopen('php://temp', 'r+');
        fwrite($file, preg_replace('/^\xEF\xBB\xBF/', '', $text));
        rewind($file);
        $first = (string) strtok($text, "\n");
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $h)), '_'), fgetcsv($file, null, $separator) ?: []);
        $at = array_map(fn ($names) => collect($names)->map(fn ($n) => array_search($n, $header, true))->first(fn ($i) => $i !== false), self::COLUMNS);
        if ($at['email'] === null) {
            return null;
        }

        $count = ['added' => 0, 'updated' => 0, 'skipped' => 0];
        while (($row = fgetcsv($file, null, $separator)) !== false) {
            $value = fn (string $key) => $at[$key] === null ? null : (Str::limit(trim((string) ($row[$at[$key]] ?? '')), $key === 'phone' ? 60 : 190, '') ?: null);
            $email = strtolower((string) $value('email'));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || User::where('email', $email)->exists() || GlueUpMember::where('email', $email)->exists()) {
                $count['skipped']++; // not an address, or already a learner or a member

                continue;
            }
            $lead = Lead::firstOrNew(['email' => $email], ['source' => 'Import '.now()->format('j M Y')]);
            $lead->fill(array_filter(['first_name' => $value('first_name'), 'last_name' => $value('last_name'), 'phone' => $value('phone'), 'company' => $value('company')]));
            if ($consented && $lead->consent === 'unknown') { // never overrides somebody who opted out
                $lead->fill(['consent' => 'yes', 'consent_at' => now(), 'consent_source' => $proof]);
            }
            $count[$lead->exists ? 'updated' : 'added']++;
            $lead->save();
        }

        AlertHooks::raise('lead_import', 'Leads imported: '.$count['added'].' added, '.$count['updated'].' updated', [$count['skipped'].' rows were skipped.', auth()->user() ? 'By '.auth()->user()->name.'.' : null], url('/admin/leads'));

        return $count;
    }
}
