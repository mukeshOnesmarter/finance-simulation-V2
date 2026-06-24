<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }} / {{ $firm->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Cash Flow Statement</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm])">Back to raw result</x-admin.button>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $firm->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated at</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $engineResult?->generated_at?->format('Y-m-d H:i') ?? 'Not generated' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Cash difference</div>
                    <div class="mt-1 text-sm font-semibold text-gray-900">{{ $statement ? number_format($statement['cash_difference'], 2) : 'Not available' }}</div>
                </div>
            </div>
        </x-admin.card>

        <x-financial-results.statement-nav
            active="cash-flow"
            variant="faculty"
            :course="$course"
            :quarter="$quarter"
            :firm="$firm"
        />

        @if(! $isClosed)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Cash Flow Statement is not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">This page only renders persisted engine results and does not run the engine.</p>
                </div>
            </x-admin.card>
        @elseif($engineResult === null)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Cash Flow Statement is not available for this firm yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">No EngineResult exists for this firm and quarter.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($statement['sections'] as $section)
                                <tr>
                                    <th colspan="2" class="bg-gray-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $section['title'] }}</th>
                                </tr>
                                @foreach($section['rows'] as $row)
                                    <tr wire:key="faculty-cash-flow-statement-{{ $section['title'] }}-{{ $row['label'] }}">
                                        <td class="px-6 py-3 text-sm {{ ($row['total'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">
                                            {{ $row['label'] }}
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm tabular-nums {{ ($row['total'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">
                                            {{ number_format($row['value'], 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-admin.card>
        @endif
    </div>
</div>
