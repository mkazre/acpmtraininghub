<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PageExpiredTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'learner', 'editor', 'facilitator'] as $role) {
            Role::findOrCreate($role);
        }
        Setting::put('single_session', false);
        // Laravel skips this check in tests; here it must behave as on the live website
        $this->app->bind(VerifyCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends VerifyCsrfToken
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => $app->make(VerifyCsrfToken::class));
    }

    private function user(string $role): User
    {
        return tap(User::create(['name' => 'Sam Person', 'email' => $role.'@home.test', 'password' => Hash::make('old-password1'), 'email_verified_at' => now()]))->assignRole($role);
    }

    public function test_signing_out_works_from_an_old_page(): void
    {
        $this->actingAs($this->user('learner'))->post('/logout', ['_token' => 'old'])->assertRedirect(route('home'));
        $this->assertGuest();
        $this->post('/logout', ['_token' => 'old'])->assertRedirect(route('home')); // already signed out

        $this->actingAs($this->user('admin'))->post('/admin/logout', ['_token' => 'old'])->assertRedirect();
        $this->assertGuest();
        $this->post('/admin/logout', ['_token' => 'old'])->assertRedirect();
    }

    public function test_an_old_form_comes_back_with_what_was_typed(): void
    {
        $res = $this->from('/login')->post('/login', ['_token' => 'old', 'email' => 'sam@home.test', 'password' => 'secret-word']);
        $res->assertRedirect('/login')->assertSessionHas('warning');
        $this->assertSame('sam@home.test', session()->getOldInput('email'));
        $this->assertNull(session()->getOldInput('password'));
        $this->postJson('/login', ['_token' => 'old'])->assertStatus(419); // scripts ask for a new token themselves
    }

    public function test_an_open_page_can_get_a_new_token(): void
    {
        $user = $this->user('learner');
        $this->getJson('/session/refresh')->assertOk()->assertJsonPath('user', null)->assertJsonStructure(['token']);
        $res = $this->actingAs($user)->getJson('/session/refresh')->assertOk()->assertJsonPath('user', $user->id);
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertGreaterThanOrEqual(480, config('session.lifetime'));
        foreach (['/', '/login'] as $page) {
            auth()->logout();
            $this->get($page)->assertOk()->assertSee('window.acpmSession', false);
        }
        $this->get('/admin/login')->assertOk()->assertSee('window.acpmSession', false);
    }
}
