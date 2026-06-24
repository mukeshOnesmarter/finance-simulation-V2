<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / Results</div>
            <h1 class="text-2xl font-semibold text-gray-900">Financial Results</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-financial-results.statement-nav active="overview" />

        @if($enrollment === null || $enrollment->assignedFirm === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Financial results are not available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your course and firm assignment must be active before results can be shown.</p>
                </div>
            </div>
        @else
            @php
                $course = $enrollment->course;
                $firm = $enrollment->assignedFirm;
            @endphp

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $course?->name ?? 'Course unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $quarter ? 'Q'.$quarter->quarter_number : 'Not available' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $firm?->name ?? 'Firm unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated at</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $engineResult?->generated_at?->format('Y-m-d H:i') ?? 'Not generated' }}</div>
                    </div>
                </div>
            </div>

            @if($quarter === null)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-8 text-center">
                        <h2 class="text-lg font-semibold text-gray-900">Financial results are not available until a quarter is closed.</h2>
                        <p class="mt-2 text-sm text-gray-600">This page only links to persisted statement views and does not run the engine.</p>
                    </div>
                </div>
            @elseif($engineResult === null)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-8 text-center">
                        <h2 class="text-lg font-semibold text-gray-900">Financial results are not available for your firm yet.</h2>
                        <p class="mt-2 text-sm text-gray-600">Results are not available for your firm yet.</p>
                    </div>
                </div>
            @else
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-4">
                        <p class="text-sm text-gray-600">These statements are generated from your firm's submitted decisions.</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <a href="{{ route('student.results.income-statement') }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                        <div class="text-base font-semibold text-gray-900">Income Statement</div>
                        <div class="mt-2 text-sm text-gray-600">Revenue, expenses, and net income.</div>
                    </a>
                    <a href="{{ route('student.results.balance-sheet') }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                        <div class="text-base font-semibold text-gray-900">Balance Sheet</div>
                        <div class="mt-2 text-sm text-gray-600">Assets, liabilities, equity, and difference.</div>
                    </a>
                    <a href="{{ route('student.results.cash-flow') }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                        <div class="text-base font-semibold text-gray-900">Cash Flow Statement</div>
                        <div class="mt-2 text-sm text-gray-600">Operating, investing, and financing cash flows.</div>
                    </a>
                    <a href="{{ route('student.results.notes') }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                        <div class="text-base font-semibold text-gray-900">Notes</div>
                        <div class="mt-2 text-sm text-gray-600">Notes 2 through 6 from persisted results.</div>
                    </a>
                </div>
            @endif
        @endif
    </div>
</div>
