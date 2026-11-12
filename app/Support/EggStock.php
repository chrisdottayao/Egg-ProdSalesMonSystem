<?php

namespace App\Support;

use App\Models\EggGradingDaily;
use App\Models\EggSale;
use App\Models\Setting;
use Illuminate\Support\Carbon;

/**
 * Calculates live approved egg stock on hand from the configured cutoff date
 * (`settings.stock_tracking_start_date`), keeping older historical/synthetic
 * records intact for reports and forecasting without inflating current stock.
 */
class EggStock
{
    public const SETTING_KEY = 'stock_tracking_start_date';
    public const PCS_PER_CASE = 360;
    public const PCS_PER_TRAY = 30;

    /** Sellable sizes in display order (using EggSale's 'XL' label). */
    public const SELLABLE_SIZES = [
        'Peewee',
        'Small',
        'Medium',
        'Large',
        'XL',
        'Jumbo',
        'No Value',
        'No Weight',
    ];

    /** Loss / discount grades kept separate from sellable inventory. */
    public const LOSS_GRADES = [
        'Broken',
        'Dirty',
        'Waste',
        'TAPON',
    ];

    public static function startDate(): string
    {
        $saved = Setting::get(self::SETTING_KEY);
        if (! is_string($saved) || trim($saved) === '') {
            return ManilaDate::todayString();
        }

        try {
            return Carbon::parse($saved)->toDateString();
        } catch (\Throwable) {
            return ManilaDate::todayString();
        }
    }

    /**
     * Breakdown of pieces into cases / trays / pieces (1 case = 12 trays = 360 pcs,
     * 1 tray = 30 pcs). Negative totals yield 0/0/0 to avoid signed modulo artifacts.
     *
     * @return array{cases: int, trays: int, pieces: int}
     */
    public static function breakdown(int $pieces): array
    {
        if ($pieces <= 0) {
            return ['cases' => 0, 'trays' => 0, 'pieces' => 0];
        }

        return [
            'cases'  => intdiv($pieces, self::PCS_PER_CASE),
            'trays'  => intdiv($pieces % self::PCS_PER_CASE, self::PCS_PER_TRAY),
            'pieces' => $pieces % self::PCS_PER_TRAY,
        ];
    }

    /**
     * Approved stock on hand from $startDate (or configured cutoff) onward.
     *
     * @return array{
     *     start_date: string,
     *     by_size: array<string, array{size: string, graded: int, sold: int, on_hand: int, cases: int, trays: int, pieces: int}>,
     *     total_graded: int,
     *     total_sold: int,
     *     total_on_hand: int,
     *     breakdown: array{cases: int, trays: int, pieces: int},
     *     loss_grades: array<string, array{category: string, graded: int, sold: int, on_hand: int}>,
     *     total_loss_pcs: int,
     * }
     */
    public static function summary(?string $startDate = null): array
    {
        $cutoff = $startDate ? Carbon::parse($startDate)->toDateString() : self::startDate();

        // Both models carry the HasApproval global scope, so only approved rows count.
        $rawGraded = EggGradingDaily::query()
            ->whereDate('date', '>=', $cutoff)
            ->selectRaw('category, SUM(total_pcs) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $graded = [];
        foreach ($rawGraded as $category => $total) {
            $key = $category === 'XLarge' ? 'XL' : $category;
            $graded[$key] = ($graded[$key] ?? 0) + (int) $total;
        }

        $rawSold = EggSale::query()
            ->whereDate('date', '>=', $cutoff)
            ->selectRaw('egg_size, SUM(quantity) as total')
            ->groupBy('egg_size')
            ->pluck('total', 'egg_size');

        $sold = [];
        foreach ($rawSold as $size => $total) {
            $key = $size === 'XLarge' ? 'XL' : $size;
            $sold[$key] = ($sold[$key] ?? 0) + (int) $total;
        }

        $bySize = [];
        $totalGraded = 0;
        $totalSold = 0;
        $totalOnHand = 0;

        foreach (self::SELLABLE_SIZES as $size) {
            $sizeGraded = $graded[$size] ?? 0;
            $sizeSold   = $sold[$size] ?? 0;
            $onHand     = $sizeGraded - $sizeSold;

            $bySize[$size] = [
                'size'    => $size,
                'graded'  => $sizeGraded,
                'sold'    => $sizeSold,
                'on_hand' => $onHand,
            ] + self::breakdown($onHand);

            $totalGraded += $sizeGraded;
            $totalSold   += $sizeSold;
            $totalOnHand += $onHand;
        }

        $lossGrades = [];
        $totalLossPcs = 0;

        foreach (self::LOSS_GRADES as $category) {
            $catGraded = $graded[$category] ?? 0;
            $catSold   = $category === 'TAPON' ? 0 : ($sold[$category] ?? 0);
            $onHand    = $catGraded - $catSold;

            $lossGrades[$category] = [
                'category' => $category,
                'graded'   => $catGraded,
                'sold'     => $catSold,
                'on_hand'  => $onHand,
            ];

            $totalLossPcs += $onHand;
        }

        return [
            'start_date'     => $cutoff,
            'by_size'        => $bySize,
            'total_graded'   => $totalGraded,
            'total_sold'     => $totalSold,
            'total_on_hand'  => $totalOnHand,
            'breakdown'      => self::breakdown($totalOnHand),
            'loss_grades'    => $lossGrades,
            'total_loss_pcs' => $totalLossPcs,
        ];
    }
}

