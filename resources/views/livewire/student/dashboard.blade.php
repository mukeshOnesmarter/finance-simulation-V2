<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student</div>
            <h1 class="text-2xl font-semibold text-gray-900">Student Dashboard</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="space-y-2 p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Course not available yet</h2>
                    <p class="text-sm text-gray-600">Your course will become available when your faculty member deploys it.</p>
                </div>
            </div>
        @else
            @php
                $course = $enrollment->course;
                $firm = $enrollment->assignedFirm;
                $teamMembers = $firm?->activeMembers ?? collect();
            @endphp

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $course?->name ?? 'Course unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Institution</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course?->institution?->name ?? 'Institution unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course?->scenario?->name ?? 'Scenario unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Primary faculty</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $course?->primaryFaculty?->name ?? 'Faculty unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $firm?->name ?? 'Firm unavailable' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course state</div>
                        <div class="mt-2">
                            @if($course?->state)
                                <span class="inline-flex items-center rounded-md bg-indigo-50 px-2 py-1 text-xs font-medium text-indigo-700 ring-1 ring-inset ring-indigo-700/10">{{ $course->state->value }}</span>
                            @else
                                <span class="text-sm text-gray-500">Unavailable</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if($isCfx)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 class="text-lg font-semibold text-gray-900">CFX Student Workflow</h2>
                                <p class="mt-1 text-sm text-gray-600">Use these links as each CFX stage becomes available.</p>
                            </div>
                            <div class="flex flex-wrap gap-2 text-xs font-semibold">
                                <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-700">{{ $hasBuildDisclosure ? 'Adversarial access open' : 'Build disclosure pending' }}</span>
                                <span class="rounded-full bg-gray-100 px-3 py-1 text-gray-700">{{ $areFinalResultsPublished ? 'Final results published' : 'Final results locked' }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="grid gap-3 p-6 sm:grid-cols-2 lg:grid-cols-4">
                        @if($hasBuildDisclosure)
                            <a href="{{ route('student.cfx.rivals') }}" class="rounded-md border border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50">Rival Statements</a>
                            <a href="{{ route('student.cfx.target-analysis') }}" class="rounded-md border border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50">Target Analysis</a>
                            <a href="{{ route('student.cfx.bid-submission') }}" class="rounded-md border border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50">Bid Submission</a>
                        @else
                            <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-600 sm:col-span-2 lg:col-span-3">Rival statements, target analysis, and bid submission unlock after Build disclosure.</div>
                        @endif

                        @if($areFinalResultsPublished)
                            <a href="{{ route('student.cfx.final-results') }}" class="rounded-md border border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900 hover:bg-gray-50">Final Results</a>
                        @else
                            <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-600">Final Results locked</div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-2">
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">Team Members</h2>
                    </div>
                    @if($teamMembers->isEmpty())
                        <div class="p-6 text-sm text-gray-600">No active team members are listed yet.</div>
                    @else
                        <div class="divide-y divide-gray-200">
                            @foreach($teamMembers as $member)
                                <div class="px-6 py-4" wire:key="student-dashboard-team-member-{{ $member->id }}">
                                    <div class="text-sm font-medium text-gray-900">{{ $member->user?->name ?? 'Unknown student' }}</div>
                                    <div class="text-xs text-gray-500">{{ $member->user?->email }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">Current Quarter Decisions</h2>
                    </div>
                    <div class="space-y-4 p-6">
                        @if($currentOpenQuarter)
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Open quarter</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">Quarter {{ $currentOpenQuarter->quarter_number }}</div>
                            </div>
                            <a href="{{ route('student.courses.quarters.decisions', [$course, $currentOpenQuarter]) }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                Open Decisions
                            </a>
                        @else
                            <p class="text-sm text-gray-600">Waiting for faculty to open the next quarter.</p>
                        @endif
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">Results Available</h2>
                    </div>
                    <div class="space-y-4 p-6">
                        @if($latestClosedQuarter)
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Latest closed quarter</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">Quarter {{ $latestClosedQuarter->quarter_number }}</div>
                            </div>

                            @if($latestClosedQuarterResult)
                                <div class="space-y-2">
                                    <p class="text-sm font-medium text-gray-900">Your firm's results have been generated.</p>
                                    <p class="text-sm text-gray-600">Generated at {{ $latestClosedQuarterResult->generated_at?->format('Y-m-d H:i') ?? 'Not recorded' }}.</p>
                                    <a href="{{ route('student.results.index') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        View Financial Results
                                    </a>
                                    <a href="{{ route('student.results.income-statement') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        View Income Statement
                                    </a>
                                    <a href="{{ route('student.results.balance-sheet') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        View Balance Sheet
                                    </a>
                                    <a href="{{ route('student.results.cash-flow') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        View Cash Flow
                                    </a>
                                    <a href="{{ route('student.results.notes') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                        View Notes
                                    </a>
                                </div>
                            @else
                                <p class="text-sm text-gray-600">Results are not available for your firm yet.</p>
                            @endif
                        @else
                            <p class="text-sm text-gray-600">Results will appear after your faculty member closes a quarter.</p>
                        @endif
                    </div>
                </div>

                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-lg font-semibold text-gray-900">Certificate</h2>
                    </div>
                    <div class="space-y-4 p-6">
                        @if($certificate)
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">{{ $certificate->status }}</div>
                            </div>
                            <a href="{{ route('student.certificate.status') }}" class="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                                View Certificate Status
                            </a>
                        @else
                            <p class="text-sm text-gray-600">Certificate not issued yet.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
