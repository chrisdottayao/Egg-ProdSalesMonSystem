<?php

namespace Tests\Feature;

use App\Models\EggGradingDaily;
use App\Models\EggProduction;
use App\Models\EggSale;
use App\Models\HenBatch;
use App\Models\Setting;
use App\Models\User;
use App\Support\EggPrices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubmissionLimitAndPriceSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-10-14';

    private User $staff;
    private User $manager;
    private User $admin;
    private HenBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-14 02:00:00'); // 10:00 Manila
        $this->staff   = User::factory()->create(['role' => 'staff', 'name' => 'Sara Staff']);
        $this->manager = User::factory()->create(['role' => 'manager', 'name' => 'Manny Manager']);
        $this->admin   = User::factory()->create(['role' => 'admin', 'name' => 'Adam Admin']);
        $this->batch   = HenBatch::create([
            'batch_id'   => 'HB-LIMIT-1',
            'batch_size' => 2000,
            'status'     => 'Active',
            'entry_date' => '2026-01-01',
            'building_no' => 1,
            'is_tracked' => true,
        ]);
    }

    // ── Egg Sales ──────────────────────────────────────────────────────────

    public function test_staff_can_submit_sales_up_to_3_times_and_4th_is_blocked(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->actingAs($this->staff)->post(route('sales.store'), [
                'date'           => self::TODAY,
                'egg_size'       => 'Medium',
                'quantity'       => 10 * $i,
                'price_per_unit' => 7.00,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, EggSale::withPending()->where('entered_by', $this->staff->id)->whereDate('date', self::TODAY)->count());

        // 4th attempt is blocked
        $response = $this->actingAs($this->staff)->post(route('sales.store'), [
            'date'           => self::TODAY,
            'egg_size'       => 'Small',
            'quantity'       => 50,
            'price_per_unit' => 6.00,
        ]);

        $response->assertSessionHasErrors(['date' => 'You have reached the maximum limit of 3 sales entries for today.']);
        $this->assertSame(3, EggSale::withPending()->where('entered_by', $this->staff->id)->whereDate('date', self::TODAY)->count());
    }

    public function test_admin_and_managers_are_exempt_from_sales_daily_limit(): void
    {
        foreach ([$this->admin, $this->manager] as $user) {
            for ($i = 1; $i <= 4; $i++) {
                $this->actingAs($user)->post(route('sales.store'), [
                    'date'           => self::TODAY,
                    'egg_size'       => 'Large',
                    'quantity'       => 15 * $i,
                    'price_per_unit' => 8.50,
                ])->assertSessionHasNoErrors();
            }
        }

        $this->assertSame(4, EggSale::where('entered_by', $this->admin->id)->whereDate('date', self::TODAY)->count());
        $this->assertSame(4, EggSale::where('entered_by', $this->manager->id)->whereDate('date', self::TODAY)->count());
    }

    // ── Egg Production ─────────────────────────────────────────────────────

    public function test_staff_can_submit_production_up_to_3_times_and_4th_is_blocked(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->actingAs($this->staff)->post(route('productions.store'), [
                'date'           => self::TODAY,
                'eggs_collected' => 500 * $i,
                'active_hens'    => 1000,
                'mortality'      => 1,
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(3, EggProduction::withPending()->where('user_id', $this->staff->id)->whereDate('date', self::TODAY)->count());

        // 4th attempt is blocked
        $response = $this->actingAs($this->staff)->post(route('productions.store'), [
            'date'           => self::TODAY,
            'eggs_collected' => 200,
            'active_hens'    => 1000,
            'mortality'      => 0,
        ]);

        $response->assertSessionHasErrors(['date' => 'You have reached the maximum limit of 3 production entries for today.']);
        $this->assertSame(3, EggProduction::withPending()->where('user_id', $this->staff->id)->whereDate('date', self::TODAY)->count());
    }

    public function test_admin_and_managers_are_exempt_from_production_daily_limit(): void
    {
        foreach ([$this->admin, $this->manager] as $user) {
            for ($i = 1; $i <= 4; $i++) {
                $this->actingAs($user)->post(route('productions.store'), [
                    'date'           => self::TODAY,
                    'eggs_collected' => 300 * $i,
                    'active_hens'    => 1200,
                    'mortality'      => 0,
                ])->assertSessionHasNoErrors();
            }
        }

        $this->assertSame(4, EggProduction::where('user_id', $this->admin->id)->whereDate('date', self::TODAY)->count());
        $this->assertSame(4, EggProduction::where('user_id', $this->manager->id)->whereDate('date', self::TODAY)->count());
    }

    // ── Daily Entry (Building & Grading) ───────────────────────────────────

    public function test_staff_can_submit_daily_entry_up_to_3_times_and_4th_is_blocked(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->actingAs($this->staff)->post(route('daily-entry.store'), [
                'date'      => self::TODAY,
                'buildings' => [$this->batch->id => ['population' => 1500, 'eggs_house' => 1000 + ($i * 10)]],
                'grading'   => ['Medium' => ['total_pcs' => 100 * $i]],
            ])->assertSessionHasNoErrors();
        }

        // 4th attempt is blocked
        $response = $this->actingAs($this->staff)->post(route('daily-entry.store'), [
            'date'      => self::TODAY,
            'buildings' => [$this->batch->id => ['population' => 1500, 'eggs_house' => 1050]],
            'grading'   => ['Medium' => ['total_pcs' => 400]],
        ]);

        $response->assertSessionHasErrors(['date' => 'You have reached the maximum limit of 3 Daily Entry submissions for today.']);
    }

    public function test_admin_and_managers_are_exempt_from_daily_entry_limit(): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->actingAs($this->manager)->post(route('daily-entry.store'), [
                'date'      => self::TODAY,
                'buildings' => [$this->batch->id => ['population' => 1500, 'eggs_house' => 900 + $i]],
                'grading'   => ['Medium' => ['total_pcs' => 50 * $i]],
            ])->assertSessionHasNoErrors();
        }
    }

    // ── Price Snapshot Preservation on Past Records ───────────────────────

    public function test_past_daily_entry_and_sales_records_retain_original_prices_after_settings_update(): void
    {
        // 1. Day 1: Prices set to Medium = 7.00, Large = 8.00
        Setting::set('egg_price_medium', 7.00);
        Setting::set('egg_price_large', 8.00);

        // Daily entry saved on Day 1: 100 pcs Medium => Estimated Revenue 700.00
        $this->actingAs($this->admin)->post(route('daily-entry.store'), [
            'date'      => self::TODAY,
            'buildings' => [$this->batch->id => ['population' => 1500, 'eggs_house' => 100]],
            'grading'   => ['Medium' => ['total_pcs' => 100]],
        ])->assertSessionHasNoErrors();

        // Sale saved on Day 1: 50 pcs Large @ 8.00 => total 400.00
        $this->actingAs($this->admin)->post(route('sales.store'), [
            'date'           => self::TODAY,
            'egg_size'       => 'Large',
            'quantity'       => 50,
            'price_per_unit' => '', // auto-fills 8.00
        ])->assertSessionHasNoErrors();

        $sale = EggSale::whereDate('date', self::TODAY)->firstOrFail();
        $this->assertSame(8.00, (float) $sale->price_per_unit);
        $this->assertSame(400.00, (float) $sale->total_amount);

        $gradeRow = EggGradingDaily::whereDate('date', self::TODAY)->where('category', 'Medium')->firstOrFail();
        $this->assertSame(7.00, (float) $gradeRow->unit_price);
        $this->assertSame(700.00, (float) $gradeRow->estimated_revenue);

        // 2. Advance time to tomorrow: Admin updates prices in Settings
        $this->travelTo('2026-10-15 02:00:00'); // 10:00 Manila on next day

        $prices = [];
        foreach (EggPrices::sizes() as $size) {
            $prices[EggPrices::fieldKey($size)] = 9.00;
        }
        $prices['medium'] = 12.00;
        $prices['large']  = 15.00;

        $this->actingAs($this->admin)->patch(route('settings.update'), ['egg_prices' => $prices])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(12.00, EggPrices::for('Medium'));
        $this->assertSame(15.00, EggPrices::for('Large'));

        // 3. Past sales record keeps original unit price and total amount
        $sale->refresh();
        $this->assertSame(8.00, (float) $sale->price_per_unit);
        $this->assertSame(400.00, (float) $sale->total_amount);

        // 4. Past Daily Entry (2026-10-14) retains original Estimated Revenue of ₱700.00
        $pastPage = $this->actingAs($this->admin)->get(route('daily-entry.index', ['date' => self::TODAY]))
            ->assertOk();

        $pastPage->assertSee('₱700.00');
        $pastPage->assertDontSee('₱1,200.00');
        $pastPage->assertSee('data-category="Medium" data-price="7.0000"', false);
        $pastPage->assertSee('Uses original egg prices from Oct 14, 2026 (snapshot)');

        // 5. Today's (2026-10-15) live Daily Entry uses the new Settings price of 12.00
        $todayPage = $this->actingAs($this->admin)->get(route('daily-entry.index'))
            ->assertOk();

        $todayPage->assertSee('data-category="Medium" data-price="12.0000"', false);
        $todayPage->assertSee('Uses current Settings egg prices');
    }
}

