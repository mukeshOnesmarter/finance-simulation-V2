<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Certification Readiness</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button :href="route('faculty.courses.certificates', $course)">View Certificate Records</x-admin.button>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Latest closed quarter</div>
                    <div class="mt-1 text-sm text-gray-900">
                        {{ $readiness['latest_closed_quarter'] ? 'Q'.$readiness['latest_closed_quarter']->quarter_number : 'Not available' }}
                    </div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course readiness</div>
                    <div class="mt-2">
                        <span class="inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset {{ $readiness['course_ready'] ? 'bg-emerald-50 text-emerald-700 ring-emerald-700/10' : 'bg-amber-50 text-amber-700 ring-amber-700/10' }}">
                            {{ $readiness['course_ready'] ? 'Ready' : 'Not ready' }}
                        </span>
                    </div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
            </div>
        </x-admin.card>

        <div class="grid gap-6 md:grid-cols-3">
            <x-admin.card>
                <div class="p-6">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms ready</div>
                    <div class="mt-2 text-2xl font-semibold text-gray-900">{{ $readiness['firm_ready_count'] }} / {{ $readiness['firm_count'] }}</div>
                </div>
            </x-admin.card>
            <x-admin.card>
                <div class="p-6">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Students ready</div>
                    <div class="mt-2 text-2xl font-semibold text-gray-900">{{ $readiness['student_ready_count'] }} / {{ $readiness['student_count'] }}</div>
                </div>
            </x-admin.card>
            <x-admin.card>
                <div class="p-6">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Blockers</div>
                    <div class="mt-2 text-2xl font-semibold text-gray-900">{{ count($readiness['blockers']) }}</div>
                </div>
            </x-admin.card>
        </div>

        <x-admin.card>
            <div class="space-y-3 p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="space-y-2">
                        <p class="text-sm font-semibold text-gray-900">This creates certificate records only. PDF generation and email delivery will be added later.</p>
                        <p class="text-sm text-gray-600">
                            Certificate records: {{ $certificateCount }} total, {{ $readyCertificateCount }} for ready students.
                        </p>
                    </div>
                    @if($readiness['student_ready_count'] > 0)
                        <x-admin.button type="button" wire:click="issueCertificates" wire:loading.attr="disabled" wire:target="issueCertificates">
                            Issue Certificates
                        </x-admin.button>
                    @endif
                </div>

                @if($issuanceMessage)
                    <div class="rounded-md bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-700/10">
                        {{ $issuanceMessage }}
                    </div>
                @endif

                @if($readiness['blockers'] === [])
                    <p class="text-sm text-gray-600">All firms and enrolled students are ready for the future certification workflow.</p>
                @else
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course blockers</div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach($readiness['blockers'] as $blocker)
                                <span class="inline-flex items-center rounded-md bg-amber-50 px-2 py-1 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-700/10">
                                    {{ $this->blockerLabel($blocker) }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Firm readiness</h2>
            </div>
            @if($readiness['firms'] === [])
                <div class="px-6 py-8 text-center text-sm text-gray-500">No firms are configured for this course.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Active members</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Engine result</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Blockers</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($readiness['firms'] as $firm)
                                <tr wire:key="certification-readiness-firm-{{ $firm['firm_id'] }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $firm['firm_name'] }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $firm['active_member_count'] }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $firm['has_engine_result'] ? 'Exists' : 'Missing' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $firm['ready'] ? 'Ready' : 'Not ready' }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        @if($firm['blockers'] === [])
                                            None
                                        @else
                                            <div class="flex flex-wrap gap-2">
                                                @foreach($firm['blockers'] as $blocker)
                                                    <span class="rounded-md bg-amber-50 px-2 py-1 text-xs font-medium text-amber-700">{{ $this->blockerLabel($blocker) }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Student readiness</h2>
            </div>
            @if($readiness['students'] === [])
                <div class="px-6 py-8 text-center text-sm text-gray-500">No enrollments are recorded for this course.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Student</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Enrollment</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Blockers</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($readiness['students'] as $student)
                                <tr wire:key="certification-readiness-student-{{ $student['enrollment_id'] }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm">
                                        <div class="font-semibold text-gray-900">{{ $student['student_name'] }}</div>
                                        <div class="text-xs text-gray-500">{{ $student['student_email'] }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $student['enrollment_state'] }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $student['firm_name'] ?? 'Not assigned' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $student['ready'] ? 'Ready' : 'Not ready' }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        @if($student['blockers'] === [])
                                            None
                                        @else
                                            <div class="flex flex-wrap gap-2">
                                                @foreach($student['blockers'] as $blocker)
                                                    <span class="rounded-md bg-amber-50 px-2 py-1 text-xs font-medium text-amber-700">{{ $this->blockerLabel($blocker) }}</span>
                                                @endforeach
                                            </div>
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
