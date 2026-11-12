<?php

namespace Tests\Feature;

use App\Models\EggGradingDaily;
use App\Models\EggSale;
use App\Models\Setting;
use App\Models\User;
use App\Support\EggStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EggStockTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_date_defaults_to_today_manila_date_when_unset(): void
    {
        // 20:00 UTC on Oct 14 = 04:00 Manila on Oct 15.
        $this->travelTo('2026-10-14 20:00:00');

        $this->assertSame('2026-10-15', EggStock::startDate());
    }

    public function test_admin_can_update_stock_tracking_start_date_and_others_cannot(): void
    {
        $this->travelTo('2026-10-14 02:00:00');
        Setting::set('egg_price_large', 8.50);
        Setting::set('feed_price_per_bag_estimate', 1650);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->patch(route('settings.update'), [
            'stock_tracking_start_date' => '2026-10-01',
        ])->assertRedirect(route('settings.index'))->assertSessionHasNoErrors();

        $this->assertSame('2026-10-01', Setting::get(EggStock::SETTING_KEY));
        $this->assertSame('2026-10-01', EggStock::startDate());
        $this->assertSame('8.5', (string) Setting::get('egg_price_large'));
        $this->assertSame('1650', (string) Setting::get('feed_price_per_bag_estimate'));

        foreach (['staff', 'manager'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->patch(route('settings.update'), [
                'stock_tracking_start_date' => '2026-09-01',
            ])->assertForbidden();
        }
        $this->assertSame('2026-10-01', EggStock::startDate());
    }

    public function test_egg_stock_excludes_pre_cutoff_and_unapproved_rows_and_maps_xlarge_to_xl(): void
    {
        $this->travelTo('2026-10-14 02:00:00');
        Setting::set(EggStock::SETTING_KEY, '2026-10-10');

        // Pre-cutoff historical rows (must be excluded from live stock)
        EggGradingDaily::create(['date' => '2026-10-09', 'category' => 'XLarge', 'cases' => 2, 'trays' => 9, 'pieces' => 10]); // 1000
        EggGradingDaily::create(['date' => '2026-10-09', 'category' => 'Medium', 'cases' => 1, 'trays' => 4, 'pieces' => 20]); // 500
        EggSale::create(['date' => '2026-10-09', 'egg_size' => 'XL', 'quantity' => 100, 'price_per_unit' => 9, 'total_amount' => 900]);

        // Approved rows on/after cutoff
        EggGradingDaily::create(['date' => '2026-10-10', 'category' => 'XLarge', 'cases' => 2, 'trays' => 1, 'pieces' => 5]); // 755
        EggGradingDaily::create(['date' => '2026-10-11', 'category' => 'Medium', 'cases' => 1, 'trays' => 0, 'pieces' => 0]); // 360
        EggGradingDaily::create(['date' => '2026-10-11', 'category' => 'Large', 'cases' => 0, 'trays' => 10, 'pieces' => 0]); // 300
        EggGradingDaily::create(['date' => '2026-10-11', 'category' => 'Broken', 'cases' => 0, 'trays' => 0, 'pieces' => 25]); // 25
        EggGradingDaily::create(['date' => '2026-10-11', 'category' => 'TAPON', 'cases' => 0, 'trays' => 0, 'pieces' => 10]);  // 10

        EggSale::create(['date' => '2026-10-11', 'egg_size' => 'XL', 'quantity' => 120, 'price_per_unit' => 10, 'total_amount' => 1200]);
        EggSale::create(['date' => '2026-10-11', 'egg_size' => 'Medium', 'quantity' => 60, 'price_per_unit' => 8, 'total_amount' => 480]);
        EggSale::create(['date' => '2026-10-11', 'egg_size' => 'Broken', 'quantity' => 5, 'price_per_unit' => 3, 'total_amount' => 15]);

        // Pending and rejected post-cutoff rows (must not count)
        EggGradingDaily::create(['approval_status' => 'pending', 'date' => '2026-10-12', 'category' => 'Large', 'cases' => 2, 'trays' => 6, 'pieces' => 0]);
        EggGradingDaily::create(['approval_status' => 'rejected', 'date' => '2026-10-12', 'category' => 'Peewee', 'cases' => 1, 'trays' => 0, 'pieces' => 0]);
        EggSale::create(['approval_status' => 'pending', 'date' => '2026-10-12', 'egg_size' => 'Medium', 'quantity' => 200, 'price_per_unit' => 8, 'total_amount' => 1600]);
        EggSale::create(['approval_status' => 'rejected', 'date' => '2026-10-12', 'egg_size' => 'XL', 'quantity' => 50, 'price_per_unit' => 10, 'total_amount' => 500]);

        $summary = EggStock::summary();

        $this->assertSame('2026-10-10', $summary['start_date']);
        $this->assertSame(755, $summary['by_size']['XL']['graded']);
        $this->assertSame(120, $summary['by_size']['XL']['sold']);
        $this->assertSame(635, $summary['by_size']['XL']['on_hand']);
        $this->assertSame(1, $summary['by_size']['XL']['cases']);
        $this->assertSame(9, $summary['by_size']['XL']['trays']);
        $this->assertSame(5, $summary['by_size']['XL']['pieces']);

        $this->assertSame(300, $summary['by_size']['Medium']['on_hand']);
        $this->assertSame(300, $summary['by_size']['Large']['on_hand']);
        $this->assertSame(0, $summary['by_size']['Peewee']['on_hand']);

        // Total sellable = 635 + 300 + 300 = 1,235 (3 cases, 5 trays, 5 pcs)
        $this->assertSame(1235, $summary['total_on_hand']);
        $this->assertSame(['cases' => 3, 'trays' => 5, 'pieces' => 5], $summary['breakdown']);

        // Loss grades stay separate
        $this->assertSame(20, $summary['loss_grades']['Broken']['on_hand']);
        $this->assertSame(10, $summary['loss_grades']['TAPON']['on_hand']);
    }

    public function test_productions_page_shows_current_egg_stocks_and_admin_settings_link(): void
    {
        $this->travelTo('2026-10-14 02:00:00');
        Setting::set(EggStock::SETTING_KEY, '2026-10-10');
        EggGradingDaily::create(['date' => '2026-10-14', 'category' => 'XLarge', 'cases' => 1, 'trays' => 0, 'pieces' => 0]); // 360
        EggSale::create(['date' => '2026-10-14', 'egg_size' => 'XL', 'quantity' => 30, 'price_per_unit' => 10, 'total_amount' => 300]);

        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($admin)->get(route('productions.index'))
            ->assertOk()
            ->assertSee('Current Egg Stocks')
            ->assertSee('330 pcs')
            ->assertSee('2026-10-10')
            ->assertSee('Change cutoff in Settings');

        $this->actingAs($staff)->get(route('productions.index'))
            ->assertOk()
            ->assertSee('Current Egg Stocks')
            ->assertSee('330 pcs')
            ->assertDontSee('Change cutoff in Settings');
    }
}

