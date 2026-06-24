<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Quarters</div>
                <h1 class="text-2xl font-semibold text-gray-900">Quarter Management</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Institution</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->institution?->name ?? 'Not assigned' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->scenario?->name ?? 'Not assigned' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course state</div>
                    <div class="mt-2"><x-admin.role-badge :role="$course->state->value" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Next locked quarter</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $nextLockedQuarter ? 'Q'.$nextLockedQuarter : 'None' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Open quarter</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $openQuarter ? 'Q'.$openQuarter->quarter_number : 'None' }}</div>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="flex flex-col gap-4 border-b border-gray-200 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Quarter decision windows</h2>
                    <p class="mt-1 text-sm text-gray-600">Open student decisions, then close the current quarter to lock decisions and generate engine results.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    @if($canOpenQuarter)
                        <x-admin.button wire:click="openNextQuarter" wire:loading.attr="disabled" wire:target="openNextQuarter">
                            Open Next Quarter
                        </x-admin.button>
                    @elseif(! in_array($course->state->value, [
                        \App\Enums\CourseState::DEPLOYED_TO_STUDENTS->value,
                        \App\Enums\CourseState::ACTIVE->value,
                    ], true))
                        <span class="inline-flex rounded-md bg-gray-100 px-3 py-2 text-sm font-semibold text-gray-600">Course is not ready for quarter opening</span>
                    @else
                        <span class="inline-flex rounded-md bg-gray-100 px-3 py-2 text-sm font-semibold text-gray-600">No locked quarters remain</span>
                    @endif

                    @if($canCloseQuarter)
                        <x-admin.button wire:click="closeCurrentQuarter" wire:loading.attr="disabled" wire:target="closeCurrentQuarter">
                            Close Quarter
                        </x-admin.button>
                    @endif
                </div>
            </div>

            @error('quarter')
                <div class="border-b border-red-200 bg-red-50 px-6 py-3 text-sm font-medium text-red-700">{{ $message }}</div>
            @enderror

            @if($canCloseQuarter)
                <div class="border-b border-amber-200 bg-amber-50 px-6 py-3 text-sm font-medium text-amber-800">
                    Closing the quarter locks student decisions and generates engine results. This cannot be undone in this version.
                </div>
            @endif

            @if($course->quarters->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No quarters have been configured for this course.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">State</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Start</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">End</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Opened</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Decision deadline</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Closed</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Engine results</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Results</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($course->quarters as $quarter)
                                <tr wire:key="faculty-quarter-management-{{ $quarter->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">Q{{ $quarter->quarter_number }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$quarter->state->value" /></td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->start_date?->format('Y-m-d') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->end_date?->format('Y-m-d') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->opened_at?->format('Y-m-d H:i') ?? 'Not opened' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->decision_deadline_at?->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->closed_at?->format('Y-m-d H:i') ?? 'Not closed' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->engine_results_count }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm">
                                        @if($quarter->state === \App\Enums\CourseQuarterState::CLOSED)
                                            <a href="{{ route('faculty.courses.quarters.results', [$course, $quarter]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">View results</a>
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
    </div>
</div>
