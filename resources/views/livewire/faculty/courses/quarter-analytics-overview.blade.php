@php
    $formatMoney = fn ($value) => number_format((float) $value, 2);
    $formatRatio = fn ($value) => number_format((float) $value, 2);
    $formatPercent = fn ($value) => number_format((float) $value * 100, 2).'%';
    $top = fn (array $item, callable $formatter) => $item['firm_name'] ?? null
        ? $item['firm_name'].' - '.$formatter($item['value'])
        : 'Not available';
@endphp

<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Analytics Overview</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                @if($quarter->state === \App\Enums\CourseQuarterState::CLOSED)
                    <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firm-rankings', [$course, $quarter])">Firm Rankings</x-admin.button>
                    <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.decision-impact', [$course, $quarter])">Decision Impact Review</x-admin.button>
                @endif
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->scenario?->name ?? 'Not assigned' }}</div>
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
                    <h2 class="text-lg font-semibold text-gray-900">Analytics are not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">Analytics are based on persisted simulation results and do not rerun the engine.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $analytics['summary']['firm_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Complete Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $analytics['summary']['complete_result_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Missing Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $analytics['summary']['missing_result_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Invalid Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $analytics['summary']['invalid_result_count'] }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Top performers</h2>
                    <p class="mt-1 text-sm text-gray-600">Top performer cards use complete persisted result rows.</p>
                </div>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Top Net Income</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $top($analytics['top_performers']['top_net_income'], $formatMoney) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Top Net Revenue</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $top($analytics['top_performers']['top_net_revenue'], $formatMoney) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Top Cash</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $top($analytics['top_performers']['top_cash'], $formatMoney) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Top Operating Margin</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $top($analytics['top_performers']['top_operating_margin'], $formatPercent) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Highest Debt</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $top($analytics['top_performers']['highest_debt'], $formatMoney) }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Aggregate metrics</h2>
                </div>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-6">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Net Revenue</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatMoney($analytics['aggregates']['total_net_revenue']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Net Income</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatMoney($analytics['aggregates']['total_net_income']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Cash</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatMoney($analytics['aggregates']['total_cash']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Debt</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatMoney($analytics['aggregates']['total_debt']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Avg Net Margin</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatPercent($analytics['aggregates']['average_net_margin']) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Avg Operating Margin</div>
                        <div class="mt-1 text-sm font-semibold text-gray-900">{{ $formatPercent($analytics['aggregates']['average_operating_margin']) }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Firm analytics</h2>
                    <p class="mt-1 text-sm text-gray-600">Sorted by Net Income descending. Analytics are based on persisted simulation results and do not rerun the engine.</p>
                </div>

                @if(empty($analytics['firm_rows']))
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No firms are configured for this course.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Revenue</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Gross Profit</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Income</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Income</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Gross Margin</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Margin</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Margin</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Cash</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Debt</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Current Ratio</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Debt-to-Equity</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Cash Flow</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Links</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($analytics['firm_rows'] as $row)
                                    <tr wire:key="faculty-analytics-firm-{{ $row['firm_id'] }}">
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['firm_name'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['status'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['net_revenue']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['gross_profit']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['operating_income']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['net_income']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatPercent($row['gross_margin']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatPercent($row['operating_margin']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatPercent($row['net_margin']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['cash']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['debt']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatRatio($row['current_ratio']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatRatio($row['debt_to_equity']) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ $formatMoney($row['operating_cash_flow']) }}</td>
                                        <td class="min-w-64 px-4 py-4 text-sm">
                                            @if($row['links_available'])
                                                <div class="flex flex-wrap gap-x-3 gap-y-2">
                                                    <a href="{{ route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Financial Results</a>
                                                    <a href="{{ route('faculty.courses.quarters.firm-comparison', [$course, $quarter]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Firm Comparison</a>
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
