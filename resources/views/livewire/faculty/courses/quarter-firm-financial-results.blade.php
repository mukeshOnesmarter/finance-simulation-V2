<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }} / {{ $firm->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Financial Results</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firm-comparison', [$course, $quarter])">Compare firms</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm])">Back to raw result</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.results', [$course, $quarter])">Back to quarter results</x-admin.button>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-financial-results.statement-nav
            active="overview"
            variant="faculty"
            :course="$course"
            :quarter="$quarter"
            :firm="$firm"
        />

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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $firm->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated at</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $engineResult?->generated_at?->format('Y-m-d H:i') ?? 'Not generated' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Result status</div>
                    <div class="mt-1 text-sm font-semibold text-gray-900">{{ $resultStatus }}</div>
                </div>
            </div>
        </x-admin.card>

        @if(! $isClosed)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Financial results are not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">This page only links to persisted statement views and does not run the engine.</p>
                </div>
            </x-admin.card>
        @elseif($engineResult === null)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Financial results are not available for this firm yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">No EngineResult exists for this firm and quarter.</p>
                </div>
            </x-admin.card>
        @else
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <a href="{{ route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]) }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                    <div class="text-base font-semibold text-gray-900">Print Statement Pack</div>
                    <div class="mt-2 text-sm text-gray-600">Income Statement, Balance Sheet, Cash Flow, and Notes.</div>
                </a>
                <a href="{{ route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]) }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                    <div class="text-base font-semibold text-gray-900">Income Statement</div>
                    <div class="mt-2 text-sm text-gray-600">Revenue, expenses, and net income.</div>
                </a>
                <a href="{{ route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]) }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                    <div class="text-base font-semibold text-gray-900">Balance Sheet</div>
                    <div class="mt-2 text-sm text-gray-600">Assets, liabilities, equity, and difference.</div>
                </a>
                <a href="{{ route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]) }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                    <div class="text-base font-semibold text-gray-900">Cash Flow Statement</div>
                    <div class="mt-2 text-sm text-gray-600">Operating, investing, and financing cash flows.</div>
                </a>
                <a href="{{ route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]) }}" class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm hover:border-indigo-300 hover:shadow">
                    <div class="text-base font-semibold text-gray-900">Notes</div>
                    <div class="mt-2 text-sm text-gray-600">Notes 2 through 6 from persisted results.</div>
                </a>
            </div>
        @endif
    </div>
</div>
