<x-app-layout>
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-800">Pending Approvals</h1>
        <p class="text-sm text-gray-500 mt-1">Everything staff record: daily building entries, egg grading, farm production, sales, utility expenses and culls. Nothing here counts in totals, reports, alerts or forecasts until approved. Rejecting needs a note; the staff member sees it and can correct and resubmit.</p>
    </div>

    @if(session('success'))
        <div class="bg-green-50 border-l-4 border-green-500 px-4 py-3 rounded-lg text-sm text-green-800">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="bg-red-50 border-l-4 border-red-500 px-4 py-3 rounded-lg text-sm text-red-800">{{ $errors->first() }}</div>
    @endif

    @php
        $manila = fn ($t) => $t?->copy()->setTimezone(\App\Support\ManilaDate::TZ)->format('M d, Y g:i A') ?? '—';
        $filtered = $date || $userId;
    @endphp

    {{-- Filter by date / person; "Approve all" acts on exactly what is shown. --}}
    <div class="bg-white rounded-lg shadow-md p-4">
        <form method="GET" action="{{ route('approvals.index') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label for="filter_date" class="block text-xs font-semibold text-gray-600 mb-1">Date</label>
                <input type="date" id="filter_date" name="date" value="{{ $date }}" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </div>
            <div>
                <label for="filter_user" class="block text-xs font-semibold text-gray-600 mb-1">Entered by</label>
                <select id="filter_user" name="user_id" class="px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="">Everyone</option>
                    @foreach($users as $u)
                        <option value="{{ $u->id }}" @selected($userId === $u->id)>{{ $u->name }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="px-4 py-2 rounded-lg bg-gray-800 text-white text-sm font-semibold hover:bg-gray-700">Show</button>
            @if($filtered)
                <a href="{{ route('approvals.index') }}" class="text-sm text-gray-500 hover:underline py-2">Clear</a>
            @endif

            <div class="ml-auto">
                @if($filtered && $items->isNotEmpty())
                    <button type="submit" form="approve-all-form"
                            onclick="return confirm('Approve all {{ $items->count() }} entries shown?')"
                            class="px-4 py-2 rounded-lg bg-[#4CAF50] text-white text-sm font-semibold hover:bg-green-600">Approve all {{ $items->count() }} shown</button>
                @else
                    <span class="text-xs text-gray-400">Use the date headers below to approve an entire day, or filter by person above.</span>
                @endif
            </div>
        </form>
        <form id="approve-all-form" method="POST" action="{{ route('approvals.approve-all') }}" class="hidden">
            @csrf @method('PATCH')
            <input type="hidden" name="date" value="{{ $date }}">
            <input type="hidden" name="user_id" value="{{ $userId }}">
        </form>
    </div>

    <div class="bg-white rounded-lg shadow-md p-6 space-y-6">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <h2 class="text-lg font-bold text-gray-800">Waiting for review ({{ $items->count() }})</h2>
            @if($dateGroups->isNotEmpty())
                <span class="text-xs text-gray-500">{{ $dateGroups->count() }} {{ \Illuminate\Support\Str::plural('date', $dateGroups->count()) }} pending</span>
            @endif
        </div>

        @forelse($dateGroups as $dateGroup)
            <div class="border border-gray-200 rounded-lg overflow-hidden" data-approval-date="{{ $dateGroup['date'] }}">
                <div class="bg-gray-50 border-b border-gray-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="font-bold text-gray-800">{{ $dateGroup['date_label'] }}</span>
                        <span class="text-xs font-mono text-gray-500">{{ $dateGroup['date'] }}</span>
                        <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-orange-100 text-orange-800">
                            {{ $dateGroup['pending_count'] }} {{ \Illuminate\Support\Str::plural('entry', $dateGroup['pending_count']) }}
                        </span>
                    </div>

                    <form method="POST" action="{{ route('approvals.approve-all') }}"
                          onsubmit="return confirm('Approve all {{ $dateGroup['pending_count'] }} pending {{ \Illuminate\Support\Str::plural('entry', $dateGroup['pending_count']) }} for {{ $dateGroup['date'] }}?')">
                        @csrf @method('PATCH')
                        <input type="hidden" name="date" value="{{ $dateGroup['date'] }}">
                        @if($userId)
                            <input type="hidden" name="user_id" value="{{ $userId }}">
                        @endif
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#4CAF50] text-white text-xs font-semibold hover:bg-green-600 transition-colors">
                            Approve all for this date
                        </button>
                    </form>
                </div>

                <div class="overflow-x-auto px-4">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b">
                                <th class="text-left py-2 font-semibold text-gray-700">Type</th>
                                <th class="text-left py-2 font-semibold text-gray-700">Date</th>
                                <th class="text-left py-2 font-semibold text-gray-700">Building</th>
                                <th class="text-left py-2 font-semibold text-gray-700">Values</th>
                                <th class="text-left py-2 pl-4 font-semibold text-gray-700">Entered by</th>
                                <th class="text-left py-2 font-semibold text-gray-700">Entered at</th>
                                <th class="text-right py-2 font-semibold text-gray-700">Review</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($dateGroup['rows'] as $row)
                                @if($row['grouped'])
                                    <tr class="border-b last:border-0 align-top" data-approval-type="grading">
                                        <td class="py-3 font-medium text-gray-800">
                                            {{ $row['label'] }}
                                            <div class="text-xs font-normal text-gray-500">{{ $row['size_count'] }} {{ \Illuminate\Support\Str::plural('size', $row['size_count']) }}</div>
                                        </td>
                                        <td class="py-3 whitespace-nowrap">{{ $row['date'] }}</td>
                                        <td class="py-3">Farm-wide</td>
                                        <td class="py-3 text-gray-700" x-data="{ openSizes: false }">
                                            <div class="font-semibold text-gray-800">
                                                Egg Grading — {{ $row['size_count'] }} {{ \Illuminate\Support\Str::plural('size', $row['size_count']) }}, {{ number_format($row['total_pcs']) }} total pcs
                                            </div>
                                            <div class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                                                @foreach($row['records'] as $gRecord)
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded bg-gray-100 text-gray-700">
                                                        {{ $gRecord->category }}: {{ number_format($gRecord->total_pcs) }} pcs
                                                    </span>
                                                @endforeach
                                            </div>
                                            @if($row['size_count'] > 1)
                                                <button type="button" @click="openSizes = !openSizes" class="mt-2 text-xs text-blue-600 hover:underline">
                                                    <span x-text="openSizes ? 'Hide individual sizes' : 'Review individual sizes'"></span>
                                                </button>
                                                <div x-show="openSizes" x-cloak class="mt-2 border border-gray-200 rounded-md divide-y divide-gray-100 bg-gray-50">
                                                    @foreach($row['records'] as $gRecord)
                                                        <div class="px-2.5 py-2 flex items-center justify-between gap-3 text-xs">
                                                            <span class="font-medium text-gray-700">{{ \App\Support\ApprovalQueue::summary($gRecord) }}</span>
                                                            <x-approval-actions type="grading" :record="$gRecord" />
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td class="py-3 pl-4">{{ $row['entrant']?->name ?? '—' }}</td>
                                        <td class="py-3 text-gray-600 whitespace-nowrap">{{ $manila($row['updated_at']) }}</td>
                                        <td class="py-3">
                                            <div class="flex flex-col items-end gap-2" x-data="{ rejecting: false }">
                                                <div class="flex gap-2" x-show="!rejecting">
                                                    <form method="POST" action="{{ route('approvals.grading-batch.approve') }}">
                                                        @csrf @method('PATCH')
                                                        <input type="hidden" name="date" value="{{ $row['date'] }}">
                                                        <input type="hidden" name="entered_by" value="{{ $row['entered_by'] }}">
                                                        <button type="submit" class="px-3 py-1 rounded bg-[#4CAF50] text-white text-xs font-semibold hover:bg-green-600">Approve</button>
                                                    </form>
                                                    <button type="button" @click="rejecting = true" class="px-3 py-1 rounded border border-red-300 text-red-700 text-xs font-semibold hover:bg-red-50">Reject…</button>
                                                </div>
                                                <form method="POST" action="{{ route('approvals.grading-batch.reject') }}" x-show="rejecting" x-cloak class="flex flex-col items-end gap-1 w-64">
                                                    @csrf @method('PATCH')
                                                    <input type="hidden" name="date" value="{{ $row['date'] }}">
                                                    <input type="hidden" name="entered_by" value="{{ $row['entered_by'] }}">
                                                    <textarea name="review_note" rows="2" required placeholder="What needs fixing?" class="w-full px-2 py-1 border border-gray-300 rounded text-xs"></textarea>
                                                    <div class="flex gap-2">
                                                        <button type="button" @click="rejecting = false" class="text-xs text-gray-500 hover:underline">Cancel</button>
                                                        <button type="submit" class="px-3 py-1 rounded bg-red-600 text-white text-xs font-semibold hover:bg-red-700">Reject</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @else
                                    @php $record = $row['record']; @endphp
                                    <tr class="border-b last:border-0 align-top" data-approval-type="{{ $row['type'] }}">
                                        <td class="py-3 font-medium text-gray-800">{{ $row['label'] }}</td>
                                        <td class="py-3 whitespace-nowrap">{{ $record->date->format('Y-m-d') }}</td>
                                        <td class="py-3">{{ \App\Support\ApprovalQueue::building($record) }}</td>
                                        <td class="py-3 text-gray-700">{{ \App\Support\ApprovalQueue::summary($record) }}</td>
                                        <td class="py-3 pl-4">{{ \App\Support\ApprovalQueue::entrant($record)?->name ?? '—' }}</td>
                                        <td class="py-3 text-gray-600 whitespace-nowrap">{{ $manila($record->updated_at) }}</td>
                                        <td class="py-3"><x-approval-actions :type="$row['type']" :record="$record" /></td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class="py-6 text-center text-gray-400 text-sm">Nothing waiting{{ $filtered ? ' for this filter' : '' }}.</div>
        @endforelse
    </div>
</div>
</x-app-layout>
