@php
    $formatMoney = fn ($value) => $value === null ? 'Not ranked' : number_format((float) $value, 2);
    $formatRatio = fn ($value) => $value === null ? 'Not ranked' : number_format((float) $value, 2);
    $formatPercent = fn ($value) => $value === null ? 'Not ranked' : number_format((float) $value * 100, 2).'%';
    $selectedMetric = $rankings['metric'];
    $isPercentMetric = in_array($selectedMetric, ['gross_margin', 'operating_margin', 'net_margin'], true);
    $isRatioMetric = in_array($selectedMetric, ['current_ratio', 'debt_to_equity'], true);
    $formatSelected = function ($value) use ($formatMoney, $formatRatio, $formatPercent, $isPercentMetric, $isRatioMetric) {
        if ($isPercentMetric) {
            return $formatPercent($value);
        }

        if ($isRatioMetric) {
            return $formatRatio($value);
        }

        return $formatMoney($value);
    };
@endphp

<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Firm Rankings</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.analytics', [$course, $quarter])">Analytics Overview</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.decision-impact', [$course, $quarter])">Decision Impact Review</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.results', [$course, $quarter])">Back to quarter results</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters', $course)">Back to quarters</x-admin.button>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                    <div class="mt-1 text-sm text-gray-900">Q{{ $quarter->quarter_number }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter state</div>
                    <div class="mt-2"><x-admin.role-badge :role="$quarter->state->value" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Selected Metric</div>
                    <div class="mt-1 text-sm font-semibold text-gray-900">{{ $rankings['metric_label'] }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
            </div>
        </x-admin.card>

        @if(! $isClosed)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Firm rankings are not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">Rankings are based on persisted simulation results and do not rerun the engine.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="grid gap-6 p-6 lg:grid-cols-4">
                    <div class="lg:col-span-2">
                        <label for="ranking-metric" class="text-xs font-semibold uppercase tracking-wide text-gray-500">Metric selector</label>
                        <select id="ranking-metric" wire:model.live="metric" class="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach($rankings['supported_metrics'] as $metricKey => $metricLabel)
                                <option value="{{ $metricKey }}">{{ $metricLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Ranked Firms</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $rankings['summary']['ranked_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Missing Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $rankings['summary']['missing_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Invalid Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $rankings['summary']['invalid_count'] }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Ranking table</h2>
                    <p class="mt-1 text-sm text-gray-600">Complete firms are ranked by {{ $rankings['metric_label'] }} descending. Missing and invalid results are shown after ranked firms.</p>
                </div>

                @if(empty($rankings['rows']))
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No firms are configured for this course.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Rank</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Selected Metric Value</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Revenue</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Income</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Margin</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Cash</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Debt</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Links</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($rankings['rows'] as $row)
                                    <tr wire:key="faculty-firm-ranking-{{ $row['firm_id'] }}">
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['rank'] ?? '-' }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['firm_name'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['status'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatSelected($row['metric_value']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['net_revenue']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['net_income']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatPercent($row['operating_margin']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['cash']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['debt']) }}</td>
                                        <td class="min-w-64 px-4 py-4 text-sm">
                                            @if($row['links_available'])
                                                <div class="flex flex-wrap gap-x-3 gap-y-2">
                                                    <a href="{{ route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Financial Results</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Income Statement</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Balance Sheet</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Cash Flow</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.notes', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Notes</a>
                                                </div>
                                            @else
                                                <span class="text-gray-500">Not available</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>
        @endif
    </div>
</div>
