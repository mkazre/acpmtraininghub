<?php

namespace App\Support;

use App\Filament\Resources\Users\UserResource;
use App\Models\AccessGrant;
use App\Models\AccessGrantUse;
use App\Models\ApiToken;
use App\Models\Assignment;
use App\Models\AssignmentComment;
use App\Models\Certificate;
use App\Models\Comment;
use App\Models\Company;
use App\Models\CompanyMember;
use App\Models\ContentAccessLog;
use App\Models\Coupon;
use App\Models\Enrolment;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\QuizAttempt;
use App\Models\Refund;
use App\Models\Review;
use App\Models\TokenBatch;
use App\Models\User;
use App\Services\Candidacy\CandidacyService;
use App\Services\CompanyService;
use App\Services\StaffAlertChecks;
use App\Services\StaffAlerts;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\BackupWasSuccessful;
use Spatie\Backup\Events\CleanupHasFailed;
use Spatie\Backup\Events\UnhealthyBackupWasFound;

/**
 * Notices what happens on the Training Hub and passes it to App\Services\StaffAlerts. Most events are
 * seen where records are saved, so every route is covered: website, admin panel, API and payments.
 * Records saved by console commands (imports, the hourly Glue Up copy) are left out on purpose.
 */
class AlertHooks
{
    private const STAFF = ['admin', 'editor', 'facilitator'];

    public static function register(): void
    {
        self::people();
        self::corporate();
        self::sales();
        self::learning();
        self::marketing();
        self::security();
        self::system();

        app()->terminating(function () {
            $alerts = app(StaffAlerts::class);
            $alerts->flush();
            if (app()->runningInConsole()) {
                return;
            }
            // Without a working cron job, page visits see to retries and the daily summary
            $seen = rescue(fn () => setting('scheduler_seen_at'), null, false);
            if ((! $seen || Carbon::parse($seen)->lt(now()->subMinutes(15))) && rescue(fn () => Cache::add('staff-alerts-visit', 1, 300), false, false)) {
                $alerts->tick();
                rescue(fn () => app(CandidacyService::class)->dailyReminders(), null, false);
            }
            if (rescue(fn () => Cache::add('staff-alerts-watch', 1, 900), false, false)) {
                rescue(fn () => app(StaffAlertChecks::class)->watch(), null, false);
            }
            $alerts->flush();
        });
    }

    private static function people(): void
    {
        self::on(User::class, 'created', function (User $u) {
            $by = auth()->user();
            $self = ! $by || $by->is($u);
            $path = request()->path();
            $how = match (true) {
                str_contains($path, 'checkout') => 'while buying at the checkout',
                str_contains($path, 'glue-up') => 'with their Glue Up login',
                default => 'on the sign-up page',
            };
            if (str_starts_with($path, 'api/')) {
                [$self, $how] = [false, 'through the API'];
            }
            self::raise($self ? 'user_signup' : 'user_added', $self ? 'New sign-up: '.$u->name : 'Account added for '.$u->name, [
                self::who($u).($self ? ' created an account '.$how.'.' : ' was added '.($by ? 'by '.$by->name : $how).'.'),
                self::details(['Phone' => $u->phone, 'Company' => $u->company, 'Membership' => $u->membership_grade, 'Member number' => $u->member_no]),
            ], self::userUrl($u), ['reply_to' => $self ? $u->email : null]);
        });
        self::on(User::class, 'updated', function (User $u, array $changed, array $before) {
            $by = auth()->user();
            $by = $by && ! $by->is($u) ? ' by '.$by->name : '';
            if (isset($changed['email'])) {
                self::raise('user_email', 'Email address changed: '.$u->name, ['From '.($before['email'] ?? 'unknown').' to '.$u->email.$by.'.'], self::userUrl($u));
            }
            if (! empty($changed['email_verified_at'])) {
                self::raise('user_verified', 'Email address confirmed: '.$u->name, [self::who($u).' confirmed their email address.'], self::userUrl($u));
            }
            // Logging in may renew how an old password is stored; that is not a change
            if (isset($changed['password']) && ! request()->is('login', 'login/*') && ! request()->routeIs('filament.*.auth.login')) {
                self::raise('user_password', 'Password changed: '.$u->name, ['The password of '.self::who($u).' was changed'.$by.'.'], self::userUrl($u));
            }
        });
        self::on(User::class, 'deleted', function (User $u) {
            $by = auth()->user();
            self::raise('user_deleted', 'Account deleted: '.$u->name, [
                'The account of '.self::who($u).' was deleted '.($by && ! $by->is($u) ? 'by '.$by->name : 'by the person themselves').'. Certificates stay verifiable.',
            ]);
        });
    }

