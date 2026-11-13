<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasApproval;
use App\Support\EggPrices;
use Illuminate\Database\Eloquent\Model;

class EggGradingDaily extends Model
{
    use Auditable; // Phase 3 item 2
    use HasApproval; // Phase 3B: staff grading waits for review

    protected $table = 'egg_grading_daily';

    // 1 case = 12 trays = 360 pieces
    private const TRAYS_PER_CASE = 12;
    private const PIECES_PER_CASE = 360;
    private const PIECES_PER_TRAY = self::PIECES_PER_CASE / self::TRAYS_PER_CASE;

    public const CATEGORIES = [
        'No Value', 'No Weight', 'Peewee', 'Small', 'Medium',
        'Large', 'XLarge', 'Jumbo', 'Broken', 'Dirty', 'Waste', 'TAPON',
    ];

    // Categories that are a partition of the day's production, not a deduction from it
    public const NON_DEDUCTING_CATEGORIES = ['Broken', 'Dirty', 'Waste'];

    protected $fillable = [
        'date',
        'category',
        'cases',
        'trays',
        'pieces',
        'total_pcs',
        'unit_price',
        'estimated_revenue',
    ];

    protected $casts = [
        'date'              => 'date',
        'unit_price'        => 'decimal:2',
        'estimated_revenue' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::saving(function (EggGradingDaily $model) {
            $model->total_pcs = ($model->cases * self::PIECES_PER_CASE)
                + ($model->trays * self::PIECES_PER_TRAY)
                + $model->pieces;

            $sellable = ['No Value', 'No Weight', 'Peewee', 'Small', 'Medium', 'Large', 'XLarge', 'Jumbo'];
            if (in_array($model->category, $sellable, true)) {
                $priceKey = $model->category === 'XLarge' ? 'XL' : $model->category;
                if ($model->unit_price === null) {
                    $model->unit_price = EggPrices::priceForDate($model->date, $priceKey);
                }
                $model->estimated_revenue = round($model->total_pcs * (float) $model->unit_price, 2);
            } else {
                $model->unit_price ??= 0.0;
                $model->estimated_revenue = 0.0;
            }
        });
    }
}
