<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Firm Comparison</h1>
            </div>
            <div class="flex flex-wrap gap-3">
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $firmCount }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Engine results</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $engineResultCount }}</div>
                </div>
            </div>
        </x-admin.card>

        @if(! $isClosed)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Firm comparison is not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">This page only compares persisted engine results and does not run the engine.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Comparison metrics</h2>
                    <p class="mt-1 text-sm text-gray-600">Sorted by Net Income descending.</p>
                </div>

                @if(empty($comparisonRows))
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
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Gross Margin %</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Income</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Margin %</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Income</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Net Margin %</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Cash</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Debt</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Current Ratio</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Debt-to-Equity</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Operating Cash Flow</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Links</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($comparisonRows as $row)
                                    <tr wire:key="faculty-firm-comparison-{{ $row['firm']->id }}">
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['firm']->name }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $row['status'] }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['netRevenue'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['grossProfit'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['grossMargin'] * 100, 2) }}%</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['operatingIncome'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['operatingMargin'] * 100, 2) }}%</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['netIncome'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['netMargin'] * 100, 2) }}%</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['cash'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['debt'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['currentRatio'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['debtToEquity'], 2) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-right text-sm text-gray-700">{{ number_format($row['operatingCashFlow'], 2) }}</td>
                                        <td class="min-w-64 px-4 py-4 text-sm">
                                            @if($row['engineResult'])
                                                <div class="flex flex-wrap gap-x-3 gap-y-2">
                                                    <a href="{{ route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Financial Results</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Income Statement</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Balance Sheet</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Cash Flow</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.notes', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Notes</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.result', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Raw Detail</a>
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