    private static function corporate(): void
    {
        self::on(Company::class, 'created', function (Company $c) {
            if (in_array($c->source, ['glueup', 'import'])) {
                return;
            }
            $by = auth()->user();
            self::raise('company_new', 'New corporate account: '.$c->name, [
                $c->contact_email ? 'Main contact: '.$c->contact_name.' ('.$c->contact_email.').' : null,
                $by && $by->id !== $c->contact_user_id ? 'Added by '.$by->name.'.' : null,
                $c->status === 'pending' ? 'A company with the same name is already on the system, so this account is waiting. Check with both contacts, then set it to Active or merge the two.' : null,
                self::details(['Phone' => $c->phone, 'Registration number' => $c->registration_no, 'VAT number' => $c->vat_number]),
            ], self::companyUrl($c), ['reply_to' => $c->contact_email]);
        });
        self::on(Company::class, 'updated', function (Company $c, array $changed) {
            if (! empty($changed['contact_user_id'])) {
                self::raise('company_contact', 'Main contact of '.$c->name.': '.$c->contact_name, [$c->contact_name.' ('.$c->contact_email.') now manages this corporate account.'], self::companyUrl($c));
            }
        });
        self::on(CompanyMember::class, 'created', fn (CompanyMember $m) => self::member($m, null));
        self::on(CompanyMember::class, 'updated', fn (CompanyMember $m, array $changed, array $before) => isset($changed['status']) ? self::member($m, $before['status'] ?? null) : null);

        self::on(TokenBatch::class, 'created', function (TokenBatch $b) {
            $by = $b->order_id ? null : auth()->user();
            self::raise('tokens_added', $b->quantity.' '.Str::plural('token', $b->quantity).' for '.$b->company?->name, [
                $b->order_id ? 'Bought with an order.' : 'Added'.($by ? ' by '.$by->name : '').'.',
                $b->note ? 'Note: '.$b->note : null,
                $b->expires_at ? 'They can be used until '.$b->expires_at->format('j F Y').'.' : null,
            ], $b->company ? self::companyUrl($b->company) : null);
        });
        self::on(AccessGrantUse::class, 'created', function (AccessGrantUse $use) {
            if ($company = $use->grant?->company) {
                self::raise('tokens_used', $use->grant->user?->name.' used a token of '.$company->name, ['Programme: '.$use->course?->title], self::companyUrl($company));
            }
        });
    }

    private static function member(CompanyMember $m, ?string $was): void
    {
        if (! $company = $m->company) {
            return;
        }
        $by = auth()->user();
        $name = $m->display_name.' ('.$m->email.')';
        [$event, $subject, $line] = match (true) {
            $m->status === 'requested' => ['company_join', $m->display_name.' asks to join '.$company->name, $name.' says they work for '.$company->name.'. The main contact gets an email once the address is confirmed.'],
            $was === 'requested' && $m->status === 'active' => ['company_decided', $company->name.' approved '.$m->display_name, $name.' was approved'.($m->decided_by ? ' by '.$m->decided_by : '').'.'],
            $was === 'requested' && $m->status === 'declined' => ['company_decided', $company->name.' declined '.$m->display_name, $name.' was declined'.($m->decided_by ? ' by '.$m->decided_by : '').'.'],
            $was === 'invited' && $m->status === 'active' => ['company_decided', $m->display_name.' accepted the invitation of '.$company->name, $name.' is now linked to '.$company->name.'.'],
            $m->status === 'invited' => ['company_invited', $company->name.' invited '.$m->display_name, $name.' was invited'.($by ? ' by '.$by->name : '').'.'],
            $m->status === 'removed' => ['company_removed', $m->display_name.' was removed from '.$company->name, $name.' is no longer linked to '.$company->name.($by ? '. Removed by '.$by->name : '').'.'],
            default => [null, null, null],
        };
        $event && self::raise($event, $subject, [$line], self::companyUrl($company));
    }

