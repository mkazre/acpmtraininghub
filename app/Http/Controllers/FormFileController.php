<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Services\Candidacy\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Files uploaded with a form. Only the sender, staff who may see the form's answers, and people assigned to the candidate's case can open them. */
class FormFileController extends Controller
{
    public function show(Request $request, FormSubmission $submission, string $file)
    {
        $meta = ((array) $submission->files)[$file] ?? null;
        abort_unless($meta && ! empty($meta['path']), 404);
        abort_unless(self::allowed($request->user(), $submission), 403);
        abort_unless(Storage::disk('local')->exists($meta['path']), 404);

        return Storage::disk('local')->response($meta['path'], $meta['name'] ?? basename($meta['path']), [
            'Content-Type' => $meta['mime'] ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], $request->boolean('download') ? 'attachment' : 'inline');
    }

    public static function allowed($user, FormSubmission $submission): bool
    {
        if (! $user) {
            return false;
        }
        if ($submission->user_id === $user->id || $user->hasRole('admin')) {
            return true;
        }
        if ($submission->candidate_id || $submission->candidacy_form_id) {
            return $submission->candidate ? app(Access::class)->canView($user, $submission->candidate) : $user->hasAnyRole(['candidacy_coordinator']);
        }

        return $user->hasAnyRole(['editor']);
    }
}
