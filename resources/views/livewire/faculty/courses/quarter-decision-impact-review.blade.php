@php
    $formatMoney = fn ($value) => number_format((float) $value, 2);
    $formatNumber = fn ($value) => $value === null ? 'Not stored' : number_format((float) $value, 2);
    $formatValue = fn ($value) => $value === null || $value === '' ? 'Not stored' : (string) $value;
    $formatPercentDecision = fn ($value) => $value === null ? 'Not stored' : number_format((float) $value * 100, 2).'%';
@endphp

<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Decision Impact Review</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.analytics', [$course, $quarter])">Analytics Overview</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firm-rankings', [$course, $quarter])">Firm Rankings</x-admin.button>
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
                    <h2 class="text-lg font-semibold text-gray-900">Decision impact review is not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">Decision impact review uses persisted decisions and simulation results. It does not rerun the engine.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $impact['summary']['firm_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $impact['summary']['result_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Stored Decisions</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $impact['summary']['decision_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Missing Results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $impact['summary']['missing_result_count'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Missing Decisions</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $impact['summary']['missing_decision_count'] }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Rule-based teaching prompts</h2>
                    <p class="mt-1 text-sm text-gray-600">Decision impact observations are rule-based teaching prompts, not AI-generated analysis or statistical causality.</p>
                </div>
            </x-admin.card>

            @if(empty($impact['firm_rows']))
                <x-admin.card>
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No firms are configured for this course.</div>
                </x-admin.card>
            @else
                <div class="space-y-6">
                    @foreach($impact['firm_rows'] as $row)
                        <x-admin.card>
                            <div class="border-b border-gray-200 px-6 py-4">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <h2 class="text-lg font-semibold text-gray-900">{{ $row['firm_name'] }}</h2>
                                        <p class="mt-1 text-sm text-gray-600">{{ $row['status'] }} / {{ $row['decision_status'] }}</p>
                                    </div>
                                    @if($row['links_available'])
                                        <div class="flex flex-wrap gap-x-3 gap-y-2 text-sm">
                                            <a href="{{ route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $row['firm_id']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Financial Results</a>
                                            <a href="{{ route('faculty.courses.quarters.firm-rankings', [$course, $quarter]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Firm Rankings</a>
                                            <a href="{{ route('faculty.courses.quarters.analytics', [$course, $quarter]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Analytics Overview</a>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="grid gap-6 p-6 lg:grid-cols-3">
                                <div>
                                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Decision summary</h3>
                                    <dl class="mt-3 space-y-2 text-sm">
                                        <div><dt class="font-semibold text-gray-700">Average Price</dt><dd class="text-gray-900">{{ $formatNumber($row['core_decisions']['pricing']['average_price']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">P1 R1 Price</dt><dd class="text-gray-900">{{ $formatNumber($row['core_decisions']['pricing']['price_p1_r1']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">P1 Production</dt><dd class="text-gray-900">{{ $formatNumber($row['core_decisions']['production']['p1_production']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">P2 Production</dt><dd class="text-gray-900">{{ $formatNumber($row['core_decisions']['production']['p2_production']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Postponed</dt><dd class="text-gray-900">{{ $formatValue($row['core_decisions']['production']['postponed_flag']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Primary Supplier</dt><dd class="text-gray-900">{{ $formatValue($row['core_decisions']['sourcing']['primary_supplier']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Inspection</dt><dd class="text-gray-900">{{ $formatValue($row['core_decisions']['quality']['inspection_level']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Logistics</dt><dd class="text-gray-900">{{ $formatValue($row['core_decisions']['logistics']['logistics_mode']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Marketing Budget</dt><dd class="text-gray-900">{{ $formatPercentDecision($row['core_decisions']['marketing']['marketing_budget_pct']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Inventory Method</dt><dd class="text-gray-900">{{ $formatValue($row['core_decisions']['notes_elections']['inventory_method']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Warranty Rate</dt><dd class="text-gray-900">{{ $formatPercentDecision($row['core_decisions']['notes_elections']['warranty_rate']) }}</dd></div>
                                    </dl>
                                </div>

                                <div>
                                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Outcome summary</h3>
                                    <dl class="mt-3 space-y-2 text-sm">
                                        <div><dt class="font-semibold text-gray-700">Net Revenue</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['net_revenue']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Gross Profit</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['gross_profit']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Operating Income</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['operating_income']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Net Income</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['net_income']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Cash</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['cash']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Debt</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['debt']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Operating Cash Flow</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['operating_cash_flow']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Freight</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['freight']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Inspection Cost</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['inspection_cost']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Warranty Expense</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['warranty_expense']) }}</dd></div>
                                        <div><dt class="font-semibold text-gray-700">Ending Inventory</dt><dd class="text-gray-900">{{ $formatMoney($row['outcomes']['ending_inventory']) }}</dd></div>
                                    </dl>
                                </div>

                                <div>
                                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Observations</h3>
                                    @if(empty($row['impact_observations']))
                                        <p class="mt-3 text-sm text-gray-600">Insufficient decision/outcome signals for rule-based observations.</p>
                                    @else
                                        <ul class="mt-3 list-disc space-y-2 pl-5 text-sm text-gray-700">
                                            @foreach($row['impact_observations'] as $observation)
                                                <li>{{ $observation }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </x-admin.card>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</div>
