<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Admin / Courses / {{ $course->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">{{ $course->name }}</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('admin.courses.index')">Back to courses</x-admin.button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">State</div>
                    <div class="mt-2"><x-admin.role-badge :role="$course->state->value" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Session code</div>
                    <div class="mt-1 text-sm font-mono font-medium text-gray-900">{{ $course->session_code }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Join code</div>
                    <div class="mt-1 text-sm font-mono font-medium text-gray-900">{{ $course->join_code }}</div>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarters planned</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->num_quarters }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms planned</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->num_firms }}</div>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Quarter schedule</h2>
            </div>
            @if($course->quarters->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No quarter schedule configured yet.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Start</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">End</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Decision deadline</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Certification deadline</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">State</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($course->quarters as $quarter)
                                <tr wire:key="quarter-{{ $quarter->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">Q{{ $quarter->quarter_number }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->start_date?->format('Y-m-d') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->end_date?->format('Y-m-d') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->decision_deadline_at?->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $quarter->certification_deadline_at?->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$quarter->state->value" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Decision enablement summary</h2>
                </div>
                @if($decisionSummary->isEmpty())
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No decision enablement configured yet.</div>
                @else
                    <div class="divide-y divide-gray-200">
                        @foreach($decisionSummary as $summary)
                            <div class="flex items-center justify-between px-6 py-4" wire:key="decision-summary-{{ $summary['quarter_number'] }}">
                                <div class="text-sm font-semibold text-gray-900">Q{{ $summary['quarter_number'] }}</div>
                                <div class="text-sm text-gray-600">{{ $summary['enabled'] }} enabled / {{ $summary['total'] }} categories, {{ $summary['read_only'] }} read-only</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Industry configuration</h2>
                </div>
                @if(empty($course->industry_config))
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No industry configuration saved yet.</div>
                @else
                    <pre class="m-6 overflow-x-auto rounded-md bg-gray-950 p-4 text-xs text-gray-100">{{ $this->prettyJson($course->industry_config) }}</pre>
                @endif
            </x-admin.card>
        </div>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Faculty</h2>
            </div>
            <div class="grid gap-6 p-6 sm:grid-cols-2">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Primary faculty</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->primaryFaculty?->name ?? 'Not assigned' }}</div>
                    <div class="mt-1 text-xs text-gray-500">{{ $course->primaryFaculty?->email }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Co-faculty</div>
                    @if($coFaculty->isEmpty())
                        <div class="mt-1 text-sm text-gray-500">No co-faculty assigned.</div>
                    @else
                        <div class="mt-2 space-y-2">
                            @foreach($coFaculty as $faculty)
                                <div class="text-sm text-gray-900" wire:key="co-faculty-{{ $faculty->id }}">{{ $faculty->name }} <span class="text-gray-500">{{ $faculty->email }}</span></div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Firms</h2>
            </div>
            @if($course->firms->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No firms have been created for this course.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm number</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">State</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Engine seed</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($course->firms as $firm)
                                <tr wire:key="firm-{{ $firm->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $firm->firm_number }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $firm->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$firm->state->value" /></td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-mono text-gray-700">{{ $firm->engine_seed }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Deployment timestamps</h2>
                </div>
                <div class="grid gap-4 p-6 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Faculty</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course->deployed_to_faculty_at?->format('Y-m-d H:i') ?? 'Not deployed' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Students</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course->deployed_to_students_at?->format('Y-m-d H:i') ?? 'Not deployed' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Completed</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course->completed_at?->format('Y-m-d H:i') ?? 'Not completed' }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Recent course activity</h2>
                </div>
                @if($activities->isEmpty())
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No course activity recorded yet.</div>
                @else
                    <div class="divide-y divide-gray-200">
                        @foreach($activities as $activity)
                            <div class="px-6 py-4" wire:key="activity-{{ $activity->id }}">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <div class="text-sm font-semibold text-gray-900">{{ $activity->log_name }}: {{ $activity->description }}</div>
                                        <div class="mt-1 text-xs text-gray-500">By {{ $activity->causer?->name ?? $activity->causer?->email ?? 'System' }}</div>
                                    </div>
                                    <div class="whitespace-nowrap text-xs text-gray-500">{{ $activity->created_at?->format('Y-m-d H:i') }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
</div>
