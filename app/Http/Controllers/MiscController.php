<?php

namespace App\Http\Controllers;

use App\Models\ContentAccessLog;
use App\Models\Course;
use App\Models\CourseCategory;
use App\Models\LiveSession;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Support\AlertHooks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class MiscController extends Controller
{
    public function sessionIcs(LiveSession $session)
    {
        return response($session->toIcs(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($session->title).'.ics"',
        ]);
    }

    /** Personal subscribable calendar of all live sessions for the learner's programmes. */
    public function calendarFeed(string $token)
    {
        $user = User::where('ical_token', $token)->firstOrFail();
        $courseIds = $user->enrolments()->pluck('course_id');
        $sessions = LiveSession::where(fn ($q) => $q->whereIn('course_id', $courseIds)->orWhereNull('course_id'))
            ->where('starts_at', '>=', now()->subMonths(1))->orderBy('starts_at')->get();

        $events = $sessions->map(function ($s) {
            $ics = $s->toIcs();
            preg_match('/BEGIN:VEVENT.*END:VEVENT/s', $ics, $m);

            return $m[0] ?? '';
        })->implode("\r\n");

        $cal = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//ACPM Training Hub//EN\r\nX-WR-CALNAME:ACPM Training Hub\r\nCALSCALE:GREGORIAN\r\n".$events."\r\nEND:VCALENDAR\r\n";

        return response($cal, 200, ['Content-Type' => 'text/calendar; charset=utf-8']);
    }

    public function manifest()
    {
        return response()->json([
            'name' => setting('site_name', 'ACPM Training Hub'),
            'short_name' => 'ACPM Hub',
            'description' => 'CPD for built-environment professionals',
            'start_url' => '/my-learning',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#FFFFFF',
            'theme_color' => '#012D6B',
            'icons' => [
                ['src' => asset('images/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => asset('images/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json']);
    }

    public function offline()
    {
        return view('errors.offline');
    }

    public function sitemap()
    {
        $xml = cache()->remember('sitemap.xml', 3600, function () {
            $map = Sitemap::create()->add(Url::create(route('home'))->setPriority(1.0))
                ->add(Url::create(route('catalogue'))->setPriority(0.9))
                ->add(Url::create(route('insights.index'))->setPriority(0.7));
            if (setting('glueup_sync_events', false)) {
                $map->add(Url::create(route('events.index'))->setPriority(0.8));
            }
            Page::published()->where('noindex', false)->where('slug', '!=', 'home')->get()->each(fn ($p) => $map->add(Url::create($p->url)->setLastModificationDate($p->updated_at)));
            CourseCategory::all()->each(fn ($c) => $map->add(Url::create(route('catalogue.category', $c))));
            Course::published()->get()->each(fn ($c) => $map->add(Url::create(route('courses.show', $c))->setLastModificationDate($c->updated_at)->setPriority(0.8)));
            Post::published()->get()->each(fn ($p) => $map->add(Url::create(route('insights.show', $p))->setLastModificationDate($p->updated_at)));

            return $map->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots()
    {
        $body = setting('discourage_search', false)
            ? "User-agent: *\nDisallow: /\n"
            : (setting('robots_txt') ?: "User-agent: *\nDisallow: /admin\nDisallow: /my-learning\nDisallow: /account\nDisallow: /checkout\nDisallow: /cart\nDisallow: /materials\n")."\nSitemap: ".route('sitemap')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }

    public function protectionLog(Request $request)
    {
        $data = json_decode($request->getContent(), true) ?: $request->all();
        $event = in_array($data['event'] ?? '', ['copy_attempt', 'devtools', 'print_attempt']) ? $data['event'] : 'unknown';
        ContentAccessLog::record($event, substr((string) ($data['subject'] ?? ''), 0, 250));

        return response()->noContent();
    }

    public function impersonate(Request $request, User $user)
    {
        abort_if($user->hasRole('admin'), 403, 'Administrators cannot be impersonated.');
        $adminId = $request->user()->id;
        activity()->causedBy($request->user())->performedOn($user)->log('impersonated');
        AlertHooks::raise('impersonate', $request->user()->name.' logged in as '.$user->name, [$request->user()->name.' opened the website as '.$user->name.' ('.$user->email.').'], url('/admin/activities'));
        Auth::login($user);
        $request->session()->put('impersonator_id', $adminId);
        $user->forceFill(['active_session_id' => $request->session()->getId()])->saveQuietly();

        return redirect()->route('my-learning');
    }

    public function stopImpersonating(Request $request)
    {
        $adminId = $request->session()->pull('impersonator_id');
        abort_unless($adminId, 403);
        Auth::login(User::findOrFail($adminId));

        return redirect('/admin/users');
    }
}
