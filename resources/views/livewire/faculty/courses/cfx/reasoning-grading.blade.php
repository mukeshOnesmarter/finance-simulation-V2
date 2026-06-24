<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / {{ $course->name }} / CFX</div>
                <h1 class="text-2xl font-semibold text-gray-900">Reasoning Grading</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(! $isCfx)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Reasoning grading unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">CFX reasoning grading is available only for CFX courses.</p>
                </div>
            </x-admin.card>
        @elseif($bids->isEmpty())
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">No submitted bids are available for grading.</h2>
                    <p class="mt-2 text-sm text-gray-600">Submitted acquisition bids will appear here after the final Adversarial Phase quarter.</p>
                </div>
            </x-admin.card>
        @else
            <div class="space-y-6">
                @foreach($bids as $bid)
                    <x-admin.card wire:key="bid-{{ $bid->id }}">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                <div>
                                    <h2 class="text-lg font-semibold text-gray-900">
                                        {{ $bid->biddingFirm?->name ?? 'Unknown bidder' }} -> {{ $bid->targetFirm?->name ?? 'No target selected' }}
                                    </h2>
                                    <div class="mt-1 text-sm text-gray-600">
                                        Bid {{ $this->formatMoney($bid->bid_amount) }} / {{ $bid->financing_method ?? 'No financing method' }} / {{ $bid->submitted_at?->format('Y-m-d H:i') ?? 'Not submitted' }}
                                    </div>
                                </div>
                                <div class="grid gap-2 text-sm text-gray-700 sm:grid-cols-2 lg:text-right">
                                    <div>
                                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Proximity score</div>
                                        <div class="font-semibold text-gray-900">{{ $this->formatScore($bid->score?->proximity_score) }}</div>
                                    </div>
                                    <div>
                                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Reasoning score</div>
                                        <div class="font-semibold text-gray-900">{{ $this->formatScore($bid->score?->reasoning_quality_score) }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-5 p-6">
                            @error("grades.{$bid->id}")
                                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">{{ $message }}</div>
                            @enderror

                            <div class="grid gap-4 lg:grid-cols-2">
                                @foreach($sections as $section => $label)
                                    <div class="rounded-md border border-gray-200 p-4">
                                        <div class="flex items-center justify-between gap-4">
                                            <h3 class="text-sm font-semibold text-gray-900">{{ $label }}</h3>
                                            <input
                                                wire:model.defer="grades.{{ $bid->id }}.{{ $section }}"
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                max="100"
                                                class="w-24 rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                aria-label="{{ $label }} grade for {{ $bid->biddingFirm?->name }}"
                                            >
                                        </div>
                                        <p class="mt-3 whitespace-pre-line text-sm text-gray-700">
                                            @switch($section)
                                                @case('weakness_signals')
                                                    {{ $bid->reasoning_weakness_signals ?: 'No response submitted.' }}
                                                    @break
                                                @case('hidden_value')
                                                    {{ $bid->reasoning_hidden_value ?: 'No response submitted.' }}
                                                    @break
                                                @case('accounting_elections')
                                                    {{ $bid->reasoning_accounting_elections ?: 'No response submitted.' }}
                                                    @break
                                                @case('valuation_method')
                                                    {{ $bid->reasoning_valuation_method ?: 'No response submitted.' }}
                                                    @break
                                            @endswitch
                                        </p>
                                    </div>
                                @endforeach
                            </div>

                            <div class="flex flex-col gap-3 border-t border-gray-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                                <div class="text-sm text-gray-600">
                                    <span>Graded {{ $bid->score?->graded_at?->format('Y-m-d H:i') ?? 'not yet' }}</span>
                                    <span class="mx-2 text-gray-300">/</span>
                                    <span>{{ $bid->score?->gradedBy?->name ?? 'No faculty recorded' }}</span>
                                </div>
                                <div class="flex items-center gap-3">
                                    @if($savedBidId === $bid->id)
                                        <span class="text-sm font-medium text-green-700">Saved</span>
                                    @endif
                                    <button
                                        type="button"
                                        wire:click="saveGrades('{{ $bid->id }}')"
                                        class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                                    >
                                        Save grades
                                    </button>
                                </div>
                            </div>
                        </div>
                    </x-admin.card>
                @endforeach
            </div>
        @endif
    </div>
</div>
