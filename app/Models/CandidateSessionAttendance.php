<?php

namespace App\Models;

use App\Models\Candidacy\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A candidate's place at a Track 3 or 4 session: attendance, the exercise or case output, and the mentor's review. */
class CandidateSessionAttendance extends Model
{
    protected $table = 'candidate_session_attendance';

    protected $guarded = ['id'];

    protected $casts = ['reviewed_at' => 'datetime'];

    public const STATUSES = ['assigned' => 'Assigned', 'attended' => 'Attended', 'absent' => 'Absent', 'excused' => 'Excused'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(Session::class);
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function action(): BelongsTo
    {
        return $this->belongsTo(CandidateAction::class);
    }
}
