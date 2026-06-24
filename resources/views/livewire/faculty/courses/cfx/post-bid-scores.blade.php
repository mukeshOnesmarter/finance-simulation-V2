<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / {{ $course->name }} / CFX</div>
                <h1 class="text-2xl font-semibold text-gray-900">Post-Bid Scores</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(! $isCfx)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Post-Bid scoring unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">CFX Post-Bid scoring review is available only for CFX courses.</p>
                </div>
            </x-admin.card>
        @elseif($postBidQuarters->isEmpty())
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">No Post-Bid quarters are available.</h2>
                    <p class="mt-2 text-sm text-gray-600">Post-Bid scoring review will be available after the course has a Post-Bid quarter.</p>
                </div>
            </x-admin.card>
        @elseif(! $isSelectedPostBid)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Selected quarter unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">Choose a Post-Bid quarter to review CFX Post-Bid scores.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">Faculty Post-Bid Scoring Review</h2>
                            <p class="mt-1 text-sm text-gray-600">Review operational, capital structure, and composite scores by firm.</p>
                        </div>
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <label class="text-sm font-medium text-gray-700" for="post-bid-quarter">Quarter</label>
                            <select
                                id="post-bid-quarter"
                                wire:model.live="selectedQuarterId"
                                class="rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            >
                                @foreach($postBidQuarters as $quarter)
                                    <option value="{{ $quarter->id }}">Quarter {{ $quarter->quarter_number }}</option>
                                @endforeach
                            </select>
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

                @if(! $hasAnyScore)
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-gray-900">No Post-Bid scores have been calculated yet.</h3>
                        <p class="mt-2 text-sm text-gray-600">Use Recalculate Scores to score firms for the selected Post-Bid quarter.</p>
                    </div>
                @elseif($rows->isEmpty())
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-gray-900">No firms are available for this course.</h3>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Rank</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Operational</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Capital Structure</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Composite</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Operational Components</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Capital Components</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($rows as $index => $row)
                                    @php
                                        $firm = $row['firm'];
                                        $score = $row['score'];
                                    @endphp
                                    <tr wire:key="post-bid-score-{{ $firm->id }}">
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">#{{ $index + 1 }}</td>
                                        <td class="px-4 py-4 text-sm text-gray-700">
                                            <div class="font-semibold text-gray-900">{{ $firm->name }}</div>
                                            <div class="text-gray-500">Firm {{ $firm->firm_number }}</div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->operational_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->capital_structure_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $this->formatScore($score?->composite_score) }}</td>
                                        <td class="px-4 py-4 text-sm text-gray-700">
                                            <div>Net margin {{ $this->componentScore($score, 'operational_components', 'net_margin_score') }}</div>
                                            <div>Revenue growth {{ $this->componentScore($score, 'operational_components', 'revenue_growth_score') }}</div>
                                            <div>Current ratio {{ $this->componentScore($score, 'operational_components', 'current_ratio_score') }}</div>
                                            <div>Cash stability {{ $this->componentScore($score, 'operational_components', 'cash_stability_score') }}</div>
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-700">
                                            <div>Current ratio {{ $this->componentScore($score, 'components', 'current_ratio_score') }}</div>
                                            <div>Debt-to-equity {{ $this->componentScore($score, 'components', 'debt_to_equity_score') }}</div>
                                            <div>Interest coverage {{ $this->componentScore($score, 'components', 'interest_coverage_score') }}</div>
                                            <div>Cash coverage {{ $this->componentScore($score, 'components', 'cash_coverage_score') }}</div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>

            <p class="text-sm text-gray-600">Faculty review only. Post-Bid scores are not published to students from this page.</p>
        @endif
    </div>
</div>
