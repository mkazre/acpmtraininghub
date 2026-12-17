<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** A marketing email about programmes. */
class Campaign extends Model
{
    public const AUDIENCES = [
        'leads' => 'Leads who agreed to marketing',
        'learners' => 'Learners who agreed to marketing',
        'members' => 'ACPM members who agreed to marketing',
        'lapsed' => 'Former ACPM members who agreed to marketing',
        'contacts' => 'Main contacts of corporate accounts who agreed to marketing',
    ];

    public const CRON_HELP = 'These emails go out in small batches through the cron job in cPanel. Add it under cPanel, Cron Jobs (once per minute), wait two minutes and try again.';

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'draft', 'per_hour' => 200];

    protected $casts = ['course_ids' => 'array', 'audiences' => 'array', 'sent_at' => 'datetime'];

    /** Campaigns are sent by the scheduled task. It leaves a time stamp every minute (routes/console.php). */
    public static function canSend(): bool
    {
        $seen = Setting::get('scheduler_seen_at');

        return $seen && Carbon::parse($seen)->gt(now()->subMinutes(10));
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function courses(): Collection
    {
        return Course::published()->whereIn('id', $this->course_ids ?: [0])->get()->sortBy(fn ($c) => array_search($c->id, $this->course_ids))->values();
    }

    /** Everyone who agreed to marketing, once each. @return Collection<string, ?string> email => first name */
    public function audience(): Collection
    {
        $chosen = (array) $this->audiences;
        $people = collect();
        $users = User::where('marketing_opt_in', true);
        if (in_array('learners', $chosen)) {
            $people = $people->union((clone $users)->pluck('first_name', 'email'));
        }
        if (in_array('members', $chosen)) {
            $people = $people->union((clone $users)->where('is_member', true)->pluck('first_name', 'email'))
                ->union(GlueUpMember::active()->where('consent', 'yes')->whereNotNull('email')->pluck('first_name', 'email'));
        }
        if (in_array('lapsed', $chosen)) {
            $former = GlueUpMember::where('is_active', false);
            $people = $people->union((clone $former)->where('consent', 'yes')->whereNotNull('email')->pluck('first_name', 'email'))
                ->union((clone $users)->whereIn('id', (clone $former)->whereNotNull('user_id')->select('user_id'))->pluck('first_name', 'email'));
        }
        if (in_array('contacts', $chosen)) {
            $people = $people->union((clone $users)->whereIn('id', Company::whereNotNull('contact_user_id')->select('contact_user_id'))->pluck('first_name', 'email'));
        }
        if (in_array('leads', $chosen)) {
            $people = $people->union(Lead::open()->where('consent', 'yes')->pluck('first_name', 'email'));
        }
        $refused = Lead::where('consent', 'no')->pluck('email')->concat(GlueUpMember::where('consent', 'no')->whereNotNull('email')->pluck('email'))->flip();

        return $people->mapWithKeys(fn ($name, $email) => [strtolower($email) => $name])->reject(fn ($name, $email) => isset($refused[$email]));
    }
}
