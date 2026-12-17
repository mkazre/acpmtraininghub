<?php

namespace App\Console\Commands;

use App\Mail\CampaignMail;
use App\Models\CampaignRecipient;
use App\Models\GlueUpMember;
use App\Models\Lead;
use App\Services\MarketingConsent;
use App\Support\AlertHooks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Sends a few campaign emails each minute, so the website stays under the hourly limit of the hosting company. */
class SendCampaigns extends Command
{
    protected $signature = 'acpm:send-campaigns';

    protected $description = 'Send the next batch of marketing emails';

    public function handle(MarketingConsent $consent): int
    {
        $next = CampaignRecipient::with('campaign')->where('status', 'queued')->orderBy('id')->first();
        $members = GlueUpMember::where('ask_queued', true);
        $leads = Lead::where('ask_queued', true);
        if (! $next && ! (clone $leads)->exists() && ! (clone $members)->exists()) {
            return self::SUCCESS;
        }
        $perHour = max(1, (int) ($next?->campaign->per_hour ?? 200));
        // Everything sent in the last hour counts: all campaigns and the requests for permission
        $lastHour = CampaignRecipient::where('sent_at', '>', now()->subHour())->count() + Lead::where('consent_requested_at', '>', now()->subHour())->count()
            + GlueUpMember::where('consent_requested_at', '>', now()->subHour())->count();
        $batch = min((int) ceil($perHour / 60), $perHour - $lastHour);
        if ($batch < 1) {
            return self::SUCCESS;
        }

        $asked = $leads->orderBy('id')->limit($batch)->get();
        $asked = $asked->concat($members->orderBy('id')->limit($batch - $asked->count())->get());
        foreach ($asked as $lead) {
            try {
                $consent->ask($lead) ?: $lead->update(['ask_queued' => false]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        if (! $next || $asked->count() >= $batch) {
            return self::SUCCESS;
        }

        foreach ($next->campaign->recipients()->where('status', 'queued')->orderBy('id')->limit($batch - $asked->count())->get() as $recipient) {
            if (! $consent->allowed($recipient->email)) { // unsubscribed while waiting
                $recipient->update(['status' => 'skipped']);

                continue;
            }
            try {
                Mail::to($recipient->email)->send(new CampaignMail($next->campaign, $recipient->email, $recipient->first_name));
                $recipient->update(['status' => 'sent', 'sent_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
                $recipient->update(['status' => 'failed', 'sent_at' => now()]);
            }
        }

        $campaign = $next->campaign;
        if (! $campaign->recipients()->where('status', 'queued')->exists()) {
            $n = $campaign->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            AlertHooks::raise('campaign_done', 'Marketing email finished: '.$campaign->subject, [
                'Sent: '.($n['sent'] ?? 0)."\nCould not be sent: ".($n['failed'] ?? 0)."\nOpted out while waiting: ".($n['skipped'] ?? 0),
            ], url('/admin/campaigns'));
        }

        return self::SUCCESS;
    }
}
