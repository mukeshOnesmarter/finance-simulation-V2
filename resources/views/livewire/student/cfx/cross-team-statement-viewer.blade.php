<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / CFX</div>
            <h1 class="text-2xl font-semibold text-gray-900">Rival Statements</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null || $viewerFirm === null || $course === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Rival statements are not available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your course and firm assignment must be active before rival statements can be shown.</p>
                </div>
            </div>
        @elseif(! $canView)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Rival statements are locked until the Build Phase disclosure event.</h2>
                    <p class="mt-2 text-sm text-gray-600">This read-only viewer opens after the final Build Phase quarter is closed.</p>
                </div>
            </div>
        @else
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Viewer firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $viewerFirm->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Disclosure</div>
                        <div class="mt-1 text-sm text-gray-900">Build Phase disclosed</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Mode</div>
                        <div class="mt-1 text-sm text-gray-900">Read-only</div>
                    </div>
                </div>
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Rival firm summary</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                            <tr>
                                <th class="px-6 py-3">Firm</th>
                                <th class="px-6 py-3">Latest disclosed quarter</th>
                                <th class="px-6 py-3">Net revenue</th>
                                <th class="px-6 py-3">Net income</th>
                                <th class="px-6 py-3">Cash</th>
                                <th class="px-6 py-3">Debt</th>
                                <th class="px-6 py-3">Current ratio</th>
                                <th class="px-6 py-3">Result</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 bg-white text-gray-700">
                            @forelse($summaryRows as $row)
                                <tr>
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ $row['firm_name'] }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_quarter_number'] ? 'Q'.$row['latest_disclosed_quarter_number'] : 'Not available' }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_net_revenue'] === null ? 'Not available' : number_format($row['latest_disclosed_net_revenue'], 2) }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_net_income'] === null ? 'Not available' : number_format($row['latest_disclosed_net_income'], 2) }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_cash'] === null ? 'Not available' : number_format($row['latest_disclosed_cash'], 2) }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_debt'] === null ? 'Not available' : number_format($row['latest_disclosed_debt'], 2) }}</td>
                                    <td class="px-6 py-4">{{ $row['latest_disclosed_current_ratio'] === null ? 'Not available' : number_format($row['latest_disclosed_current_ratio'], 2) }}</td>
                                    <td class="px-6 py-4">{{ $row['result_available'] ? 'Available' : 'Not available' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-8 text-center text-gray-600">No rival firms are available for this course.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-base font-semibold text-gray-900">Select rival</h2>
                    </div>
                    <div class="space-y-2 p-4">
                        @foreach($rivals as $rival)
                            <button
                                type="button"
                                wire:click="selectRival('{{ $rival->id }}')"
                                class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium {{ $selectedRival?->id === $rival->id ? 'bg-indigo-600 text-white' : 'text-gray-700 hover:bg-gray-50' }}"
                            >
                                {{ $rival->name }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-base font-semibold text-gray-900">Select quarter</h2>
                    </div>
                    <div class="space-y-2 p-4">
                        @foreach($quarters as $disclosedQuarter)
                            <button
                                type="button"
                                wire:click="selectQuarter({{ $disclosedQuarter->id }})"
                                class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium {{ $selectedQuarter?->id === $disclosedQuarter->id ? 'bg-indigo-600 text-white' : 'text-gray-700 hover:bg-gray-50' }}"
                            >
                                Quarter {{ $disclosedQuarter->quarter_number }}
                            </button>
                        @endforeach
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-base font-semibold text-gray-900">Selected statement</h2>
                    </div>
                    <div class="space-y-4 p-6">
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Rival firm</div>
                            <div class="mt-1 text-sm font-medium text-gray-900">{{ $selectedRival?->name ?? 'Not available' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                            <div class="mt-1 text-sm text-gray-900">{{ $selectedQuarter ? 'Q'.$selectedQuarter->quarter_number : 'Not available' }}</div>
                        </div>
                        @if($selectedRival !== null)
                            <a
                                href="{{ route('student.cfx.target-analysis', ['target_firm_id' => $selectedRival->id]) }}"
                                class="inline-flex w-full items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                            >
                                Analyze this target
                            </a>
                        @endif
                        @if($selectedResult === null)
                            <div class="rounded-md bg-gray-50 p-4 text-sm text-gray-700">Result not available for the selected rival and quarter.</div>
                        @else
                            <dl class="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <dt class="text-gray-500">Net revenue</dt>
                                    <dd class="font-semibold text-gray-900">{{ number_format($selectedMetrics['net_revenue'], 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Net income</dt>
                                    <dd class="font-semibold text-gray-900">{{ number_format($selectedMetrics['net_income'], 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Cash</dt>
                                    <dd class="font-semibold text-gray-900">{{ number_format($selectedMetrics['cash'], 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Debt</dt>
                                    <dd class="font-semibold text-gray-900">{{ number_format($selectedMetrics['debt'], 2) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-500">Current ratio</dt>
                                    <dd class="font-semibold text-gray-900">{{ number_format($selectedMetrics['current_ratio'], 2) }}</dd>
                                </div>
                            </dl>
                            <div class="rounded-md bg-indigo-50 p-4 text-sm text-indigo-800">Read-only rival statement summary generated from persisted results.</div>
                        @endif
                    </div>
                </div>
            </div>

            @if($selectedResult !== null)
                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">Income Statement Summary</h2>
                        </div>
                        @include('livewire.student.cfx.partials.statement-summary-list', ['rows' => $statementSummary['income_statement'] ?? []])
                    </section>

                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">Balance Sheet Summary</h2>
                        </div>
                        @include('livewire.student.cfx.partials.statement-summary-list', ['rows' => $statementSummary['balance_sheet'] ?? []])
                    </section>

                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">Cash Flow Summary</h2>
                        </div>
                        @include('livewire.student.cfx.partials.statement-summary-list', ['rows' => $statementSummary['cash_flow'] ?? []])
                    </section>

                    <section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">Notes Summary</h2>
                        </div>
                        @if(($statementSummary['notes'] ?? []) === [])
                            <div class="p-6 text-sm text-gray-600">Notes summary is not available for this result.</div>
                        @else
                            @include('livewire.student.cfx.partials.statement-summary-list', ['rows' => $statementSummary['notes']])
                        @endif
                    </section>
                </div>
            @endif
        @endif
    </div>
</div>
