<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / Results</div>
            <h1 class="text-2xl font-semibold text-gray-900">Financial Statement Notes</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null || $enrollment->assignedFirm === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Notes are not available yet.</h2>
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

            <x-financial-results.statement-nav active="notes" />

            @if($quarter === null)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-8 text-center">
                        <h2 class="text-lg font-semibold text-gray-900">Notes are not available until a quarter is closed.</h2>
                        <p class="mt-2 text-sm text-gray-600">This page only renders persisted engine results and does not run the engine.</p>
                    </div>
                </div>
            @elseif($engineResult === null)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="px-6 py-8 text-center">
                        <h2 class="text-lg font-semibold text-gray-900">Notes are not available for your firm yet.</h2>
                        <p class="mt-2 text-sm text-gray-600">Results are not available for your firm yet.</p>
                    </div>
                </div>
            @else
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <p class="text-sm text-gray-600">These notes are generated from your firm's submitted decisions.</p>
                    </div>
                    <div class="divide-y divide-gray-200">
                        @foreach($notes['notes'] as $note)
                            <div>
                                <div class="border-b border-gray-200 px-6 py-4">
                                    <h2 class="text-lg font-semibold text-gray-900">{{ $note['title'] }}</h2>
                                </div>
                                @foreach($note['sections'] as $section)
                                    <div class="bg-gray-50 px-6 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $section['title'] }}</div>
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-gray-200">
                                            <tbody class="divide-y divide-gray-200 bg-white">
                                                @foreach($section['rows'] as $row)
                                                    <tr wire:key="student-notes-{{ $note['title'] }}-{{ $section['title'] }}-{{ $row['label'] }}">
                                                        <td class="px-6 py-3 text-sm {{ ($row['computed'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">
                                                            {{ $row['label'] }}
                                                        </td>
                                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm tabular-nums {{ ($row['computed'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">
                                                            {{ number_format($row['value'], 2) }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>
