<?php

namespace App\Support;

use App\Models\Course;
use App\Models\User;
use App\Services\EnrolmentService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class BulkEnrol
{
    /** Enrol everyone in a CSV (header row with "email", optional first_name/last_name/company). Returns count. */
    public static function fromCsv(string $path, Course $course, EnrolmentService $svc): int
    {
        $fh = fopen($path, 'r');
        $header = array_map(fn ($h) => Str::snake(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), fgetcsv($fh) ?: []);
        $n = 0;
        while (($row = fgetcsv($fh)) !== false) {
            $r = array_combine($header, array_pad($row, count($header), null));
            $email = strtolower(trim($r['email'] ?? ''));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $user = User::firstOrCreate(['email' => $email], [
                'first_name' => $r['first_name'] ?? null,
                'last_name' => $r['last_name'] ?? null,
                'name' => trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')) ?: Str::before($email, '@'),
                'company' => $r['company'] ?? null,
                'password' => Hash::make(Str::random(32)),
            ]);
            if ($user->wasRecentlyCreated) {
                $user->assignRole('learner');
                Password::sendResetLink(['email' => $email]);
            }
            $svc->enrol($user, $course, 'admin');
            $n++;
        }
        fclose($fh);

        return $n;
    }
}
