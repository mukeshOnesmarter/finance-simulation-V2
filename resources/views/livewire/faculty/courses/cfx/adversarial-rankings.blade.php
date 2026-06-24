<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / {{ $course->name }} / CFX</div>
                <h1 class="text-2xl font-semibold text-gray-900">Adversarial Rankings</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(! $isCfx)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Adversarial rankings unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">CFX adversarial rankings are available only for CFX courses.</p>
                </div>
            </x-admin.card>
        @elseif($rows->isEmpty())
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">No submitted bids are available.</h2>
                    <p class="mt-2 text-sm text-gray-600">Submitted acquisition bids will appear here after teams complete Adversarial Phase bidding.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">Faculty Scoring Review</h2>
                            <p class="mt-1 text-sm text-gray-600">Review submitted bids, ground truth values, scoring components, and composite ranking order.</p>
                        </div>
                        <div class="flex items-center gap-3">
                            @if($recalculated)
                                <span class="text-sm font-medium text-green-700">Scores recalculated</span>
                            @endif
                            <button
                                type="button"
                                wire:click="recalculateScores"
                                class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                            >
                                Recalculate Scores
                            </button>
                        </div>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Rank</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Bid</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Ground Truth</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Proximity</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Reasoning</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Composite</th>
                                <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Weights</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($rows as $index => $row)
                                @php
                                    $bid = $row['bid'];
                                    $score = $row['score'];
                                @endphp
                                <tr wire:key="ranking-{{ $bid->id }}">
                                    <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">#{{ $index + 1 }}</td>
                                    <td class="px-4 py-4 text-sm text-gray-700">
                                        <div class="font-semibold text-gray-900">{{ $bid->biddingFirm?->name ?? 'Unknown bidder' }}</div>
                                        <div>Target: {{ $bid->targetFirm?->name ?? 'No target selected' }}</div>
                                        <div>{{ $this->formatMoney($bid->bid_amount) }} / {{ $bid->financing_method ?? 'No financing method' }}</div>
                                        <div class="text-gray-500">{{ $bid->submitted_at?->format('Y-m-d H:i') ?? 'Not submitted' }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">
                                        @if($row['groundTruth'] === null)
                                            Ground truth not available
                                        @else
                                            {{ $this->formatMoney($row['groundTruthValue']) }}
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->proximity_score) }}</td>
                                    <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->reasoning_quality_score) }}</td>
                                    <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $this->formatScore($score?->composite_score) }}</td>
                                    <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">
                                        <div>Proximity {{ $this->formatWeight($score?->proximity_weight) }}</div>
                                        <div>Reasoning {{ $this->formatWeight($score?->reasoning_weight) }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.card>

            <p class="text-sm text-gray-600">Faculty review only. Rankings are not published to students from this page.</p>
        @endif
    </div>
</div>