    private static function sales(): void
    {
        self::on(Order::class, 'created', function (Order $o) {
            if ($o->status !== 'pending' || $o->total_cents === 0) {
                return;
            }
            $eft = $o->gateway === 'eft';
            self::raise($eft ? 'order_eft' : 'order_started', ($eft ? 'EFT order ' : 'Online payment started: order ').$o->number.' for '.money($o->total_cents), [
                ...self::orderLines($o), $eft ? 'Mark the order as paid in the admin panel once the money is in the bank.' : null,
            ], self::orderUrl($o), ['reply_to' => $o->user?->email]);
        });
        self::on(Order::class, 'updated', function (Order $o, array $changed) {
            $event = ['paid' => 'order_paid', 'failed' => 'order_failed'][$changed['status'] ?? ''] ?? null;
            if ($event) {
                $paid = $event === 'order_paid';
                self::raise($event, ($paid ? 'Payment received: ' : 'Payment failed: ').money($o->total_cents).', order '.$o->number, [
                    ...self::orderLines($o),
                    ! $paid && $o->notes ? 'Reason: '.$o->notes : null,
                    $paid && $o->invoice_number ? 'Tax invoice: '.$o->invoice_number : null,
                ], self::orderUrl($o), ['reply_to' => $o->user?->email]);
            }
        });
        self::on(Refund::class, 'created', fn (Refund $r) => self::raise('order_refunded', 'Refund of '.money($r->amount_cents).' on order '.$r->order?->number, [
            $r->order?->user ? 'Buyer: '.self::who($r->order->user) : null,
            $r->reason ? 'Reason: '.$r->reason : null,
            $r->processor ? 'Recorded by '.$r->processor->name.'.' : null,
            $r->revoke_access ? 'Access to the programmes was taken back.' : 'The buyer keeps access to the programmes.',
        ], $r->order ? self::orderUrl($r->order) : null));
        self::on(OrderItem::class, 'updated', function (OrderItem $i, array $changed) {
            if (! empty($changed['gift_redeemed_at'])) {
                self::raise('gift_claimed', 'Gift claimed: '.$i->name, ['Claimed by '.(auth()->user() ? self::who(auth()->user()) : $i->gift_recipient_email).', bought with order '.$i->order?->number.'.'], $i->order ? self::orderUrl($i->order) : null);
            }
        });
        $coupon = fn (Coupon $c, string $what) => self::raise('coupon_changed', 'Discount code '.$c->code.' '.$what, [
            ($c->type === 'percent' ? $c->value.'%' : money($c->value)).' off'.($c->is_active === false ? ', not active' : '').'.', self::by(),
        ], url('/admin/coupons'));
        self::on(Coupon::class, 'created', fn (Coupon $c) => $coupon($c, 'added'));
        self::on(Coupon::class, 'updated', function (Coupon $c, array $changed) use ($coupon) {
            if (! isset($changed['used_count'])) {
                $coupon($c, 'changed');
            } elseif ($c->max_uses && $c->used_count >= $c->max_uses) {
                self::raise('coupon_limit', 'Discount code '.$c->code.' is fully used', ['All '.$c->max_uses.' uses are gone, so buyers cannot use this code any more.'], url('/admin/coupons'), ['dedupe' => 'coupon'.$c->id.'-'.$c->max_uses]);
            }
        });
        $price = function (Product $p, array $changed = [], array $before = []) {
            $lines = [];
            $show = fn ($cents) => $cents === null ? 'none' : money((int) $cents);
            foreach (['price_cents' => 'Price', 'sale_price_cents' => 'Sale price', 'member_price_cents' => 'Member price'] as $key => $label) {
                if (! $changed && $p->{$key} !== null) {
                    $lines[] = $label.': '.$show($p->{$key});
                } elseif (array_key_exists($key, $changed)) {
                    $lines[] = $label.': from '.$show($before[$key] ?? null).' to '.$show($p->{$key});
                }
            }
            if ($lines) {
                self::raise('price_changed', 'Price '.($changed ? 'changed' : 'added').': '.$p->name, [implode("\n", $lines), self::by()], url('/admin/products/'.$p->id.'/edit'));
            }
        };
        self::on(Product::class, 'created', fn (Product $p) => $price($p));
        self::on(Product::class, 'updated', $price);
    }

