<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / {{ $course->name }} / CFX</div>
                <h1 class="text-2xl font-semibold text-gray-900">Ground Truth Adjustments</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(! $isCfx)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Ground truth unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">Ground truth adjustments are available only for CFX courses.</p>
                </div>
            </x-admin.card>
        @elseif($valuations->isEmpty())
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">No baseline valuations have been computed yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Run the CFX baseline valuation process before applying faculty adjustments.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Firm ground truth values</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">Firm</th>
                                <th class="px-6 py-3">Baseline</th>
                                <th class="px-6 py-3">Ground truth</th>
                                <th class="px-6 py-3">Adjustment</th>
                                <th class="px-6 py-3">Rationale</th>
                                <th class="px-6 py-3">Adjusted</th>
                                <th class="px-6 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($valuations as $valuation)
                                <tr wire:key="valuation-{{ $valuation->id }}" class="align-top">
                                    <td class="px-6 py-4">
                                        <div class="font-medium text-gray-900">{{ $valuation->targetFirm?->name ?? 'Unknown firm' }}</div>
                                        <div class="mt-1 text-xs text-gray-500">Firm {{ $valuation->targetFirm?->firm_number ?? '-' }}</div>
                                    </td>
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ $this->formatMoney($valuation->baseline_value) }}</td>
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ $this->formatMoney($valuation->adjusted_value ?? $valuation->baseline_value) }}</td>
                                    <td class="px-6 py-4">
                                        <input
                                            wire:model.defer="adjustmentAmounts.{{ $valuation->id }}"
                                            type="number"
                                            step="0.01"
                                            class="w-32 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            aria-label="Adjustment amount for {{ $valuation->targetFirm?->name }}"
                                        >
                                    </td>
                                    <td class="px-6 py-4">
                                        <textarea
                                            wire:model.defer="rationales.{{ $valuation->id }}"
                                            rows="3"
                                            class="w-72 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                            aria-label="Adjustment rationale for {{ $valuation->targetFirm?->name }}"
                                        ></textarea>
                                        @error("rationales.{$valuation->id}")
                                            <div class="mt-2 text-xs font-medium text-red-600">{{ $message }}</div>
                                        @enderror
                                        <div class="mt-2 text-xs text-gray-500">Current: {{ $valuation->faculty_adjustment_rationale ?? 'No adjustment' }}</div>
                                    </td>
                                    <td class="px-6 py-4 text-gray-600">
                                        <div>{{ $valuation->adjusted_at?->format('Y-m-d H:i') ?? 'Not adjusted' }}</div>
                                        <div class="mt-1 text-xs">{{ $valuation->adjustedBy?->name ?? 'No faculty recorded' }}</div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col gap-2">
                                            <button
                                                type="button"
                                                wire:click="saveAdjustment('{{ $valuation->id }}')"
                                                class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-3 py-2 text-xs font-semibold text-white shadow-sm hover:bg-indigo-500"
                                            >
                                                Save
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="clearAdjustment('{{ $valuation->id }}')"
                                                class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 shadow-sm hover:bg-gray-50"
                                            >
                                                No adjustment
                                            </button>
                                            @if($savedValuationId === $valuation->id)
                                                <div class="text-xs font-medium text-green-700">Saved</div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.card>
        @endif
    </div>
</div>
