<?php

namespace App\Models;

use App\Models\Concerns\HasRevisions;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Template extends Model
{
    use HasRevisions, LogsActivity;

    protected $guarded = ['id'];

    protected $casts = ['conditions' => 'array', 'is_default' => 'boolean'];

    public const TYPES = [
        'header' => 'Header',
        'footer' => 'Footer',
        'page' => 'Page wrapper',
        'course_archive' => 'Course archive',
        'course_single' => 'Single course',
        'lesson' => 'Lesson',
        'post' => 'Post',
        '404' => '404 Not found',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['name', 'type', 'is_default'])->logOnlyDirty();
    }

    /** Find the template that applies to a given context (e.g. a Course). */
    public static function resolve(string $type, $subject = null): ?self
    {
        $candidates = static::where('type', $type)->orderByDesc('is_default')->get();
        foreach ($candidates->where('is_default', false) as $t) {
            if ($t->matches($subject)) {
                return $t;
            }
        }

        return $candidates->firstWhere('is_default', true);
    }

    public function matches($subject): bool
    {
        $c = $this->conditions ?? [];
        if (empty($c) || ! $subject) {
            return false;
        }
        if (! empty($c['category_ids']) && isset($subject->category_id)) {
            return in_array($subject->category_id, array_map('intval', $c['category_ids']));
        }
        if (! empty($c['course_ids'])) {
            $cid = $subject instanceof Course ? $subject->id : ($subject->course_id ?? null);

            return in_array($cid, array_map('intval', $c['course_ids']));
        }

        return false;
    }
}