    private static function learning(): void
    {
        self::on(Enrolment::class, 'created', function (Enrolment $e) {
            if (in_array($e->source, ['bundle', 'import']) || ! $e->user || ! $e->course) {
                return;
            }
            $self = $e->source === 'free' && auth()->id() === $e->user_id;
            $how = [
                'purchase' => 'bought it', 'admin' => 'was enrolled by ACPM', 'company' => 'used a company token', 'access' => 'used access given by ACPM',
                'group' => 'was added by a team leader', 'api' => 'was enrolled through the API',
            ][$e->source] ?? 'enrolled';
            self::raise($self ? 'enrol_self' : 'enrol_other', $e->user->name.' enrolled in '.$e->course->title, [self::who($e->user).' '.$how.'.'], self::userUrl($e->user));
        });
        self::on(Enrolment::class, 'updated', function (Enrolment $e, array $changed) {
            if (! empty($changed['completed_at']) && $e->user && $e->course) {
                self::raise('course_completed', $e->user->name.' completed '.$e->course->title, [self::who($e->user), $e->course->cpd_credits ? 'CPD credits: '.(float) $e->course->cpd_credits : null], self::userUrl($e->user));
            }
        });
        self::on(Certificate::class, 'created', fn (Certificate $c) => self::raise('certificate_issued', 'Certificate '.$c->number.' for '.$c->user?->name, [$c->course ? 'Programme: '.$c->course->title : null], $c->public_verify_url));
        self::on(Certificate::class, 'updated', function (Certificate $c, array $changed) {
            if (! empty($changed['revoked_at'])) {
                self::raise('certificate_revoked', 'Certificate '.$c->number.' was withdrawn', [$c->user ? 'Learner: '.self::who($c->user) : null, $c->course ? 'Programme: '.$c->course->title : null, self::by()], url('/admin/certificates'));
            }
        });
        self::on(QuizAttempt::class, 'updated', function (QuizAttempt $a, array $changed) {
            if (! isset($changed['status']) || ! $a->user || ! $a->quiz || $a->user->hasAnyRole(self::STAFF)) {
                return;
            }
            $about = [self::who($a->user), $a->quiz->course ? 'Programme: '.$a->quiz->course->title : null];
            $url = url('/admin/quiz-attempts');
            if ($a->status === 'pending_review') {
                self::raise('quiz_marking', 'Quiz to mark: '.$a->quiz->title, [...$about, 'Some answers are written and need a facilitator.'], $url);
            } elseif ($a->status === 'graded') {
                self::raise($a->passed ? 'quiz_passed' : 'quiz_failed', $a->user->name.($a->passed ? ' passed ' : ' did not pass ').$a->quiz->title, [...$about, 'Score: '.(float) $a->percent.'% (pass mark '.$a->quiz->pass_percent.'%)'], $url);
                $used = QuizAttempt::where('user_id', $a->user_id)->where('quiz_id', $a->quiz_id)->whereNotNull('submitted_at')->count();
                if (! $a->passed && $a->quiz->max_attempts && $used >= $a->quiz->max_attempts) {
                    self::raise('quiz_blocked', $a->user->name.' has no attempts left for '.$a->quiz->title, [...$about, 'All '.$a->quiz->max_attempts.' attempts are used, so this learner needs your help to continue.'], $url, ['reply_to' => $a->user->email]);
                }
            }
        });
        self::on(Assignment::class, 'created', fn (Assignment $a) => self::raise('assignment_new', 'Assignment handed in: '.$a->lesson?->title, [
            $a->user ? self::who($a->user).' handed in “'.$a->original_name.'” for '.$a->lesson?->course?->title.'.' : null,
            $a->status === 'approved' ? 'It was approved automatically.' : 'Please review it in the admin panel.',
        ], url('/admin/assignments')));
        self::on(Assignment::class, 'updated', function (Assignment $a, array $changed) {
            if (! empty($changed['graded_at'])) {
                self::raise('assignment_reviewed', 'Assignment reviewed: '.$a->lesson?->title, [
                    ($a->user ? self::who($a->user).': ' : '').($a->status === 'approved' ? 'approved' : 'must hand in again').($a->grader ? ', reviewed by '.$a->grader->name : '').'.',
                ], url('/admin/assignments'));
            }
        });
        self::on(AssignmentComment::class, 'created', function (AssignmentComment $c) {
            if (! self::staff()) {
                self::raise('assignment_new', 'Comment on an assignment: '.$c->assignment?->lesson?->title, [$c->user?->name.': '.$c->body], url('/admin/assignments'));
            }
        });
        self::on(Comment::class, 'created', function (Comment $c) {
            if (! self::staff()) {
                self::raise('discussion', ($c->parent_id ? 'New reply' : 'New question').': '.($c->commentable?->title ?? 'lesson'), [$c->user?->name.': '.$c->body, $c->is_approved === false ? 'It waits for your approval.' : null], url('/admin/comments'));
            }
        });
        $review = function (Review $r) {
            if (! self::staff()) {
                self::raise('review', 'Review of '.$r->course?->title.': '.$r->rating.' out of 5', ['From '.$r->user?->name.($r->title ? ': '.$r->title : ''), $r->body, $r->is_approved ? null : 'It waits for your approval.'], url('/admin/reviews'));
            }
        };
        self::on(Review::class, 'created', $review);
        self::on(Review::class, 'updated', $review);
        self::on(AccessGrant::class, 'created', function (AccessGrant $g) {
            $by = $g->granted_by ? User::find($g->granted_by)?->name : null;
            $company = $g->company;
            if (! $company) {
                self::raise('access_given', 'Access given to '.$g->user?->name, [$g->summary, $by ? 'Given by '.$by.'.' : null, $g->note ? 'Note: '.$g->note : null], $g->user ? self::userUrl($g->user) : null);

                return;
            }
            self::raise('tokens_given', $company->name.' gave '.$g->quantity.' '.Str::plural('token', (int) $g->quantity).' to '.$g->user?->name, [$g->summary, $by ? 'Given by '.$by.'.' : null], self::companyUrl($company));
            if ($company->tokenSummary()['available'] === 0) {
                self::raise('tokens_out', $company->name.' has no tokens left', [$company->contact_email ? 'Main contact: '.$company->contact_name.' ('.$company->contact_email.').' : null], self::companyUrl($company), ['dedupe' => 'out'.$company->id, 'reply_to' => $company->contact_email]);
            }
        });
        self::on(AccessGrant::class, 'updated', function (AccessGrant $g, array $changed) {
            if (! empty($changed['revoked_at'])) {
                self::raise('access_taken', 'Access taken back from '.$g->user?->name, [$g->summary, $g->company ? 'Unused tokens went back to '.$g->company->name.'.' : null, self::by()], $g->user ? self::userUrl($g->user) : null);
            }
        });
    }

