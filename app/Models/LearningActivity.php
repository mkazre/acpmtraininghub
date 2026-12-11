<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LearningActivity extends Model
{
    protected $table = 'learning_activity';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['day' => 'date'];

    public static function record(int $userId, int $steps = 0, int $minutes = 0): void
    {
        $row = static::forDay($userId, now());
        $row->increment('steps_completed', $steps);
        if ($minutes) {
            $row->increment('minutes', $minutes);
        }
    }

    /** The (single) activity row for a user on a given day. The date cast stores "Y-m-d 00:00:00", so match with whereDate. */
    public static function forDay(int $userId, \DateTimeInterface $day): self
    {
        return static::where('user_id', $userId)->whereDate('day', $day->format('Y-m-d'))->first()
            ?? static::create(['user_id' => $userId, 'day' => $day->format('Y-m-d'), 'steps_completed' => 0, 'minutes' => 0]);
    }

    /** Consecutive days with activity ending today or yesterday. */
    public static function streak(int $userId): int
    {
        $days = static::where('user_id', $userId)->where('day', '>=', now()->subDays(400)->toDateString())
            ->orderByDesc('day')->pluck('day')->map(fn ($d) => $d->toDateString())->all();
        if (! $days) {
            return 0;
        }
        $cursor = now()->startOfDay();
        if ($days[0] !== $cursor->toDateString()) {
            $cursor->subDay();
            if ($days[0] !== $cursor->toDateString()) {
                return 0;
            }
        }
        $streak = 0;
        foreach ($days as $d) {
            if ($d === $cursor->toDateString()) {
                $streak++;
                $cursor->subDay();
            } else {
                break;
            }
        }

        return $streak;
    }
}
