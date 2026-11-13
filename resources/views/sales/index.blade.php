<x-app-layout>
<div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">Egg Sales Entry</h1>

    {{-- Hard block error --}}
    @if(session('success'))
        <div class="bg-green-50 border-l-4 border-green-500 px-4 py-3 rounded-lg text-sm text-green-800">{{ session('success') }}</div>
    @endif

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

        <form method="POST" action="{{ route('sales.store') }}" class="space-y-4" id="salesForm">
            @csrf
            <x-sold-gt-produced-confirm />

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Date</label>
                    <input type="date" name="date" id="saleDate" value="{{ \App\Support\ManilaDate::todayString() }}" min="{{ \App\Support\ManilaDate::todayString() }}" max="{{ \App\Support\ManilaDate::todayString() }}" readonly title="Entries can only be recorded for today"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    @error('date')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                    <p class="text-xs text-gray-500 mt-1" id="producedHint"></p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Egg Size</label>
                    <select name="egg_size" id="eggSize" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]">
                        @foreach(['Peewee','Small','Medium','Large','XL','Jumbo','No Value','No Weight','Dirty','Broken','Waste'] as $size)
                            <option value="{{ $size }}" {{ old('egg_size', 'Large') === $size ? 'selected' : '' }}>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Quantity Sold</label>
                    <input type="number" name="quantity" id="quantity" value="{{ old('quantity') }}" placeholder="0" min="1"
                        class="w-full px-3 py-2 border {{ $errors->has('quantity') ? 'border-red-400' : 'border-gray-300' }} rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    @error('quantity')<p class="text-red-500 text-sm mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Price per Unit (₱)</label>
                    <input type="number" name="price_per_unit" id="pricePerUnit" value="{{ old('price_per_unit', number_format($eggPrices[old('egg_size', 'Large')] ?? 0, 2, '.', '')) }}" step="0.01" min="0" placeholder="0.00"
                        data-prices='@json($eggPrices)'
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]" required />
                    <p class="text-xs text-gray-500 mt-1">Filled from the set price for this size; change it for a special price.</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Total Amount (₱)</label>
                    <input type="text" id="totalAmount" value="₱0.00" readonly
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-700 font-semibold" />
                </div>

                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Remaining Eggs</label>
                    <input type="text" id="remainingEggs" value="—" readonly
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 font-semibold text-gray-700" />
                    <p class="text-xs text-gray-500 mt-1">Produced − Sold</p>
                </div>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Notes</label>
                <textarea name="notes" rows="3" placeholder="Enter any notes..."
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-[#4CAF50]">{{ old('notes') }}</textarea>
            </div>

            <div class="flex items-center justify-between">
                <div class="bg-gray-50 px-4 py-2 rounded-lg">
                    <span class="text-sm text-gray-700">Sales Rate: </span>
                    <span class="text-lg font-bold text-[#4CAF50]" id="salesRate">0.0%</span>
                    <span class="text-xs text-gray-500 ml-2">(Qty Sold ÷ Eggs Produced × 100)</span>
                </div>
                <button type="submit" class="bg-[#4CAF50] text-white px-6 py-2 rounded-lg hover:bg-green-600 transition-colors font-medium">{{ session('sold_gt_produced') ? 'Save anyway' : 'Save' }}</button>
            </div>
        </form>
    </div>

    {{-- Sales History --}}
    <div class="bg-white rounded-lg shadow-md p-6"
         x-data="{
             showImport: false,
             showSummary: {{ session('import_summary') ? 'true' : 'false' }},
             uploading: false
         }">

        {{-- Import Modal --}}
        <div x-show="showImport" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
            <div class="bg-white rounded-lg p-6 max-w-lg w-full shadow-xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-gray-800">Import Sales History</h3>
                    <button @click="showImport = false; uploading = false" class="text-gray-400 hover:text-gray-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="bg-blue-50 border border-blue-200 rounded-lg p-3 mb-4 text-xs text-blue-800">
                    <p class="font-semibold mb-1">Expected CSV columns:</p>
                    <p class="font-mono">date, egg_size, quantity_sold, price_per_unit, notes</p>
                    <p class="mt-1">Valid egg sizes: Peewee, Small, Medium, Large, XL, Jumbo, No Value, No Weight, Dirty, Broken, Waste</p>
                </div>

                <form method="POST" action="{{ route('sales.import') }}"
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
                        <a href="{{ route('sales.import.template') }}"
                           class="flex items-center gap-1 text-sm text-blue-600 hover:underline">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download CSV Template (5 sample rows)
                        </a>
                    </div>

                    <div class="text-xs text-gray-500 mb-4 space-y-1">
                        <p>• Rows where date + egg_size already exists are skipped.</p>
                        <p>• Rows where quantity_sold exceeds eggs produced that day are rejected.</p>
                        <p>• <code class="bg-gray-100 px-1 rounded">total_amount</code> is auto-computed from quantity × price.</p>
                    </div>

                    <div class="flex gap-2">
                        <button type="button" @click="showImport = false; uploading = false"
                            class="flex-1 bg-gray-200 text-gray-700 py-2 rounded-lg hover:bg-gray-300 text-sm">
                            Cancel
                        </button>
                        <button type="submit" :disabled="uploading"
                            class="flex-1 bg-blue-600 text-white py-2 rounded-lg hover:bg-blue-700 text-sm font-medium disabled:opacity-60 flex items-center justify-center gap-2">
                            <svg x-show="uploading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span x-text="uploading ? 'Importing…' : 'Import CSV'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Summary Modal (auto-opens after import redirect) --}}
        <div x-show="showSummary" x-cloak class="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
            <div class="bg-white rounded-lg p-6 max-w-sm w-full shadow-xl">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="text-lg font-bold text-gray-800">Import Complete</h3>
                </div>

                @if(session('import_summary'))
                    @php $s = session('import_summary'); @endphp
                    <ul class="space-y-2 text-sm mb-4">
                        <li class="flex items-center gap-2">
                            <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                            <span><strong class="text-green-700">{{ $s['imported'] }} record{{ $s['imported'] !== 1 ? 's' : '' }}</strong> imported successfully</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <span class="w-2 h-2 bg-yellow-500 rounded-full"></span>
                            <span><strong class="text-yellow-700">{{ $s['skipped'] }} record{{ $s['skipped'] !== 1 ? 's' : '' }}</strong> skipped (duplicates)</span>
                        </li>
                        <li class="flex items-center gap-2">
                            <span class="w-2 h-2 {{ $s['failed'] > 0 ? 'bg-red-500' : 'bg-gray-300' }} rounded-full"></span>
                            <span class="{{ $s['failed'] > 0 ? 'text-red-700' : 'text-gray-500' }}">
                                <strong>{{ $s['failed'] }} record{{ $s['failed'] !== 1 ? 's' : '' }}</strong> failed (validation errors)
                            </span>
                        </li>
                    </ul>

                    @if(session('import_error_token'))
                        <a href="{{ route('sales.import.errors', session('import_error_token')) }}"
                           class="flex items-center gap-1 text-sm text-red-600 hover:underline mb-4">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            Download error log ({{ $s['failed'] }} row{{ $s['failed'] !== 1 ? 's' : '' }})
                        </a>
                    @endif
                @endif

                <button @click="showSummary = false"
                    class="w-full bg-[#4CAF50] text-white py-2 rounded-lg hover:bg-green-600 text-sm font-medium">
                    Done
                </button>
            </div>
        </div>

        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div class="flex items-center gap-3 flex-wrap">
                <h2 class="text-lg font-bold text-gray-800">Sales History</h2>
                <x-latest-entry.legend :latest="$latest" />
            </div>
            @if(auth()->user()->canManageRecords())
            <button @click="showImport = true"
                class="flex items-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors text-sm font-medium">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                Import Sales History
            </button>
            @endif
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead>
                    <tr class="border-b">
                        <th class="text-left py-3 text-sm font-semibold text-gray-700">Date</th>
                        <th class="text-left py-3 text-sm font-semibold text-gray-700">Size</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Qty Sold</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Price/Unit</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Total</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Sales Rate</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Remaining</th>
                        <th class="text-left py-3 pl-4 text-sm font-semibold text-gray-700">Notes</th>
                        <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Entered by</th>
                        <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Status</th>
                        <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Approved by</th>
                        <th class="text-left py-3 pl-3 text-sm font-semibold text-gray-700">Approved at</th>
                        <th class="text-right py-3 text-sm font-semibold text-gray-700">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sales as $sale)
                        @php $isLatest = $latest->has($sale); @endphp
                        <tr @class(['border-b last:border-0', 'hover:bg-gray-50' => ! $isLatest, \App\Support\LatestEntry::ROW_CLASSES => $isLatest]) @if($isLatest) data-latest @endif>
                            <td class="py-3 text-sm">
                                {{ $sale->date->format('Y-m-d') }}
                                @if($isLatest)<x-latest-entry.pill :latest="$latest" />@endif
                            </td>
                            <td class="py-3 text-sm">{{ $sale->egg_size }}</td>
                            <td class="text-right py-3 text-sm">{{ number_format($sale->quantity) }}</td>
                            <td class="text-right py-3 text-sm">₱{{ number_format($sale->price_per_unit, 2) }}</td>
                            <td class="text-right py-3 text-sm font-semibold text-[#4CAF50]">₱{{ number_format($sale->total_amount, 2) }}</td>
                            @php
                                $dateKey = $sale->date->format('Y-m-d');
                                $produced = $producedBySizeAndDate["{$dateKey}|{$sale->egg_size}"] ?? null;
                                $salesRate = $produced > 0 ? round(($sale->quantity / $produced) * 100, 1) : null;
                                $remaining = $produced !== null ? $produced - $sale->quantity : null;
                            @endphp
                            <td class="text-right py-3 text-sm font-semibold text-[#4CAF50]">{{ $salesRate !== null ? $salesRate . '%' : '—' }}</td>
                            <td class="text-right py-3 text-sm text-gray-600">{{ $remaining !== null ? number_format($remaining) : '—' }}</td>
                            <td class="py-3 pl-4 text-sm text-gray-600">{{ $sale->notes ?? '—' }}</td>
                            <td class="py-3 pl-3 text-sm text-gray-700">{{ $sale->enteredBy?->name ?? '—' }}</td>
                            <td class="py-3 pl-3 text-sm">
                                <x-approval-status :status="$sale->approval_status" :note="$sale->review_note" />
                                @if($soldFlags->has($sale->id))<div class="mt-1"><x-audit-flag :log="$soldFlags->get($sale->id)" /></div>@endif
                            </td>
                            <td class="py-3 pl-3 text-sm text-gray-700">{{ $sale->isApproved() ? ($sale->approver?->name ?? '—') : '—' }}</td>
                            <td class="py-3 pl-3 text-sm text-gray-600 whitespace-nowrap">{{ $sale->isApproved() && $sale->approved_at ? $sale->approved_at->copy()->setTimezone(\App\Support\ManilaDate::TZ)->format('M d, Y g:i A') : '—' }}</td>
                            <td class="text-right py-3 text-sm space-x-2">
                                <x-past-record-guard :record="$sale">
                                    <a href="{{ route('sales.edit', $sale) }}" class="text-blue-600 hover:underline">Edit</a>
                                    <form method="POST" action="{{ route('sales.destroy', $sale) }}" class="inline" onsubmit="return confirm('Delete this sale?')">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:underline">Delete</button>
                                    </form>
                                </x-past-record-guard>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="py-8 text-center text-gray-400 text-sm">No sales records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $sales->links() }}</div>
    </div> {{-- end x-data (Sales History card) --}}
