<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BuildingDaily;
use App\Models\CullRecord;
use App\Models\EggProduction;
use App\Models\EggSale;
use App\Models\HenBatch;
use App\Models\User;
use App\Models\WeatherDaily;
use App\Support\EggStock;
use App\Support\LatestEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EggProductionController extends Controller
{
    // TODO: calibrate if profiling on real hardware suggests a different size
    private const IMPORT_CHUNK_SIZE = 500;

    public function index(Request $request)
    {
        // Phase 3B: staff also see their own pending/rejected entries here.
        $productions = EggProduction::visibleTo($request->user())->with(['user', 'entrant', 'approver'])->latest('date')->paginate(20);
        $activeHens  = HenBatch::activeHenCount();

        // S4: per-building view. egg_productions is the farm-wide daily rollup
        // (no building column), so filtering by building lists that building's
        // own building_daily rows instead. Ended buildings stay selectable so
        // their history remains reachable.
        $filterBuildings = HenBatch::tracked()->whereNotNull('building_no')
            ->orderByRaw('COALESCE(display_no, building_no) ASC')->get();
        $selectedBuilding = $filterBuildings->firstWhere('id', (int) $request->input('building_id'));
        $buildingRows = $selectedBuilding
            ? BuildingDaily::visibleTo($request->user())->with(['henBatch', 'user', 'approver'])->where('hen_batch_id', $selectedBuilding->id)
                ->latest('date')->paginate(20)->withQueryString()
            : null;

        // THI context alongside each row's date — read-only, no prediction here.
        $dates = ($buildingRows ?? $productions)->pluck('date')->map(fn ($d) => $d->format('Y-m-d'));
        $weatherByDate = WeatherDaily::whereIn('date', $dates)
            ->get(['date', 'thi'])
            ->keyBy(fn ($w) => $w->date->format('Y-m-d'));

        $latest = LatestEntry::for(EggProduction::class);
        $eggStock = EggStock::summary();

        return view('productions.index', compact(
            'productions', 'activeHens', 'weatherByDate', 'latest', 'eggStock',
            'filterBuildings', 'selectedBuilding', 'buildingRows'
        ));
    }

    /**
     * S4: delete one building's row for one day from the per-building view.
     * BuildingDaily's deleted hook re-runs the farm-wide rollup for that date.
     */
    public function destroyBuildingRow(BuildingDaily $buildingDaily)
    {
        $this->denyStaffChange($buildingDaily);

        $label = $buildingDaily->henBatch?->display_label;
        $date  = $buildingDaily->date->toDateString();
        $buildingDaily->delete();

        AuditLog::create([
            'user_id'    => auth()->id(),
            'action'     => 'delete',
            'model_type' => 'BuildingDaily',
            'model_id'   => $buildingDaily->id,
            'details'    => [
                'building'   => $label,
                'date'       => $date,
                'population' => $buildingDaily->population,
                'eggs_house' => $buildingDaily->eggs_house,
            ],
        ]);

        return redirect()->route('productions.index', ['building_id' => $buildingDaily->hen_batch_id])
            ->with('success', "Deleted {$label}'s entry for {$date}.");
    }

    public function store(Request $request)
    {
        // egg_size/egg_weight are no longer asked for on this form — a day's
        // production spans all sellable sizes plus loss grades, so a single
        // modal size/weight was misleading. Not in the rules below, so a new
        // row just takes the egg_size column's DB default and a null weight;
        // size-level detail belongs to Egg Grading Daily.
        $validated = $request->validate([
            'date'             => $this->entryDateRules(true, $request->input('queued_at')),
            'eggs_collected'   => 'required|integer|min:0|max:200000',
            'active_hens'      => 'required|integer|min:1',
            'mortality'        => 'required|integer|min:0',
            'spoilage_count'   => 'nullable|integer|min:0',
            'spoilage_reason'  => 'nullable|string',
            'feed_bags'        => 'nullable|numeric|min:0',
            'feed_cost_per_bag' => 'nullable|numeric|min:0',
            'notes'            => 'nullable|string',
        ]);

        $validated['spoilage_count'] = $validated['spoilage_count'] ?? 0;
        $validated['user_id'] = auth()->id();

        if (! $request->user()->canManageRecords()) {
            $existingCount = EggProduction::withPending()
                ->where('user_id', $request->user()->id)
                ->whereDate('date', $validated['date'])
                ->count();

            if ($existingCount >= 3) {
                return back()->withInput()->withErrors(['date' => 'You have reached the maximum limit of 3 production entries for today.']);
            }
        }

        // Phase 3B item 2: staff entries (including offline replays) wait for review.
        $production = EggProduction::create($validated + EggProduction::approvalFieldsFor($request->user()));

        return redirect()->route('productions.index')
            ->with('success', $production->isPending()
                ? 'Production entry saved. It is waiting for a manager or admin to approve it before it counts in totals.'
                : 'Production entry saved successfully!')
            ->with('latest_ids', [$production->id]);
    }

    public function edit(EggProduction $production)
    {
        $this->denyStaffChange($production);

        return view('productions.edit', compact('production'));
    }

    public function update(Request $request, EggProduction $production)
    {
        $this->denyStaffChange($production);

        // Same as store(): egg_size/egg_weight are no longer part of this form,
        // so editing a record never touches those two columns (existing values,
        // if any, are left exactly as they were).
        $validated = $request->validate([
            'date'             => $this->editDateRules($production),
            'eggs_collected'   => 'required|integer|min:0|max:200000',
            'active_hens'      => 'required|integer|min:1',
            'mortality'        => 'required|integer|min:0',
            'spoilage_count'   => 'nullable|integer|min:0',
            'spoilage_reason'  => 'nullable|string',
            'feed_bags'        => 'nullable|numeric|min:0',
            'feed_cost_per_bag' => 'nullable|numeric|min:0',
            'notes'            => 'nullable|string',
        ]);

        $validated['spoilage_count'] = $validated['spoilage_count'] ?? 0;
        $validated['user_id'] = auth()->id();

        $production->update($validated + EggProduction::approvalFieldsFor($request->user()));

        return redirect()->route('productions.index')->with('success', $production->isPending()
            ? 'Production record updated and sent for approval.'
            : 'Production record updated.');
    }

    public function destroy(EggProduction $production)
    {
        $this->denyStaffChange($production);

        $production->delete();
        return redirect()->route('productions.index')->with('success', 'Production record deleted.');
    }

    // ── Search: date range / size / contributor ─────────────────────────────

    public function search(Request $request)
    {
        $startDate    = $request->input('start_date');
        $endDate      = $request->input('end_date');
        $eggSize      = $request->input('egg_size');
        $contributor  = $request->input('contributor'); // 'none' = unattributed, numeric = user id, else free-text name

        $productionsQuery = EggProduction::visibleTo($request->user())->with('user')->orderByDesc('date');
        $buildingsQuery   = BuildingDaily::visibleTo($request->user())->with(['user', 'henBatch'])->orderByDesc('date');

        if ($startDate) {
            $productionsQuery->whereDate('date', '>=', $startDate);
            $buildingsQuery->whereDate('date', '>=', $startDate);
        }
        if ($endDate) {
            $productionsQuery->whereDate('date', '<=', $endDate);
            $buildingsQuery->whereDate('date', '<=', $endDate);
        }
        if ($eggSize) {
            // building_daily has no egg_size column — it's a production-level
            // classification, not tracked per building — so this filter only
            // narrows the egg_productions results.
            $productionsQuery->where('egg_size', $eggSize);
        }

        if ($contributor === 'none') {
            $productionsQuery->whereNull('user_id');
            $buildingsQuery->whereNull('user_id');
        } elseif (is_numeric($contributor)) {
            $productionsQuery->where('user_id', $contributor);
            $buildingsQuery->where('user_id', $contributor);
        } elseif (filled($contributor)) {
            $productionsQuery->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$contributor}%"));
            $buildingsQuery->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$contributor}%"));
        }

        $hasFilters = $startDate || $endDate || $eggSize || filled($contributor);

        $productions = $hasFilters ? $productionsQuery->paginate(25, ['*'], 'productions_page') : collect();
        $buildings   = $hasFilters ? $buildingsQuery->paginate(25, ['*'], 'buildings_page') : collect();

        // Dropdown source: only users who actually have at least one attributed
        // entry in either table, so the list stays meaningful as data grows.
        $contributorIds = EggProduction::whereNotNull('user_id')->distinct()->pluck('user_id')
            ->merge(BuildingDaily::whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->unique();
        $contributors = User::whereIn('id', $contributorIds)->orderBy('name')->get(['id', 'name']);

        $eggSizes = ['Peewee', 'Small', 'Medium', 'Large', 'XL', 'Jumbo'];

        return view('productions.search', compact(
            'productions', 'buildings', 'contributors', 'eggSizes',
            'startDate', 'endDate', 'eggSize', 'contributor', 'hasFilters'
        ));
    }

    // ── Historical CSV Import ─────────────────────────────────────────────

    public function downloadTemplate()
    {
        // egg_size/egg_weight are intentionally absent here going forward — a
        // day's production spans all sellable sizes plus loss grades, so a
        // single modal size/weight per day is misleading. Size-level detail
        // belongs to Egg Grading Daily. The import logic still tolerates these
        // two columns if an older CSV includes them (untouched, per scope),
        // this template just no longer asks for them.
        $headers = [
            'date', 'eggs_collected', 'active_hens',
            'mortality_count', 'feed_bags', 'feed_cost_per_bag', 'eggs_sold',
            'price_per_unit', 'culled_count', 'cull_reason', 'notes',
        ];

        $rows = [
            ['2024-01-01', 182, 200, 0, 4,  95.00, 165, 9.00, 0, '',                 'SPC Farm — normal laying day'],
            ['2024-01-02', 176, 200, 1, 4,  95.00, 158, 9.00, 0, '',                 'SPC Farm — 1 mortality noted'],
            ['2024-01-03', 188, 199, 0, '', '',    172, 9.00, 4, 'Age',              'SPC Farm — routine culling Batch A'],
            ['2024-01-04', 170, 195, 0, 4,  95.00, 150, 9.50, 0, '',                 'SPC Farm — price increase day'],
            ['2024-01-05', 185, 195, 2, 4,  95.00, 163, 9.00, 0, 'Health Condition', 'SPC Farm — 2 mortalities health-related'],
        ];

        return response()->stream(function () use ($headers, $rows) {
            $h = fopen('php://output', 'w');
            fputcsv($h, $headers);
            foreach ($rows as $row) {
                fputcsv($h, $row);
            }
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="historical_import_template.csv"',
        ]);
    }

    public function importHistorical(Request $request)
    {
        $request->validate(['csv_file' => 'required|file|mimes:csv,txt|max:10240']);

        $handle       = fopen($request->file('csv_file')->getPathname(), 'r');
        $headers      = null;
        $rowNumber    = 0;
        $stats        = [
            'prod_imported'  => 0, 'prod_skipped'  => 0,
            'sales_imported' => 0, 'sales_skipped' => 0,
            'cull_imported'  => 0, 'cull_skipped'  => 0,
            'errors'         => 0,
        ];
        $errors       = [];
        $defaultBatch = HenBatch::where('status', 'Active')->first();

        // ── Preload existing keys once, so duplicate checks don't hit the DB per row ──
        $existingProdDates = EggProduction::withPending()->pluck('date')
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->flip()->all();

        $existingSaleKeys = EggSale::withPending()->get(['date', 'egg_size'])
            ->map(fn ($s) => $s->date->format('Y-m-d') . '|' . $s->egg_size)
            ->flip()->all();

        $existingCullDates = CullRecord::withPending()->pluck('date')
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->flip()->all();

        $prodRows     = [];
        $saleRows     = [];
        $saleDates    = []; // every date touched by an imported sale row, for the production_id backfill
        $cullRows     = [];

        DB::beginTransaction();

        try {
            while (($line = fgetcsv($handle)) !== false) {
                // Parse header row (first non-empty line)
                if ($headers === null) {
                    $headers    = array_map(fn($h) => strtolower(trim($h)), $line);
                    $headers[0] = ltrim($headers[0], "\xEF\xBB\xBF"); // strip BOM
                    continue;
                }

                $rowNumber++;

                // Skip fully blank rows
                if (count(array_filter($line, fn($v) => trim($v) !== '')) === 0) {
                    continue;
                }

                // Pad short rows and combine with headers
                $line = array_pad($line, count($headers), '');
                $data = array_combine($headers, array_map('trim', array_slice($line, 0, count($headers))));

                // Validate date
                try {
                    $parsed = Carbon::parse($data['date'] ?? '');
                    // Reject obviously bad parses (Carbon parses empty string as now())
                    if (empty(trim($data['date'] ?? ''))) throw new \Exception('Empty');
                    $date = $parsed->format('Y-m-d');
                } catch (\Throwable) {
                    $errors[] = "Row {$rowNumber}: Invalid or missing date — '{$data['date']}'.";
                    $stats['errors']++;
                    continue;
                }

                $eggsCollected = (int) ($data['eggs_collected'] ?? 0);
                $activeHens    = (int) ($data['active_hens'] ?? 0);

                if ($eggsCollected <= 0 || $activeHens <= 0) {
                    $errors[] = "Row {$rowNumber} ({$date}): eggs_collected and active_hens must both be greater than zero.";
                    $stats['errors']++;
                    continue;
                }

                $eggSize = $this->mapEggSize($data['egg_size'] ?? '');

                // ── 1. egg_productions ───────────────────────────────────────────
                if (isset($existingProdDates[$date])) {
                    $stats['prod_skipped']++;
                } else {
                    $prodRows[] = [
                        'date'           => $date,
                        'eggs_collected' => $eggsCollected,
                        'active_hens'    => $activeHens,
                        'egg_size'       => $eggSize,
                        'egg_weight'     => is_numeric($data['egg_weight'] ?? '') && $data['egg_weight'] !== ''
                                                ? (float) $data['egg_weight'] : null,
                        'mortality'      => max(0, (int) ($data['mortality_count'] ?? 0)),
                        'feed_bags'      => is_numeric($data['feed_bags'] ?? '') && $data['feed_bags'] !== ''
                                                ? (float) $data['feed_bags'] : null,
                        'feed_cost_per_bag' => is_numeric($data['feed_cost_per_bag'] ?? '') && $data['feed_cost_per_bag'] !== ''
                                                ? (float) $data['feed_cost_per_bag'] : null,
                        'notes'          => ($data['notes'] ?? '') !== '' ? $data['notes'] : null,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ];
                    $existingProdDates[$date] = true; // catches duplicate dates within this same file
                    $stats['prod_imported']++;

                    if (count($prodRows) >= self::IMPORT_CHUNK_SIZE) {
                        $this->flushProductionBatch($prodRows);
                    }
                }

                // ── 2. egg_sales (only if eggs_sold > 0) ─────────────────────────
                $eggsSold = (int) ($data['eggs_sold'] ?? 0);
                if ($eggsSold > 0) {
                    $saleKey = $date . '|' . $eggSize;

                    if ($eggsSold > $eggsCollected) {
                        $errors[] = "Row {$rowNumber} ({$date}): eggs_sold ({$eggsSold}) exceeds eggs_collected ({$eggsCollected}) — sales row skipped.";
                        $stats['sales_skipped']++;
                    } elseif (isset($existingSaleKeys[$saleKey])) {
                        $stats['sales_skipped']++;
                    } else {
                        $price = is_numeric($data['price_per_unit'] ?? '') ? (float) $data['price_per_unit'] : 0.0;
                        $saleRows[] = [
                            'date'           => $date,
                            'egg_size'       => $eggSize,
                            'quantity'       => $eggsSold,
                            'price_per_unit' => $price,
                            'total_amount'   => $eggsSold * $price,
                            'production_id'  => null, // backfilled after import via a single join query
                            'notes'          => null,
                            'created_at'     => now(),
                            'updated_at'     => now(),
                        ];
                        $existingSaleKeys[$saleKey] = true;
                        $saleDates[$date]            = true;
                        $stats['sales_imported']++;

                        if (count($saleRows) >= self::IMPORT_CHUNK_SIZE) {
                            $this->flushSaleBatch($saleRows);
                        }
                    }
                }

                // ── 3. cull_records (only if culled_count > 0) ───────────────────
                $culledCount = (int) ($data['culled_count'] ?? 0);
                if ($culledCount > 0) {
                    if (isset($existingCullDates[$date])) {
                        $stats['cull_skipped']++;
                    } elseif (! $defaultBatch) {
                        $errors[] = "Row {$rowNumber} ({$date}): No active hen batch found — cull record skipped.";
                        $stats['cull_skipped']++;
                    } else {
                        $cullRows[] = [
                            'date'            => $date,
                            'hen_batch_id'    => $defaultBatch->id,
                            'quantity_culled' => $culledCount,
                            'reason'          => $this->mapCullReason($data['cull_reason'] ?? ''),
                            'notes'           => null,
                            'created_at'      => now(),
                            'updated_at'      => now(),
                        ];
                        $existingCullDates[$date] = true;
                        $stats['cull_imported']++;

                        if (count($cullRows) >= self::IMPORT_CHUNK_SIZE) {
                            $this->flushCullBatch($cullRows);
                        }
                    }
                }
            }

            fclose($handle);

            $this->flushProductionBatch($prodRows);
            $this->flushSaleBatch($saleRows);
            $this->flushCullBatch($cullRows);

            // ── Backfill egg_sales.production_id for the dates touched by this import ──
            if (! empty($saleDates)) {
                DB::table('egg_sales')
                    ->join('egg_productions', function ($join) {
                        $join->on('egg_productions.date', '=', 'egg_sales.date')
                             ->on('egg_productions.egg_size', '=', 'egg_sales.egg_size');
                    })
                    ->whereNull('egg_sales.production_id')
                    ->whereIn('egg_sales.date', array_keys($saleDates))
                    ->update(['egg_sales.production_id' => DB::raw('egg_productions.id')]);
            }

            // Bulk import bypasses per-row model events, so record one summary
            // audit entry instead of thousands of per-row ones.
            AuditLog::create([
                'user_id'    => auth()->id(),
                'action'     => 'import',
                'model_type' => 'HistoricalCsvImport',
                'model_id'   => null,
                'details'    => $stats,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw $e;
        }

        // Store error log in cache for 1 hour (user can download it)
        $errorToken = null;
        if (! empty($errors)) {
            $errorToken = Str::uuid()->toString();
            Cache::put("import_errors_{$errorToken}", $errors, now()->addHour());
        }

        return redirect()->route('productions.index')->with([
            'import_summary'     => $stats,
            'import_error_token' => $errorToken,
        ]);
    }

    private function flushProductionBatch(array &$rows): void
    {
        if (empty($rows)) return;

        // Approval only: historical rows keep user_id null (no real contributor).
        $approval = EggProduction::approvalFieldsFor(auth()->user());
        EggProduction::insert(array_map(fn ($r) => $approval + $r, $rows));

        $rows = [];
    }

    private function flushSaleBatch(array &$rows): void
    {
        if (empty($rows)) return;

        EggSale::insert(self::withEntryFields($rows, EggSale::class));

        $rows = [];
    }

    private function flushCullBatch(array &$rows): void
    {
        if (empty($rows)) return;

        CullRecord::insert(self::withEntryFields($rows, CullRecord::class));

        $rows = [];
    }

    /**
     * Imports are admin/manager only (S16), so rows land approved by the
     * importer; were a staff member ever let in, they would land pending
     * (Phase 3B item 2). Every write path decides the same way.
     */
    private static function withEntryFields(array $rows, string $model): array
    {
        $fields = $model::entryFieldsFor(auth()->user());

        return array_map(fn ($r) => $fields + $r, $rows);
    }

    public function downloadImportErrors(string $token)
    {
        $errors = Cache::get("import_errors_{$token}");

        if (! $errors) {
            return redirect()->route('productions.index')
                ->with('error', 'Error log not found or has expired (1-hour limit).');
        }

        return response()->stream(function () use ($errors) {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['#', 'Error Description']);
            foreach ($errors as $i => $error) {
                fputcsv($h, [$i + 1, $error]);
            }
            fclose($h);
        }, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="import_errors.csv"',
        ]);
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function mapEggSize(string $input): string
    {
        return match (strtolower(trim($input))) {
            'peewee'                     => 'Peewee',
            'small'                      => 'Small',
            'medium'                     => 'Medium',
            'xl', 'extra large', 'x-l'  => 'XL',
            'jumbo'                      => 'Jumbo',
            default                      => 'Large',
        };
    }

    private function mapCullReason(string $input): string
    {
        return match (strtolower(trim($input))) {
            'age'                           => 'Age',
            'low productivity', 'low prod'  => 'Low Productivity',
            'health condition', 'health'    => 'Health Condition',
            default                         => 'Other',
        };
    }
}
