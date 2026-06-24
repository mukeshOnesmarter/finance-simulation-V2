<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Deploy</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="deploy" :course="$course" />

        <x-admin.card>
            <div class="space-y-6 p-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-gray-900">Review and deploy to faculty</h2>
                    <p class="text-sm text-gray-600">Confirm the course setup before deploying {{ $course->name }} to assigned faculty.</p>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $course->state->value }}</p>
                </div>

                @error('deploy')
                    <div class="rounded-md bg-red-50 p-4 text-sm text-red-700">{{ $message }}</div>
                @enderror

                <div class="grid gap-6 lg:grid-cols-2">
                    <section class="rounded-md border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Basic course info</h3>
                        <dl class="mt-4 space-y-2 text-sm">
                            <div><dt class="font-medium text-gray-900">Course</dt><dd class="text-gray-700">{{ $course->name }}</dd></div>
                            <div><dt class="font-medium text-gray-900">Institution</dt><dd class="text-gray-700">{{ $course->institution?->name }}</dd></div>
                            <div><dt class="font-medium text-gray-900">Scenario</dt><dd class="text-gray-700">{{ $course->scenario?->name }}</dd></div>
                            <div><dt class="font-medium text-gray-900">Session code</dt><dd class="text-gray-700">{{ $course->session_code }}</dd></div>
                            <div><dt class="font-medium text-gray-900">Join code</dt><dd class="text-gray-700">{{ $course->join_code }}</dd></div>
                        </dl>
                    </section>

                    <section class="rounded-md border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Faculty</h3>
                        <dl class="mt-4 space-y-2 text-sm">
                            <div><dt class="font-medium text-gray-900">Primary faculty</dt><dd class="text-gray-700">{{ $course->primaryFaculty?->name }} &lt;{{ $course->primaryFaculty?->email }}&gt;</dd></div>
                            <div>
                                <dt class="font-medium text-gray-900">Co-faculty</dt>
                                <dd class="text-gray-700">
                                    @forelse($coFaculty as $facultyUser)
                                        <div>{{ $facultyUser->name }} &lt;{{ $facultyUser->email }}&gt;</div>
                                    @empty
                                        <div>No co-faculty assigned.</div>
                                    @endforelse
                                </dd>
                            </div>
                        </dl>
                    </section>
                </div>

                <section class="rounded-md border border-gray-200 p-4">
                    <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Quarter schedule</h3>
                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-3 py-2 text-left font-semibold text-gray-600">Quarter</th>
                                    <th class="px-3 py-2 text-left font-semibold text-gray-600">Start</th>
                                    <th class="px-3 py-2 text-left font-semibold text-gray-600">End</th>
                                    <th class="px-3 py-2 text-left font-semibold text-gray-600">Decision deadline</th>
                                    <th class="px-3 py-2 text-left font-semibold text-gray-600">Certification deadline</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                @foreach($quarters as $quarter)
                                    <tr>
                                        <td class="px-3 py-2">Q{{ $quarter->quarter_number }}</td>
                                        <td class="px-3 py-2">{{ $quarter->start_date?->format('Y-m-d') }}</td>
                                        <td class="px-3 py-2">{{ $quarter->end_date?->format('Y-m-d') }}</td>
                                        <td class="px-3 py-2">{{ $quarter->decision_deadline_at?->format('Y-m-d H:i') }}</td>
                                        <td class="px-3 py-2">{{ $quarter->certification_deadline_at?->format('Y-m-d H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="grid gap-6 lg:grid-cols-3">
                    <section class="rounded-md border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Decision enablement summary</h3>
                        <div class="mt-4 space-y-2 text-sm text-gray-700">
                            @forelse($decisionSummary as $summary)
                                <div>Q{{ $summary['quarter_number'] }}: {{ $summary['enabled'] }} enabled, {{ $summary['read_only'] }} read only</div>
                            @empty
                                <div>No decision enablement records configured.</div>
                            @endforelse
                        </div>
                    </section>

                    <section class="rounded-md border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Industry configuration</h3>
                        <pre class="mt-4 overflow-x-auto rounded bg-gray-50 p-3 text-xs text-gray-700">{{ json_encode($course->industry_config ?? [], JSON_PRETTY_PRINT) }}</pre>
                    </section>

                    <section class="rounded-md border border-gray-200 p-4">
                        <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Expected firms to create</h3>
                        <p class="mt-4 text-3xl font-semibold text-gray-900">{{ $expectedFirmCount }}</p>
                        <p class="mt-2 text-sm text-gray-600">Firm 1 through Firm {{ $expectedFirmCount }}</p>
                    </section>
                </div>

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    Deploying creates firms, marks the course deployed to faculty, notifies assigned faculty, and emits the future in-app broadcast event. Student invitations, engine processing, certification, and faculty inbox UI are later-phase work.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.wizard.faculty', $course)">Back</x-admin.button>
                    <x-admin.button type="button" variant="success" wire:click="deploy">Deploy to faculty</x-admin.button>
                </div>
            </div>
        </x-admin.card>
    </div>
</div>