</div>

<x-latest-entry.scroll />

<script>
    // ── PWA offline intercept ──────────────────────────────────────────
    const salesForm    = document.getElementById('salesForm');
    const salesOffMsg  = document.createElement('div');
    salesOffMsg.id     = 'sales-offline-msg';
    salesOffMsg.className = 'hidden bg-orange-50 border-l-4 border-orange-400 px-4 py-3 rounded-lg text-sm text-orange-800 flex items-center gap-2';
    salesOffMsg.innerHTML = '<svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg><span>Sale saved offline — will sync automatically when you reconnect.</span>';
    salesForm?.parentNode.insertBefore(salesOffMsg, salesForm.nextSibling);

    salesForm?.addEventListener('submit', async function (e) {
        if (!navigator.onLine) {
            e.preventDefault();
            const fd   = new FormData(salesForm);
            const data = {};
            fd.forEach((v, k) => { data[k] = v; });
            if (window.saveOfflineEntry) await window.saveOfflineEntry('sales', data);
            salesOffMsg.classList.remove('hidden');
            setTimeout(() => salesOffMsg.classList.add('hidden'), 6000);
        }
    });

    window.addEventListener('online', () => {
        if (window.syncOfflineEntries) window.syncOfflineEntries();
    });

    const qtyInput     = document.getElementById('quantity');
    const priceInput   = document.getElementById('pricePerUnit');
    const totalEl      = document.getElementById('totalAmount');
    const remainingEl  = document.getElementById('remainingEggs');
    const rateEl       = document.getElementById('salesRate');
    let produced       = null;

    function recalc() {
        const qty   = parseFloat(qtyInput.value)   || 0;
        const price = parseFloat(priceInput.value) || 0;
        totalEl.value = '₱' + (qty * price).toFixed(2);

        if (produced !== null) {
            const rem = produced - qty;
            remainingEl.value = rem;
            remainingEl.className = remainingEl.className.replace(/text-(red|gray)-\d+/g, '');
            remainingEl.classList.add(rem < 0 ? 'text-red-600' : 'text-gray-700');
            rateEl.textContent = produced > 0 ? ((qty / produced) * 100).toFixed(1) + '%' : '0.0%';
        } else {
            remainingEl.value = '—';
            rateEl.textContent = '0.0%';
        }
    }

    qtyInput?.addEventListener('input', recalc);
    priceInput?.addEventListener('input', recalc);

    // S13: picking a size fills in its set price (Settings); still editable
    // afterwards for a special price.
    const eggPrices = JSON.parse(priceInput?.dataset.prices || '{}');
    document.getElementById('eggSize')?.addEventListener('change', e => {
        const price = eggPrices[e.target.value];
        if (price !== undefined) {
            priceInput.value = Number(price).toFixed(2);
            recalc();
        }
    });
    recalc();
</script>
</x-app-layout>