    private static function marketing(): void
    {
        self::on(FormSubmission::class, 'created', function (FormSubmission $s) {
            $answers = collect($s->form ? FormEngine::readable($s->form, (array) $s->data, (array) $s->files) : [])->filter(fn ($v) => $v !== '')->map(fn ($v, $k) => $k.': '.$v);
            $email = $s->data['email'] ?? $s->user?->email;
            self::raise('form', 'Website form: '.$s->form?->name, $answers->values()->all(), url('/admin/form-definitions/'.$s->form_definition_id.'/edit'), [
                'reply_to' => is_string($email) ? $email : null,
                'except' => $s->form?->notify_emails ?: [], // they already get the form's own email
            ]);
        });
        self::on(Lead::class, 'created', function (Lead $l) {
            if (! preg_match('/^(Import|Opt-out|glue)/i', (string) $l->source)) {
                self::raise('lead_new', 'New lead: '.$l->name, [self::details(['Email' => $l->email, 'Phone' => $l->phone, 'Company' => $l->company, 'Source' => $l->source])], url('/admin/leads'));
            }
        });
    }

    private static function security(): void
    {
        Event::listen(Failed::class, function (Failed $e) {
            $email = strtolower((string) ($e->credentials['email'] ?? $e->user?->email));
            if ($email === '' || ! request()->route()) {
                return;
            }
            $key = 'failed-logins:'.sha1($email);
            rescue(fn () => Cache::add($key, 0, 900), null, false);
            if (rescue(fn () => Cache::increment($key), 0, false) !== 5) {
                return;
            }
            $user = $e->user ?? User::where('email', $email)->first();
            self::raise('login_failed', 'Repeated failed logins for '.$email, [
                'Five wrong passwords within 15 minutes. '.(! $user ? 'There is no account with this address.' : ($user->hasAnyRole(self::STAFF) ? 'This is a staff account.' : 'This is the account of '.$user->name.'.')),
                'Internet address: '.request()->ip(),
                $user ? 'If this was not the owner, ask them to choose a new password.' : null,
            ], $user ? self::userUrl($user) : null, ['dedupe' => $email, 'hours' => 6]);
        });
        Event::listen(Login::class, function (Login $e) {
            if (request()->route() && $e->user instanceof User && $e->user->hasAnyRole(self::STAFF)) {
                self::raise('login_staff', $e->user->name.' logged in', ['Internet address: '.request()->ip()], null, ['dedupe' => 'login'.$e->user->id, 'hours' => 1]);
            }
        });
        self::on(ContentAccessLog::class, 'created', function (ContentAccessLog $log) {
            $name = $log->user?->name ?? 'A visitor';
            if ($log->event === 'session_kicked') {
                self::raise('session_kicked', $name.' used their account on a second device', ['The first device was signed out. If this happens often, the account may be shared.'], url('/admin/content-access-logs'), ['dedupe' => 'kick'.$log->user_id]);
            } elseif (in_array($log->event, ['copy_attempt', 'print_attempt', 'devtools'])) {
                self::raise('protection', $name.' tried to copy, print or inspect content', [$log->subject ? 'For example: '.$log->subject : null], url('/admin/content-access-logs'), ['dedupe' => 'protect'.$log->user_id]);
            }
        });
        self::on(ApiToken::class, 'created', fn (ApiToken $t) => self::raise('api_token', 'API token made: '.$t->name, ['For '.$t->user?->name.', with the rights: '.implode(', ', (array) $t->abilities).'.', 'Whoever holds this token can reach data through the API.'], url('/admin/api-tokens')));
        self::on(ApiToken::class, 'deleted', fn (ApiToken $t) => self::raise('api_token', 'API token removed: '.$t->name, [self::by()], url('/admin/api-tokens')));
        self::on(Activity::class, 'created', function (Activity $a) {
            $what = ['Page' => 'Page', 'Post' => 'Post', 'Template' => 'Design', 'Course' => 'Programme'][class_basename((string) $a->subject_type)] ?? null;
            if ($what && self::staff()) {
                self::raise('content_changed', $what.' '.$a->description.': '.($a->subject?->title ?? $a->subject?->name ?? $a->subject_id), [self::by()], url('/admin/activities'), ['dedupe' => $what.$a->subject_id.$a->description.auth()->id()]);
            }
        });
    }

