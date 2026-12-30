<?php

namespace Tests\Feature;

use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Filament\Resources\FormDefinitions\FormDefinitionResource;
use App\Filament\Resources\LiveSessions\LiveSessionResource;
use App\Filament\Resources\LiveSessions\Pages\EditLiveSession;
use App\Filament\Resources\LiveSessions\RelationManagers\PresentersRelationManager;
use App\Livewire\FormWizard;
use App\Models\Candidacy\Session as CandidacySession;
use App\Models\Candidacy\Track;
use App\Models\Candidate;
use App\Models\CandidateSessionAttendance;
use App\Models\Course;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\LiveSession;
use App\Models\SessionPresenter;
use App\Models\SessionRegistration;
use App\Models\User;
use App\Services\CompletionService;
use App\Services\EnrolmentService;
use App\Services\ProgrammeSessions;
use App\Support\FormEngine;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** The Candidate Mentorship Hour: sessions, presenters, who may apply, registration, recordings and the candidacy link. Invented people only. */
class MentorshipHourTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'editor', 'learner', 'facilitator'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        Storage::fake('local');
        $this->travelTo('2027-01-15 09:00:00');
    }

    private function person(string $name, array $attrs = [], ?string $role = null): User
    {
        $u = User::create(['name' => $name, 'email' => str($name)->slug().'@example.test', 'password' => bcrypt('secret-password'), 'email_verified_at' => now()] + $attrs);
        if ($role) {
            $u->assignRole($role);
        }

        return $u;
    }

    private function programme(): Course
    {
        return Course::where('slug', 'candidate-mentorship-hour')->firstOrFail();
    }

    private function presenterForm(): FormDefinition
    {
        return FormDefinition::where('slug', 'mentorship-hour-presenter')->firstOrFail();
    }

    private function first(): LiveSession
    {
        return $this->programme()->liveSessions()->orderBy('starts_at')->firstOrFail();
    }

    private function sessions(): ProgrammeSessions
    {
        return app(ProgrammeSessions::class);
    }

    private function setSettings(array $changes): Course
    {
        $c = $this->programme();
        $c->update(['session_settings' => array_merge((array) $c->session_settings, $changes)]);

        return $c->fresh();
    }

    public function test_the_programme_is_seeded_as_a_draft_with_37_tuesday_sessions_linked_to_tracks_3_and_4(): void
    {
        $c = $this->programme();
        $this->assertSame(['draft', 'mentorship', 'free', false], [$c->status, $c->format, $c->access_mode, (bool) $c->certificate_enabled]);
        $this->assertSame(37, $c->liveSessions()->count());
        $this->assertTrue($c->liveSessions()->get()->every(fn ($s) => $s->starts_at->isTuesday() && $s->starts_at->format('H:i') === '13:00' && $s->ends_at->format('H:i') === '15:00'));
        $this->assertSame(0, $c->liveSessions()->whereNull('candidacy_track_id')->count());
        $this->assertCount(11, ProgrammeSessions::setting($c, 'reserve_topics'));
        $this->assertSame('2027-02-02', $this->first()->starts_at->format('Y-m-d'));
        $this->assertSame('Professional ethics', $this->first()->topic_one);
        $this->assertSame(37, CandidacySession::whereNotNull('live_session_id')->where('status', 'draft')->count()); // hidden until the programme is published

        $c->update(['status' => 'published']);
        $this->assertSame(37, CandidacySession::whereNotNull('live_session_id')->where('status', 'published')->count());
        $this->assertSame((int) $this->presenterForm()->id, (int) ProgrammeSessions::setting($c, 'presenter_form_id'));
    }

    public function test_running_the_updates_again_adds_nothing_twice_and_fixes_the_track_wording(): void
    {
        // as on the live site: the programme was saved, then the wording step stopped
        Track::where('number', 'Track 3')->update(['candidate_activity' => 'Two dedicated Thursdays per full month plus companion application hour.', 'schedule' => '2027 calendar, Thursdays 13h00–15h00 SAST']);
        Track::where('number', 'Track 1')->update(['schedule' => 'ACPM own wording']);
        (require database_path('migrations/2026_12_31_090100_seed_candidate_mentorship_hour.php'))->up();
        (require database_path('migrations/2026_12_31_090200_candidacy_tracks_tuesday_wording.php'))->up();

        $this->assertSame(1, Course::where('slug', 'candidate-mentorship-hour')->count());
        $this->assertSame(37, $this->programme()->liveSessions()->count());
        $this->assertSame(1, FormDefinition::where('slug', 'mentorship-hour-presenter')->count());
        $t3 = Track::where('number', 'Track 3')->first();
        $this->assertStringContainsString('Tuesdays', $t3->schedule);
        $this->assertStringStartsWith('Mentorship sessions', $t3->candidate_activity);
        $this->assertSame('ACPM own wording', Track::where('number', 'Track 1')->value('schedule'));
    }

    public function test_only_full_members_or_committee_members_may_open_the_presenter_form(): void
    {
        $form = $this->presenterForm();
        $form->update(['settings' => array_replace_recursive($form->settings, ['eligibility' => ['grades' => ['Invented Full Grade']]])]);

        $this->assertNotNull($this->sessions()->formRefusal($form->fresh(), null));
        $visitor = $this->person('Visitor Person');
        $associate = $this->person('Associate Person', ['is_member' => true, 'membership_grade' => 'Invented Associate Grade']);
        $full = $this->person('Full Person', ['is_member' => true, 'membership_grade' => 'invented full grade']);
        $committee = $this->person('Committee Person', ['is_committee' => true]);
        $lapsed = $this->person('Lapsed Person', ['is_member' => false, 'membership_grade' => 'Invented Full Grade']);

        foreach ([$visitor, $associate, $lapsed] as $u) {
            $this->assertNotNull($this->sessions()->formRefusal($form->fresh(), $u), $u->name);
        }
        foreach ([$full, $committee] as $u) {
            $this->assertNull($this->sessions()->formRefusal($form->fresh(), $u), $u->name);
        }

        // the page shows the reason and no form
        $this->actingAs($associate);
        Livewire::test(FormWizard::class, ['form' => $form->fresh()])->assertSet('refusal', 'Presenting is strictly for ACPM full members and ACPM committee members.')
            ->assertSee('This form is not open to you');
        $this->flushSession();
        $this->actingAs($full);
        Livewire::test(FormWizard::class, ['form' => $form->fresh()])->assertSet('refusal', null)->assertSee('Presenter details');

        // ACPM can open it to every member, or to anyone
        $form->update(['settings' => array_replace_recursive($form->fresh()->settings, ['eligibility' => ['who' => 'anyone']])]);
        $this->assertNull($this->sessions()->formRefusal($form->fresh(), $visitor));
    }

    public function test_a_visitor_is_asked_to_sign_in_with_the_rule_shown(): void
    {
        Livewire::test(FormWizard::class, ['form' => $this->presenterForm()])->assertSet('mustSignIn', true)
            ->assertSee('Who may send it:')->assertSee('strictly for ACPM full members');
    }

    public function test_the_session_field_lists_open_sessions_and_hides_taken_hours(): void
    {
        $item = ['type' => 'sessions', 'course' => 'candidate-mentorship-hour', 'include_reserve' => true, 'show_taken' => true];
        $choices = $this->sessions()->choices($item);
        $this->assertCount(48, $choices); // 37 dates and 11 reserve topics
        $label = ProgrammeSessions::choiceLabel($this->first());
        $this->assertSame('Open', $choices[$label]['state']);

        $first = $this->first();
        $first->presenters()->create(['name' => 'Invented Presenter', 'slot' => 'first', 'status' => 'confirmed']);
        $this->assertSame('Second hour open', $this->sessions()->choices($item)[$label]['state']);
        $first->presenters()->create(['name' => 'Second Presenter', 'slot' => 'second', 'status' => 'pending']);
        $this->assertFalse($this->sessions()->choices($item)[$label]['open']);
        $this->assertNotContains($label, FormEngine::options($item, []));

        // with holding turned off, an application awaiting review does not hold the hour
        $this->setSettings(['hold_on_apply' => false]);
        $this->assertSame('Second hour open', $this->sessions()->choices($item)[$label]['state']);
    }

    public function test_an_application_books_the_chosen_hours_for_review_and_a_taken_session_cannot_be_chosen(): void
    {
        $full = $this->person('Full Person', ['is_member' => true, 'membership_grade' => 'Member']);
        $label = ProgrammeSessions::choiceLabel($this->first());
        $sub = FormSubmission::create(['form_definition_id' => $this->presenterForm()->id, 'user_id' => $full->id, 'data' => [
            'full_name' => 'Full Person', 'designation' => 'Pr CPM', 'organisation' => 'Invented Builders', 'position' => 'Director', 'email' => 'full-person@example.test',
            'biography' => 'Invented biography.', 'consent_profile' => 'Yes', 'topic_route' => 'x', 'sessions' => [$label],
            'arrangement' => 'Option B – I will facilitate the first hour (13h00–14h00) and a co-presenter that I will arrange will facilitate the second hour (14h00–15h00).',
        ]]);
        $this->sessions()->received($sub);
        $p = SessionPresenter::firstOrFail();
        $this->assertSame([$this->first()->id, 'pending', 'first', 'Professional ethics', true, 'Director, Invented Builders'], [$p->live_session_id, $p->status, $p->slot, $p->topic, $p->show_publicly, $p->organisation]);

        // someone choosing the same session in a form gets a clear message once it is fully taken
        $this->first()->presenters()->create(['name' => 'Other Presenter', 'slot' => 'second', 'status' => 'confirmed']);
        $form = FormDefinition::create(['name' => 'Pick test', 'slug' => 'pick-test', 'is_active' => true, 'settings' => [], 'fields' => [
            ['type' => 'sessions', 'label' => 'Sessions', 'name' => 'sessions', 'course' => 'candidate-mentorship-hour', 'required' => true, 'max' => 2],
        ]]);
        $second = ProgrammeSessions::choiceLabel($this->programme()->liveSessions()->orderBy('starts_at')->skip(1)->first());
        Livewire::test(FormWizard::class, ['form' => $form])->set('answers.sessions', [$label])->call('submit')
            ->assertHasErrors(['answers.sessions.0' => 'in'])->assertSee('Someone has just taken this session');
        Livewire::test(FormWizard::class, ['form' => $form])->set('answers.sessions', [$second])->call('submit')->assertHasNoErrors();
    }

    public function test_recordings_open_after_the_session_to_members_only_and_are_view_only(): void
    {
        $s = $this->first();
        $lesson = $this->sessions()->recordingLesson($s);
        $this->assertSame('Past session recordings', $lesson->section->title);
        $this->assertSame($lesson->id, $this->sessions()->recordingLesson($s->fresh())->id); // made once
        $member = $this->person('Member Person', ['is_member' => true, 'membership_grade' => 'Member']);
        $other = $this->person('Other Person');
        $s = $s->fresh();

        $this->assertFalse($this->sessions()->recordingAccess($member, $s)[0]); // before the session
        $this->travelTo('2027-02-03 09:00:00');
        $this->assertTrue($this->sessions()->recordingAccess($member, $s)[0]);
        [$ok, $why] = $this->sessions()->recordingAccess($other, $s);
        $this->assertFalse($ok);
        $this->assertSame('Recordings of past sessions are for active ACPM members.', $why);
        $this->assertTrue($this->sessions()->recordingsViewOnly($lesson));

        $this->programme()->update(['status' => 'published']);
        $this->actingAs($other)->get($lesson->stepUrl())->assertRedirect(route('courses.show', $this->programme()));
        $this->flushSession();
        $this->actingAs($member)->get($lesson->stepUrl())->assertOk();

        // ACPM can change who may watch
        $this->setSettings(['recordings' => 'registered']);
        $this->assertFalse($this->sessions()->recordingAccess($member, $s->fresh())[0]);
        app(EnrolmentService::class)->enrol($other, $this->programme(), 'free');
        $this->assertTrue($this->sessions()->recordingAccess($other, $s->fresh())[0]);
        $this->setSettings(['recordings' => 'members', 'recordings_for_candidates' => true]);
        $candidate = $this->person('Candidate Person');
        Candidate::create(['user_id' => $candidate->id, 'reference' => 'TEST-1', 'status' => 'open']);
        $this->assertTrue($this->sessions()->recordingAccess($candidate, $s->fresh())[0]);
    }

    public function test_registration_follows_the_programme_setting(): void
    {
        $c = $this->programme();
        $c->update(['status' => 'published']);
        $learner = $this->person('Learner Person');
        $s = $this->first();

        // once: one free registration covers every session
        $this->assertFalse($this->sessions()->isRegisteredFor($learner, $s));
        app(EnrolmentService::class)->enrol($learner, $c, 'free');
        $this->assertTrue($this->sessions()->isRegisteredFor($learner, $s));

        // pick: people choose their sessions
        $this->setSettings(['registration' => 'pick']);
        $s = $s->fresh();
        $this->assertFalse($this->sessions()->isRegisteredFor($learner, $s));
        $this->actingAs($learner)->post(route('sessions.register', $s))->assertRedirect();
        $this->assertTrue(SessionRegistration::where('user_id', $learner->id)->where('live_session_id', $s->id)->exists());
        $this->assertTrue($this->sessions()->isRegisteredFor($learner, $s->fresh()));
        $this->actingAs($learner)->delete(route('sessions.unregister', $s))->assertRedirect();
        $this->assertFalse($this->sessions()->isRegisteredFor($learner, $s->fresh()));

        // each: registering for a session enrols a new person in the free programme
        $this->setSettings(['registration' => 'each']);
        $new = $this->person('New Person');
        $this->flushSession();
        $this->actingAs($new)->post(route('sessions.register', $s))->assertRedirect();
        $this->assertTrue($this->sessions()->isEnrolled($new, $c));
        $this->assertTrue($this->sessions()->isRegisteredFor($new, $s->fresh()));

        // the join link opens 30 minutes before, as set
        $this->travelTo($s->starts_at->clone()->subMinutes(40));
        $s->update(['join_url' => 'https://example.test/meet']);
        $this->assertFalse($this->sessions()->canJoinNow($new, $s->fresh()));
        $this->travelTo($s->starts_at->clone()->subMinutes(20));
        $this->assertTrue($this->sessions()->canJoinNow($new, $s->fresh()));
    }

    public function test_the_programme_page_and_presenter_page_show_sessions_and_presenters(): void
    {
        $c = $this->programme();
        $c->update(['status' => 'published']);
        $this->first()->presenters()->create(['name' => 'Shown Presenter', 'designation' => 'Pr CM', 'slot' => 'both', 'status' => 'confirmed', 'show_publicly' => true]);
        $this->first()->presenters()->create(['name' => 'Private Presenter', 'slot' => 'both', 'status' => 'confirmed', 'show_publicly' => false]);

        $this->get(route('courses.show', $c))->assertOk()->assertSee('Upcoming (37)')->assertSee('Professional ethics')
            ->assertSee('Shown Presenter')->assertDontSee('Private Presenter')->assertSee('Present a session');
        $this->get(route('programmes.presenters', $c))->assertOk()->assertSee('Who may present')->assertSee('Taken')
            ->assertSee('Reserve topics (11)')->assertSee('Sign in to apply');
    }

    public function test_presenters_get_a_certificate_and_letter_and_candidates_get_none(): void
    {
        $admin = $this->person('Admin Person', [], 'admin');
        $presenter = $this->person('Presenter Person', ['is_member' => true]);
        $s = $this->first();
        $p = $s->presenters()->create(['user_id' => $presenter->id, 'name' => 'Presenter Person', 'email' => 'presenter-person@example.test', 'slot' => 'first', 'status' => 'confirmed']);
        $this->setSettings(['presenter_cpd' => 1.5]);

        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(PresentersRelationManager::class, ['ownerRecord' => $s, 'pageClass' => EditLiveSession::class])
            ->callAction(TestAction::make('delivered')->table($p))->assertHasNoErrors();
        $p = $p->fresh();
        $this->assertSame('delivered', $p->status);
        $this->assertNotNull($p->certificate);
        $this->assertSame([$presenter->id, 1.5, '2027-02-02'], [$p->certificate->user_id, (float) $p->certificate->cpd_credits, $p->certificate->issued_at->format('Y-m-d')]);
        $this->assertStringContainsString('Presenter: Professional ethics', $p->certificate->course_title);

        $this->get(route('presenters.letter', $p))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->flushSession();
        $this->actingAs($presenter)->get(route('presenters.letter', $p))->assertForbidden();

        // the programme itself gives candidates no certificate
        $this->assertFalse((bool) $this->programme()->certificate_enabled);
    }

    public function test_attendance_marked_on_a_session_counts_on_the_candidate_case(): void
    {
        $c = $this->programme();
        $c->update(['status' => 'published']);
        $u = $this->person('Candidate Person');
        $candidate = Candidate::create(['user_id' => $u->id, 'reference' => 'TEST-2', 'status' => 'open']);
        $s = $this->first();

        app(CompletionService::class)->awardAttendance($s, $u, 120);
        $this->assertDatabaseHas('session_attendance', ['live_session_id' => $s->id, 'user_id' => $u->id, 'attended' => true]);
        $linked = CandidacySession::where('live_session_id', $s->id)->firstOrFail();
        $this->assertSame('attended', CandidateSessionAttendance::where('session_id', $linked->id)->where('candidate_id', $candidate->id)->value('status'));

        // a cancelled session leaves the candidates' list; turning the link off hides them all
        $s->update(['status' => 'cancelled']);
        $this->assertSame('cancelled', $linked->fresh()->status);
        $this->setSettings(['candidacy_link' => false]);
        $this->assertSame(0, CandidacySession::whereNotNull('live_session_id')->where('status', 'published')->count());
    }

    public function test_the_admin_pages_load(): void
    {
        $admin = $this->person('Admin Person', [], 'admin');
        Filament::setCurrentPanel('admin');
        $this->actingAs($admin);
        Livewire::test(EditCourse::class, ['record' => $this->programme()->getKey()])->assertOk()->assertSee('Sessions');
        Livewire::test(EditLiveSession::class, ['record' => $this->first()->getKey()])->assertOk();
        $this->get(LiveSessionResource::getUrl('index'))->assertOk()->assertSee('Year-end skills review');
        $this->get(FormDefinitionResource::getUrl('edit', ['record' => $this->presenterForm()]))->assertOk()->assertSee('Who may send it');
    }
}
