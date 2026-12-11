<?php

namespace Database\Seeders;

use App\Models\CourseCategory;
use App\Models\FormDefinition;
use App\Models\Menu;
use App\Models\Page;
use App\Models\User;
use Illuminate\Database\Seeder;

class SiteContentSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::role('admin')->first();

        // ── Forms
        FormDefinition::updateOrCreate(['slug' => 'contact'], [
            'name' => 'Contact form',
            'fields' => [
                ['label' => 'First name', 'name' => 'first_name', 'type' => 'text', 'width' => 'half', 'required' => true],
                ['label' => 'Last name', 'name' => 'last_name', 'type' => 'text', 'width' => 'half', 'required' => true],
                ['label' => 'Email', 'name' => 'email', 'type' => 'email', 'width' => 'half', 'required' => true],
                ['label' => 'Phone', 'name' => 'phone', 'type' => 'tel', 'width' => 'half', 'required' => false],
                ['label' => 'Subject', 'name' => 'subject', 'type' => 'select', 'width' => 'full', 'required' => true, 'options' => "Programmes & enrolment\nCPD records & certificates\nCompany / group bookings\nMembership\nOther"],
                ['label' => 'Message', 'name' => 'message', 'type' => 'textarea', 'width' => 'full', 'required' => true],
                ['label' => 'I agree that ACPM may process my details to respond to this enquiry (POPIA).', 'name' => 'consent', 'type' => 'checkbox', 'required' => true],
            ],
            'notify_emails' => ['admin@acpm.co.za'],
            'submit_label' => 'Send message',
            'success_message' => 'Thank you. The ACPM team will get back to you shortly.',
            'is_active' => true,
        ]);

        // ── Pages
        $page = fn (string $slug, string $title, array $attrs) => Page::updateOrCreate(['slug' => $slug, 'parent_id' => null], array_merge([
            'title' => $title, 'status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $admin?->id,
        ], $attrs));

        $home = $page('home', 'Home', ['layout' => 'builder', 'html' => file_get_contents(resource_path('builder-seeds/home.html')), 'css' => '', 'seo_title' => 'ACPM Training Hub · CPD for construction project managers', 'sort' => 0]);
        $home->snapshot('Initial design');

        $page('about-us', 'About us', ['layout' => 'builder', 'sort' => 1, 'html' => <<<'HTML'
<section class="b-section bg-navy">
  <div class="b-container b-stack-sm" style="max-width:860px">
    <p class="b-eyebrow">ABOUT US</p>
    <h1 class="b-h1">[About ACPM heading]</h1>
    <p class="b-lead">[About ACPM introduction]</p>
  </div>
</section>
<section class="b-section">
  <div class="b-container b-columns">
    <div class="b-col b-stack-sm"><p class="b-eyebrow">WHO WE ARE</p><h2 class="b-h2">Association of Construction Project Managers</h2></div>
    <div class="b-col b-text"><p>[About copy to be supplied by ACPM]</p><p>[Mission and values]</p></div>
  </div>
</section>
<section class="b-section bg-surface">
  <div class="b-container b-stack">
    <div class="b-heading-row"><div class="b-stack-sm"><p class="b-eyebrow">PROGRAMMES</p><h2 class="b-h2">Learning across the full project lifecycle</h2></div><a href="/programmes" class="b-link">View all programmes →</a></div>
    <x-dynamic type="category-grid" data-limit="9"></x-dynamic>
  </div>
</section>
<div class="b-band-wrap" style="padding-top:96px"><div class="b-band is-navy"><div class="b-band-copy"><p class="b-eyebrow">MEMBERSHIP</p><h2 class="b-h2">Renew your 2026 ACPM membership</h2></div><a href="https://acpm.glueup.com/" class="b-btn is-gold">Renew now</a></div></div>
HTML]);

        $page('contact-us', 'Contact us', ['layout' => 'builder', 'sort' => 2, 'html' => <<<'HTML'
<section class="b-section bg-navy is-tight">
  <div class="b-container b-stack-sm">
    <p class="b-eyebrow">CONTACT US</p>
    <h1 class="b-h1">Get in touch</h1>
    <p class="b-lead">Questions about a programme, your CPD record or a company booking? Send us a message and the ACPM team will respond.</p>
  </div>
</section>
<section class="b-section">
  <div class="b-container b-columns" style="gap:64px">
    <div class="b-col b-stack-sm" style="flex:0 1 360px">
      <h2 class="b-h3">ACPM office</h2>
      <p class="b-muted">Spaces Office, Pegasus Building 1, 210 Amarand Avenue, Menlyn Maine Precinct, Waterkloof Glen Ext 2, Pretoria, 0181</p>
      <div class="b-divider"></div>
      <p><strong>Phone</strong><br><a class="b-link" href="tel:+27120032892">+27 12 003 2892</a></p>
      <p><strong>General enquiries</strong><br><a class="b-link" href="mailto:admin@acpm.co.za">admin@acpm.co.za</a></p>
      <p><strong>Events &amp; webinars</strong><br><a class="b-link" href="mailto:events@acpm.co.za">events@acpm.co.za</a></p>
    </div>
    <div class="b-col"><x-dynamic type="form" data-form="contact"></x-dynamic></div>
  </div>
</section>
HTML]);

        $legal = '<h2>[Heading]</h2><p>[%s to be supplied by ACPM]</p>';
        $page('privacy-policy', 'Privacy policy', ['layout' => 'rich', 'sort' => 10, 'body' => sprintf($legal, 'Privacy policy (POPIA)')]);
        $page('terms-and-conditions', 'Terms & conditions', ['layout' => 'rich', 'sort' => 11, 'body' => sprintf($legal, 'Terms and conditions')]);
        $page('refund-policy', 'Refund policy', ['layout' => 'rich', 'sort' => 12, 'body' => sprintf($legal, 'Refund and cancellation policy')]);

        // ── Menus
        $about = Page::where('slug', 'about-us')->first();
        $header = Menu::updateOrCreate(['location' => 'header'], ['name' => 'Main menu']);
        $header->items()->delete();
        $header->items()->create(['label' => 'HOME', 'type' => 'route', 'url' => 'home', 'sort' => 0, 'visibility' => 'all']);
        $prog = $header->items()->create(['label' => 'PROGRAMMES', 'type' => 'route', 'url' => 'catalogue', 'sort' => 1, 'visibility' => 'all']);
        $header->items()->create(['parent_id' => $prog->id, 'label' => 'ALL PROGRAMMES', 'type' => 'route', 'url' => 'catalogue', 'sort' => 0, 'visibility' => 'all']);
        foreach (CourseCategory::orderBy('sort')->get() as $i => $c) {
            $header->items()->create(['parent_id' => $prog->id, 'label' => $c->name, 'type' => 'category', 'target_id' => $c->id, 'sort' => $i + 1, 'visibility' => 'all']);
        }
        $header->items()->create(['label' => 'ABOUT US', 'type' => 'page', 'target_id' => $about?->id, 'sort' => 2, 'visibility' => 'all']);
        $header->items()->create(['label' => 'LOGIN', 'type' => 'route', 'url' => 'login', 'sort' => 3, 'visibility' => 'guests']);
        $header->items()->create(['label' => 'MY ACCOUNT', 'type' => 'route', 'url' => 'my-learning', 'sort' => 4, 'visibility' => 'auth']);

        $fp = Menu::updateOrCreate(['location' => 'footer_programmes'], ['name' => 'Footer: Programmes']);
        $fp->items()->delete();
        foreach (CourseCategory::orderBy('sort')->get() as $i => $c) {
            $fp->items()->create(['label' => $c->name, 'type' => 'category', 'target_id' => $c->id, 'sort' => $i, 'visibility' => 'all']);
        }

        $fh = Menu::updateOrCreate(['location' => 'footer_hub'], ['name' => 'Footer: The Hub']);
        $fh->items()->delete();
        $fh->items()->create(['label' => 'Home', 'type' => 'route', 'url' => 'home', 'sort' => 0, 'visibility' => 'all']);
        $fh->items()->create(['label' => 'About us', 'type' => 'page', 'target_id' => $about?->id, 'sort' => 1, 'visibility' => 'all']);
        $fh->items()->create(['label' => 'Research & insights', 'type' => 'route', 'url' => 'insights.index', 'sort' => 2, 'visibility' => 'all']);
        $fh->items()->create(['label' => 'Login', 'type' => 'route', 'url' => 'login', 'sort' => 3, 'visibility' => 'guests']);
        $fh->items()->create(['label' => 'My learning', 'type' => 'route', 'url' => 'my-learning', 'sort' => 3, 'visibility' => 'auth']);
        $fh->items()->create(['label' => 'Contact us', 'type' => 'route', 'url' => 'contact', 'sort' => 4, 'visibility' => 'all']);
        $fh->items()->create(['label' => 'Verify a certificate', 'type' => 'url', 'url' => '/verify', 'sort' => 5, 'visibility' => 'all']);
    }
}