    public static function storageFailed(string $why): void
    {
        rescue(fn () => self::raise('storage_failed', 'A file could not be sent to Bunny', [
            'Reason: '.$why, 'The file is safe on the hosting. The website tries again by itself.',
        ], url('/admin/bunny'), ['dedupe' => 'bunny', 'hours' => 12]), null, false);
    }

    private static function system(): void
    {
        // The list under System, Notifications replaces the emails of the backup package itself
        config(['backup.notifications.notifications' => array_map(fn () => [], (array) config('backup.notifications.notifications'))]);
        $failed = fn (string $why) => self::raise('backup_failed', 'The backup did not work', [
            'Reason: '.$why, 'Until this is solved there is no fresh copy of the website to go back to.',
        ], url('/admin/settings'), ['dedupe' => 'backup', 'hours' => 20]);
        Event::listen(BackupHasFailed::class, fn (BackupHasFailed $e) => $failed($e->exception->getMessage()));
        Event::listen(CleanupHasFailed::class, fn (CleanupHasFailed $e) => $failed('old backups could not be removed. '.$e->exception->getMessage()));
        Event::listen(UnhealthyBackupWasFound::class, fn () => $failed('the newest backup is too old or too large.'));
        Event::listen(BackupWasSuccessful::class, fn () => self::raise('backup_done', 'Backup made', ['The backup finished without problems.']));
    }

