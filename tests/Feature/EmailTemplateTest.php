<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\LmsNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_notification_uses_the_acpm_template(): void
    {
        $user = User::factory()->create();
        foreach ([new LmsNotification('enrolled', ['heading' => 'Welcome', 'action' => ['Start', url('/')]]), new ResetPassword('token')] as $notification) {
            $html = (string) $notification->toMail($user)->render();
            $this->assertStringContainsString('images/email-logo.png', $html);
            $this->assertMatchesRegularExpression('/<h1[^>]*color: #A29061/', $html);
            $this->assertMatchesRegularExpression('/<a[^>]*class="button"[^>]*background-color: #012D6B/', $html);
            $this->assertStringContainsString('ASSOCIATION OF CONSTRUCTION PROJECT MANAGERS', $html);
        }
    }
}
