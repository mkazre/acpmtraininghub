<?php

use App\Models\Candidacy\Track;
use Illuminate\Database\Migrations\Migration;

/**
 * The Mentorship Hour (Tracks 3 and 4) runs on Tuesdays, not Thursdays. Only wording ACPM has not changed is updated.
 * Track numbers are text ("3" or "Track 3"): compared as text, which strict MySQL requires.
 */
return new class extends Migration
{
    public function up(): void
    {
        $schedule = '2027 calendar, Tuesdays 13h00–15h00 SAST (Candidate Mentorship Hour)';
        $tracks = [
            ['3', 'Two dedicated Thursdays per full month plus companion application hour.',
                'Mentorship sessions of the Candidate Mentorship Hour: two-hour Tuesday sessions with experienced practitioners.'],
            ['4', 'Remaining Thursdays across CM, CPM, property development and infrastructure.',
                'Masterclass sessions of the Candidate Mentorship Hour across CM, CPM, property development and infrastructure.'],
        ];
        foreach ($tracks as [$number, $oldActivity, $newActivity]) {
            $numbers = [(string) $number, 'Track '.$number];
            Track::whereIn('number', $numbers)->where('candidate_activity', $oldActivity)->update(['candidate_activity' => $newActivity]);
            Track::whereIn('number', $numbers)->where('schedule', '2027 calendar, Thursdays 13h00–15h00 SAST')->update(['schedule' => $schedule]);
        }
    }

    public function down(): void
    {
        // wording only: nothing to undo
    }
};