    /** Errors are named by their place in the code. Their text can hold personal details, so it stays in the log. */
    public static function error(\Throwable $e): void
    {
        $place = str_replace([base_path().DIRECTORY_SEPARATOR, '\\'], ['', '/'], $e->getFile()).':'.$e->getLine();
        self::raise('site_error', 'Website error: '.class_basename($e), [
            $e instanceof QueryException ? 'The database refused a request.' : null,
            'Place: '.$place,
            request()->route() ? 'Page: /'.ltrim(request()->route()->uri(), '/') : 'During a scheduled task.',
            'The full message is in storage/logs on the server. Please forward this email to your developer.',
        ], null, ['dedupe' => get_class($e).$place]);
    }

    public static function roles(User $user, array $before, array $after): void
    {
        $names = fn (array $roles) => implode(', ', array_map(fn ($r) => str_replace('_', ' ', $r), $roles));
        $given = array_values(array_diff($after, $before, ['learner']));
        $taken = array_values(array_diff($before, $after, ['learner']));
        if ($given || $taken) {
            self::raise('role_changed', 'Role changed: '.$user->name, [
                self::who($user), $given ? 'Given: '.$names($given) : null, $taken ? 'Removed: '.$names($taken) : null, self::by(),
            ], self::userUrl($user));
        }
    }

    /** Call before saving, so the people on the old list hear about a change to the list itself. */
    public static function settings(string $page, array $before, array $after, string $url): void
    {
        $same = fn ($a, $b) => json_encode($a ?: null) === json_encode($b ?: null) || (is_scalar($a) && is_scalar($b) && (string) $a === (string) $b);
        $changed = array_filter(array_keys($after), fn ($k) => ! $same($before[$k] ?? null, $after[$k]));
        if ($changed) {
            self::raise('settings_changed', $page.' changed', ['Changed: '.implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), $changed)).'.', self::by()], $url);
        }
    }

    public static function raise(string $event, string $subject, array $lines = [], ?string $url = null, array $options = []): void
    {
        app(StaffAlerts::class)->raise($event, $subject, $lines, $url, $options);
    }

    /** Runs once the record is really saved, and only for things people do, not for console imports. */
    private static function on(string $model, string $event, callable $do): void
    {
        $model::{$event}(function ($record) use ($do, $event) {
            if (! request()->route()) {
                return;
            }
            $changed = $event === 'updated' ? $record->getChanges() : [];
            $before = array_intersect_key($record->getRawOriginal(), $changed);
            $run = function () use ($do, $record, $changed, $before) {
                try {
                    $do($record, $changed, $before);
                } catch (\Throwable $e) {
                    if (app()->runningUnitTests()) {
                        throw $e;
                    }
                    Log::warning('Staff notification problem: '.$e->getMessage());
                }
            };
            $event === 'deleted' ? $run() : DB::afterCommit($run);
        });
    }

    private static function staff(): bool
    {
        return (bool) auth()->user()?->hasAnyRole(self::STAFF);
    }

    private static function by(): ?string
    {
        return auth()->user() ? 'By '.auth()->user()->name.'.' : null;
    }

    private static function who(User $u): string
    {
        return $u->name.' ('.$u->email.')';
    }

    private static function details(array $rows): ?string
    {
        return collect($rows)->filter(fn ($v) => filled($v))->map(fn ($v, $k) => $k.': '.$v)->implode("\n") ?: null;
    }

    private static function orderLines(Order $o): array
    {
        $company = $o->billing['company'] ?? null;

        return [
            $o->user ? 'Buyer: '.self::who($o->user).($company ? ', '.$company : '') : null,
            $o->items()->get()->map(fn ($i) => $i->name.': '.money($i->total_cents).($i->gift_recipient_email ? ' (gift for '.$i->gift_recipient_email.')' : ''))->implode("\n"),
            $o->total_cents === 0 ? 'No payment was needed.' : 'Payment method: '.(['eft' => 'EFT', 'payfast' => 'PayFast', 'yoco' => 'Yoco', 'paystack' => 'Paystack'][$o->gateway] ?? $o->gateway),
        ];
    }

    private static function userUrl(User $u): string
    {
        return UserResource::getUrl('edit', ['record' => $u], panel: 'admin');
    }

    private static function orderUrl(Order $o): string
    {
        return url('/admin/orders/'.$o->number);
    }

    private static function companyUrl(Company $c): string
    {
        return app(CompanyService::class)->adminUrl($c);
    }
}
