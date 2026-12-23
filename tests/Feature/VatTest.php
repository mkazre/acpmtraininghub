<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings;
use App\Filament\Resources\Courses\Pages\EditCourse;
use App\Models\Coupon;
use App\Models\Course;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Commerce\CartService;
use App\Services\Commerce\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** VAT for the whole website and per programme, and the note under prices. */
class VatTest extends TestCase
{
    use RefreshDatabase;

    private function course(string $title, array $extra = []): Course
    {
        return Course::create($extra + ['title' => $title, 'slug' => str($title)->slug(), 'status' => 'published', 'published_at' => now(), 'access_mode' => 'buy', 'price_cents' => 70000, 'format' => 'online']);
    }

    private function product(Course $course): Product
    {
        return Product::create(['name' => $course->title, 'slug' => $course->slug.'-p', 'type' => 'course', 'course_id' => $course->id, 'price_cents' => $course->price_cents, 'is_active' => true]);
    }

    /** @param  list<Course>  $courses */
    private function totals(array $courses, ?string $coupon = null): array
    {
        $this->actingAs(User::factory()->create());
        $carts = app(CartService::class);
        foreach ($courses as $c) {
            $carts->add($this->product($c));
        }
        if ($coupon) {
            $this->assertNull($carts->applyCoupon($coupon));
        }

        return $carts->totals($carts->current()->fresh());
    }

    private function mode(string $mode): void
    {
        Setting::put('vat_mode', $mode);
    }

    public function test_prices_include_vat_by_default(): void
    {
        $t = $this->totals([$this->course('Alpha')]);
        $this->assertSame(70000, $t['total']);
        $this->assertSame(9130, $t['vat']);
        $this->assertSame('VAT included (15%)', $t['vat_label']);
    }

    public function test_vat_added_at_checkout_goes_on_top_and_is_shown_next_to_the_price(): void
    {
        $this->mode('exclusive');
        $course = $this->course('Alpha');
        $t = $this->totals([$course]);
        $this->assertSame(80500, $t['total']);
        $this->assertSame(10500, $t['vat']);
        $this->assertSame('VAT (15%)', $t['vat_label']);

        $this->get(route('courses.show', $course))->assertOk()->assertSee('+ 15% VAT, added at checkout.');
        $this->get(route('cart'))->assertOk()->assertSee('VAT (15%)')->assertSee('R 805.00');
    }

    public function test_no_vat_shows_no_vat_line(): void
    {
        $this->mode('none');
        $t = $this->totals([$this->course('Alpha')]);
        $this->assertSame([70000, 0, null], [$t['total'], $t['vat'], $t['vat_label']]);
        $this->get(route('cart'))->assertOk()->assertDontSee('VAT included')->assertDontSee('VAT (');
    }

    public function test_a_programme_choice_wins_over_the_website_setting(): void
    {
        $this->mode('exclusive');
        $exempt = $this->course('Exempt', ['vat_mode' => 'none']);
        $plain = $this->course('Plain');
        $t = $this->totals([$exempt, $plain]);
        $this->assertSame(70000 + 80500, $t['total']);
        $this->assertSame(10500, $t['vat']);

        $this->get(route('courses.show', $exempt))->assertOk()->assertDontSee('+ 15% VAT, added at checkout.'); // the related programme below may still show its own
        $this->get(route('courses.show', $plain))->assertOk()->assertSee('+ 15% VAT');
    }

    public function test_a_coupon_comes_off_before_vat_is_added(): void
    {
        $this->mode('exclusive');
        Coupon::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'is_active' => true]);
        $t = $this->totals([$this->course('Alpha')], 'HALF');
        $this->assertSame(35000, $t['discount']);
        $this->assertSame(5250, $t['vat']);
        $this->assertSame(40250, $t['total']);
    }

    public function test_an_order_keeps_the_vat_it_was_charged(): void
    {
        $this->mode('exclusive');
        $course = $this->course('Alpha');
        $this->totals([$course]);
        $order = app(OrderService::class)->createFromCart(app(CartService::class)->current(), auth()->user(), ['email' => 'buyer@example.com'], 'eft');
        $this->assertSame([80500, 10500, 10500], [$order->total_cents, $order->vat_cents, $order->vat_added_cents]);

        Setting::put('vat_rate', 20);
        $this->mode('none');
        $this->assertSame('VAT (15%)', $order->fresh()->vatLabel());
        $this->assertSame('VAT included (15%)', Order::make(['vat_cents' => 9130])->vatLabel()); // orders from before this change
    }

    public function test_the_note_under_prices_shows_only_when_written(): void
    {
        $course = $this->course('Alpha');
        $this->get(route('courses.show', $course))->assertOk()->assertDontSee('Prices include 15% VAT.');

        Setting::put('vat_note', 'All prices include VAT.');
        $this->get(route('courses.show', $course))->assertOk()->assertSee('All prices include VAT.');

        Setting::put('vat_note', '');
        $this->get(route('courses.show', $course))->assertOk()->assertDontSee('All prices include VAT.');
    }

    public function test_the_choices_can_be_saved_in_the_admin_panel(): void
    {
        Role::findOrCreate('admin', 'web');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $course = $this->course('Alpha');

        Livewire::test(Settings::class)->fillForm(['vat_mode' => 'exclusive', 'vat_rate' => 15, 'vat_note' => null])->call('save')->assertHasNoFormErrors();
        $this->assertSame('exclusive', setting('vat_mode'));

        Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm(['vat_mode' => 'none'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('none', $course->fresh()->vat_mode);
        Livewire::test(EditCourse::class, ['record' => $course->id])->fillForm(['vat_mode' => null])->call('save')->assertHasNoFormErrors();
        $this->assertNull($course->fresh()->vat_mode);
    }
}
