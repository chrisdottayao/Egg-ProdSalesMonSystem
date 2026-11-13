<x-app-layout>
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-800">Egg Production Entry</h1>
        <a href="{{ route('productions.search') }}" class="flex items-center gap-2 bg-gray-100 text-gray-700 px-4 py-2 rounded-lg hover:bg-gray-200 transition-colors text-sm font-medium">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            Search Records
        </a>
    </div>

    @if(session('success'))
        <div class="bg-green-50 border-l-4 border-green-500 px-4 py-3 rounded-lg text-sm text-green-800">{{ session('success') }}</div>
    @endif

    {{-- Current Egg Stocks --}}
    <div class="bg-white rounded-lg shadow-md p-6" id="currentEggStocks">
        <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
            <div>
                <h2 class="text-lg font-bold text-gray-800">Current Egg Stocks</h2>
                <p class="text-xs text-gray-500 mt-1">
                    Approved grading minus approved sales from <span class="font-semibold text-gray-700">{{ $eggStock['start_date'] }}</span> onward (1 case = 12 trays = 360 pcs; 1 tray = 30 pcs).
                    @if(auth()->user()->role === 'admin')
                        <a href="{{ route('settings.index') }}#stock-tracking" class="text-blue-600 hover:underline font-medium ml-1">Change cutoff in Settings</a>
                    @endif
                </p>
            </div>
            <div class="text-right bg-green-50 border border-green-200 rounded-lg px-4 py-2">
                <div class="text-xs font-semibold uppercase tracking-wide text-green-700">Total Sellable On-Hand</div>
                <div class="text-2xl font-bold text-[#2E7D32]">{{ number_format($eggStock['total_on_hand']) }} pcs</div>
                @if($eggStock['total_on_hand'] > 0)
                    <div class="text-xs text-green-800 mt-0.5">
                        {{ number_format($eggStock['breakdown']['cases']) }} {{ \Illuminate\Support\Str::plural('case', $eggStock['breakdown']['cases']) }}
                        · {{ $eggStock['breakdown']['trays'] }} {{ \Illuminate\Support\Str::plural('tray', $eggStock['breakdown']['trays']) }}
                        · {{ $eggStock['breakdown']['pieces'] }} {{ \Illuminate\Support\Str::plural('pc', $eggStock['breakdown']['pieces']) }}
                    </div>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-3">
            @foreach($eggStock['by_size'] as $size => $item)
                <div class="rounded-lg border {{ $item['on_hand'] < 0 ? 'border-orange-300 bg-orange-50' : 'border-gray-200 bg-gray-50' }} p-3">
                    <div class="text-xs font-semibold text-gray-600">{{ $size }}</div>
                    <div class="text-lg font-bold {{ $item['on_hand'] < 0 ? 'text-orange-700' : 'text-gray-800' }} mt-0.5">
                        {{ number_format($item['on_hand']) }}
                    </div>
                    <div class="text-[11px] text-gray-500 mt-0.5">
                        @if($item['on_hand'] > 0)
                            {{ $item['cases'] }}c · {{ $item['trays'] }}t · {{ $item['pieces'] }}p
                        @else
                            pcs on hand
                        @endif
                    </div>
                    <div class="text-[11px] text-gray-400 mt-1 border-t border-gray-200 pt-1">
                        Graded {{ number_format($item['graded']) }} · Sold {{ number_format($item['sold']) }}
                    </div>
                </div>
            @endforeach
        </div>

        @php $hasLossGrades = collect($eggStock['loss_grades'])->contains(fn ($g) => $g['graded'] > 0 || $g['sold'] > 0); @endphp
        @if($hasLossGrades)
            <div class="mt-4 pt-3 border-t border-gray-100 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                <span class="font-semibold text-gray-600">Loss / Discount Grades (excluded from sellable stock):</span>
                @foreach($eggStock['loss_grades'] as $grade)
                    @if($grade['graded'] > 0 || $grade['sold'] > 0)
                        <span>
                            <span class="font-medium text-gray-700">{{ $grade['category'] }}:</span>
                            {{ number_format($grade['on_hand']) }} pcs
                            @if($grade['sold'] > 0)
                                <span class="text-gray-400">(graded {{ number_format($grade['graded']) }}, sold {{ number_format($grade['sold']) }})</span>
                            @endif
                        </span>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    {{-- Entry Form --}}
    <div class="bg-white rounded-lg shadow-md p-6">
        @if($errors->any())
            <div class="bg-red-50 border-l-4 border-red-500 px-4 py-3 rounded-lg text-sm text-red-800 mb-4">
                <p class="font-semibold mb-1">Please fix the following:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('productions.store') }}" class="space-y-4" id="productionStoreForm">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Date</label>
                    <input type="date" name="date" value="{{ \App\Support\ManilaDate::todayString() }}" min="{{ \App\Support\ManilaDate::todayString() }}" max="{{ \App\Support\ManilaDate::todayString() }}" readonly title="Entries can only be recorded for today"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    @error('date')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Eggs Collected</label>
                    <input type="number" name="eggs_collected" value="{{ old('eggs_collected') }}" placeholder="0" min="0" max="200000"
                        class="w-full px-3 py-2 border {{ $errors->has('eggs_collected') ? 'border-red-400' : 'border-gray-300' }} rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    @error('eggs_collected')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Active Hens <span class="text-red-500">*</span></label>
                    <input type="number" name="active_hens" value="{{ old('active_hens', $activeHens ?: '') }}" placeholder="0" min="1"
                        class="w-full px-3 py-2 border {{ $errors->has('active_hens') ? 'border-red-400' : 'border-gray-300' }} rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    @error('active_hens')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500 mt-1">Required for every entry</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Mortality Count</label>
                    <input type="number" name="mortality" value="{{ old('mortality', 0) }}" placeholder="0" min="0"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Spoilage Count</label>
                    <input type="number" name="spoilage_count" value="{{ old('spoilage_count', 0) }}" placeholder="0" min="0"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" />
                    @error('spoilage_count')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Spoilage Reason</label>
                    <input type="text" name="spoilage_reason" value="{{ old('spoilage_reason') }}" placeholder="e.g. Cracked, rotten"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" />
                    @error('spoilage_reason')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Feed Sacks Used</label>
                    <input type="number" name="feed_bags" value="{{ old('feed_bags') }}" placeholder="0" step="0.01" min="0"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" />
                    <p class="text-xs text-gray-500 mt-1">Sack count, not weight — 1 sack = 50kg</p>
                    @error('feed_bags')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Feed Cost per Sack (₱)</label>
                    <input type="number" name="feed_cost_per_bag" value="{{ old('feed_cost_per_bag') }}" placeholder="0.00" step="0.01" min="0"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" />
                    @error('feed_cost_per_bag')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Observational Notes</label>
                <textarea name="notes" rows="3" placeholder="Enter any observations..."
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]">{{ old('notes') }}</textarea>
            </div>

            <div class="flex items-center justify-between">
                <div class="bg-gray-50 px-4 py-2 rounded-lg" id="rateDisplay">
                    <span class="text-sm text-gray-700">Production Rate: </span>
                    <span class="text-lg font-bold text-[#4CAF50]" id="rateValue">0%</span>
                </div>
                <button type="submit" class="bg-[#4CAF50] text-white px-6 py-2 rounded-lg hover:bg-green-600 transition-colors font-medium">
                    Save
                </button>
            </div>
        </form>
    </div>

    {{-- Production History --}}
    <div class="bg-white rounded-lg shadow-md p-6" x-data="{ showHistoricalImport: false, uploading: false }">
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div class="flex items-center gap-3 flex-wrap">
                <h2 class="text-lg font-bold text-gray-800">Production History</h2>
                <x-latest-entry.legend :latest="$latest" />
            </div>
            @if(auth()->user()->canManageRecords())
            <button @click="showHistoricalImport = true"
                class="flex items-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors text-sm font-medium">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                Import Historical Logbooks
            </button>
            @endif
        </div>

        {{-- Historical Logbook Import Modal --}}
        <div x-show="showHistoricalImport" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
            <div class="bg-white rounded-lg p-6 max-w-lg w-full shadow-xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-gray-800">Import Historical Logbooks</h3>
                    <button @click="showHistoricalImport = false; uploading = false" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- CSV Format Reference --}}
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4 text-xs text-blue-800">
                    <p class="font-semibold mb-1">Expected CSV columns:</p>
                    <p class="font-mono">date, eggs_collected, active_hens, mortality_count, feed_bags, feed_cost_per_bag, eggs_sold, price_per_unit, culled_count, cull_reason, notes</p>
                    <p class="mt-1"><strong>eggs_sold</strong> / <strong>price_per_unit</strong> here are a legacy, simplified path — a single blended quantity and price for the whole day. For detailed per-size sales (e.g. Large vs Medium vs discount grades), use the dedicated importer on the <a href="{{ route('sales.index') }}" class="underline font-semibold">Sales page</a> instead.</p>
                    <p class="mt-1">A daily total spans every sellable size plus loss grades — it was never really one size. Size-level detail belongs to <a href="{{ route('daily-entry.index') }}" class="underline font-semibold">Egg Grading Daily</a>, so this template no longer asks for egg_size/egg_weight.</p>
                </div>

                <form method="POST" action="{{ route('productions.import.historical') }}"
                      enctype="multipart/form-data"
                      @submit="uploading = true">
                    @csrf

                    <div class="border-2 border-dashed border-gray-300 rounded-lg p-6 text-center mb-4 hover:border-blue-400 transition-colors">
                        <svg class="w-10 h-10 text-gray-400 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <label class="cursor-pointer">
                            <span class="text-sm text-gray-600">Click to choose a CSV file</span>
                            <input type="file" name="csv_file" accept=".csv,.txt" required
                                   class="block mt-2 mx-auto text-sm text-gray-500 file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-sm file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100" />
                        </label>
                    </div>

                    <div class="flex items-center justify-between mb-4">
                        <a href="{{ route('productions.import.template') }}"
                           class="flex items-center gap-1 text-sm text-blue-600 hover:underline">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download CSV Template (5 sample rows)
                        </a>
                    </div>

                    <div class="text-xs text-gray-500 mb-4 space-y-1">
                        <p>• Each row can insert into up to 3 tables simultaneously.</p>
                        <p>• Rows with existing dates are skipped (no duplicates).</p>
                        <p>• <strong>eggs_sold</strong> and <strong>culled_count</strong> are optional — leave 0 or blank.</p>
                        <p>• <strong>eggs_sold</strong>/<strong>price_per_unit</strong> are a legacy, single-total-per-day path — prefer the <a href="{{ route('sales.index') }}" class="underline text-blue-600">Sales page's importer</a> when you need size-level detail.</p>
                    </div>

                    <div class="flex gap-2">
                        <button type="button" @click="showHistoricalImport = false; uploading = false"
                            class="flex-1 bg-gray-200 text-gray-700 py-2 rounded-lg hover:bg-gray-300 text-sm">
                            Cancel
                        </button>
                        <button type="submit" :disabled="uploading"
                            class="flex-1 bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700 text-sm font-medium disabled:opacity-60 flex items-center justify-center gap-2">
                            <svg x-show="uploading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span x-text="uploading ? 'Importing…' : 'Import Logbook'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Import Summary (shown after redirect) --}}
        @if(session('import_summary'))
            @php $s = session('import_summary'); @endphp
            <div class="mb-4 p-4 bg-green-50 border border-green-300 rounded-lg text-sm">
                <p class="font-bold text-green-800 mb-2">Historical Import Complete</p>
                <ul class="space-y-1 text-green-700">
                    <li>Production records: <strong>{{ $s['prod_imported'] }} imported</strong>, {{ $s['prod_skipped'] }} skipped (duplicates)</li>
                    <li>Sales records: <strong>{{ $s['sales_imported'] }} imported</strong>, {{ $s['sales_skipped'] }} skipped</li>
                    <li>Cull records: <strong>{{ $s['cull_imported'] }} imported</strong>, {{ $s['cull_skipped'] }} skipped</li>
                    @if($s['errors'] > 0)
                        <li class="text-orange-700">Rows with errors: <strong>{{ $s['errors'] }}</strong>
                            @if(session('import_error_token'))
                                &mdash; <a href="{{ route('productions.import.errors', session('import_error_token')) }}"
                                           class="underline font-semibold">Download error log</a>
                            @endif
                        </li>
                    @else
                        <li class="text-green-600">No errors detected.</li>
                    @endif
                </ul>
            </div>
        @endif

        {{-- S4: per-building records. Ended (culled) buildings stay listed so
             their history remains reachable. --}}
        <form method="GET" action="{{ route('productions.index') }}" class="flex flex-wrap items-end gap-3 mb-4">
            <div>
                <label for="building_id" class="block text-sm font-semibold text-gray-700 mb-1">Building</label>
                <select id="building_id" name="building_id" onchange="this.form.submit()" class="px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-[#4CAF50]">
                    <option value="">All buildings (farm-wide daily totals)</option>
                    @foreach($filterBuildings as $b)
                        <option value="{{ $b->id }}" @selected($selectedBuilding?->id === $b->id)>{{ $b->display_label }}{{ $b->isEnded() ? ' (culled ' . $b->ended_at->format('M d, Y') . ')' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <noscript><button type="submit" class="px-4 py-2 bg-gray-700 text-white rounded-lg text-sm">Filter</button></noscript>
            @if($selectedBuilding)
                <a href="{{ route('productions.index') }}" class="text-sm text-gray-600 hover:underline pb-2">Show all buildings</a>
            @endif
        </form>

        @if($selectedBuilding)
            <p class="text-sm text-gray-600 mb-3">
                Daily entries for <span class="font-semibold text-gray-800">{{ $selectedBuilding->display_label }}</span>.
                Edit opens that day in Daily Entry; deleting a row also updates that day's farm-wide total.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b">
                            <th class="text-left py-3 text-sm font-semibold text-gray-700">Date</th>
                            <th class="text-left py-3 text-sm font-semibold text-gray-700">Building</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Population</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Mortality</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Eggs House</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Prod Rate</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Feed (sacks)</th>
                            <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Entered by</th>
                            <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Status</th>
                            <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Approved by</th>
                            <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Approved at</th>
                            <th class="text-right py-3 text-sm font-semibold text-gray-700">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($buildingRows as $row)
                            <tr class="border-b last:border-0 hover:bg-gray-50">
                                <td class="py-3 text-sm">{{ $row->date->format('Y-m-d') }}</td>
                                <td class="py-3 text-sm">{{ $row->henBatch?->display_label ?? '—' }}</td>
                                <td class="text-right py-3 text-sm">{{ number_format($row->population) }}</td>
                                <td class="text-right py-3 text-sm">{{ $row->mortality }}</td>
                                <td class="text-right py-3 text-sm">{{ number_format($row->eggs_house) }}</td>
                                <td class="text-right py-3 text-sm font-semibold text-[#4CAF50]">{{ $row->prod_rate !== null ? number_format($row->prod_rate, 1) . '%' : '—' }}</td>
                                <td class="text-right py-3 text-sm">{{ $row->feed_bags !== null ? number_format($row->feed_bags, 2) : '—' }}</td>
                                <td class="py-3 pl-3 text-sm text-gray-600">{{ $row->user?->name ?? '—' }}</td>
                                <td class="py-3 pl-3 text-sm"><x-approval-status :status="$row->approval_status" :note="$row->review_note" /></td>
                                <td class="py-3 pl-3 text-sm text-gray-700">{{ $row->isApproved() ? ($row->approver?->name ?? '—') : '—' }}</td>
                                <td class="py-3 pl-3 text-sm text-gray-600 whitespace-nowrap">{{ $row->isApproved() && $row->approved_at ? $row->approved_at->copy()->setTimezone(\App\Support\ManilaDate::TZ)->format('M d, Y g:i A') : '—' }}</td>
                                <td class="text-right py-3 text-sm space-x-2 whitespace-nowrap">
                                    <x-past-record-guard :record="$row">
                                        <a href="{{ route('daily-entry.index', ['date' => $row->date->format('Y-m-d')]) }}" class="text-blue-600 hover:underline">Edit</a>
                                        <form method="POST" action="{{ route('productions.buildings.destroy', $row) }}" class="inline"
                                              onsubmit="return confirm('Delete {{ $row->henBatch?->display_label }}\'s entry for {{ $row->date->format('Y-m-d') }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                        </form>
                                    </x-past-record-guard>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="12" class="py-8 text-center text-gray-400 text-sm">No entries recorded for this building yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $buildingRows->links() }}</div>
        @else
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b">
                        <th class="text-left py-3 text-sm font-semibold text-gray-700">Date</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Eggs</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Active Hens</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Mortality</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Prod Rate</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Feed (sacks)</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Feed g/bird</th>
                        <th class="text-center py-3 text-sm font-semibold text-gray-700">THI</th>
                        <th class="text-left py-3 text-sm font-semibold text-gray-700">Notes</th>
                        <x-approval-headers />
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $thiBadgeColors = [
                            'green'  => 'bg-green-100 text-green-700',
                            'yellow' => 'bg-yellow-100 text-yellow-700',
                            'orange' => 'bg-orange-100 text-orange-700',
                            'red'    => 'bg-red-100 text-red-700',
                        ];
                    @endphp
                    @forelse($productions as $record)
                        @php
                            $weatherRow = $weatherByDate->get($record->date->format('Y-m-d'));
                            $thiBand    = $weatherRow ? \App\Models\WeatherDaily::band($weatherRow->thi) : null;
                        @endphp
                        @php $isLatest = $latest->has($record); @endphp
                        <tr @class(['border-b last:border-0', 'hover:bg-gray-50' => ! $isLatest, \App\Support\LatestEntry::ROW_CLASSES => $isLatest]) @if($isLatest) data-latest @endif>
                            <td class="py-3 text-sm">
                                {{ $record->date->format('Y-m-d') }}
                                @if($isLatest)<x-latest-entry.pill :latest="$latest" />@endif
                            </td>
                            <td class="text-right py-3 text-sm">{{ number_format($record->eggs_collected) }}</td>
                            <td class="text-right py-3 text-sm">{{ number_format($record->active_hens) }}</td>
                            <td class="text-right py-3 text-sm">{{ $record->mortality }}</td>
                            <td class="text-right py-3 text-sm font-semibold text-[#4CAF50]">{{ $record->production_rate }}%</td>
                            <td class="text-right py-3 text-sm">{{ $record->feed_bags !== null ? number_format($record->feed_bags, 2) : '—' }}</td>
                            <td class="text-right py-3 text-sm">{{ $record->feed_grams_per_bird !== null ? number_format($record->feed_grams_per_bird, 1) . 'g' : '—' }}</td>
                            <td class="text-center py-3 text-sm">
                                @if($thiBand)
                                    <span class="text-xs px-2 py-1 rounded-full font-semibold {{ $thiBadgeColors[$thiBand['color']] }}" title="{{ $thiBand['label'] }}">
                                        {{ number_format($weatherRow->thi, 1) }}
                                    </span>
                                @else
                                    <span class="text-xs text-gray-300">—</span>
                                @endif
                            </td>
                            <td class="py-3 text-sm text-gray-600">{{ $record->notes ?? '—' }}</td>
                            <x-approval-cells :record="$record" />
                            <td class="text-right py-3 text-sm space-x-2">
                                <x-past-record-guard :record="$record">
                                    <a href="{{ route('productions.edit', $record) }}" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('productions.destroy', $record) }}" class="inline" onsubmit="return confirm('Delete this record?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </x-past-record-guard>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="14" class="py-8 text-center text-gray-400 text-sm">No production records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="text-sm italic text-gray-500 mt-4">Active hen count syncs automatically with the Flock Records module.</p>
        <div class="mt-3">{{ $productions->links() }}</div>
        @endif
    </div> {{-- end x-data="{ showImport }" --}}
</div>

<x-latest-entry.scroll />

<script>
    const eggsInput = document.querySelector('[name="eggs_collected"]');
    const hensInput = document.querySelector('[name="active_hens"]');
    const rateEl    = document.getElementById('rateValue');

    function updateRate() {
        const eggs = parseFloat(eggsInput.value) || 0;
        const hens = parseFloat(hensInput.value) || 0;
        rateEl.textContent = hens > 0 ? ((eggs / hens) * 100).toFixed(1) + '%' : '0%';
    }

    eggsInput?.addEventListener('input', updateRate);
    hensInput?.addEventListener('input', updateRate);

    // ── PWA offline intercept ──────────────────────────────────────────
    const prodForm   = document.getElementById('productionStoreForm');
    const offlineMsg = document.createElement('div');
    offlineMsg.id    = 'prod-offline-msg';
    offlineMsg.className = 'hidden bg-orange-50 border-l-4 border-orange-400 px-4 py-3 rounded-lg text-sm text-orange-800 flex items-center gap-2';
    offlineMsg.innerHTML = '<svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg><span>Entry saved offline — will sync automatically when you reconnect.</span>';
    prodForm?.parentNode.insertBefore(offlineMsg, prodForm.nextSibling);

    prodForm?.addEventListener('submit', async function (e) {
        if (!navigator.onLine) {
            e.preventDefault();
            const fd   = new FormData(prodForm);
            const data = {};
            fd.forEach((v, k) => { data[k] = v; });
            if (window.saveOfflineEntry) await window.saveOfflineEntry('production', data);
            offlineMsg.classList.remove('hidden');
            setTimeout(() => offlineMsg.classList.add('hidden'), 6000);
        }
    });

    // Client-side sync when back online
    window.addEventListener('online', () => {
        if (window.syncOfflineEntries) window.syncOfflineEntries();
    });
</script>
</x-app-layout>
