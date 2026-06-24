<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Q{{ $quarter->quarter_number }} Results</div>
                <h1 class="text-2xl font-semibold text-gray-900">Quarter Results Verification</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.quarters', $course)">Back to quarters</x-admin.button>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                    <div class="mt-1 text-sm text-gray-900">Q{{ $quarter->quarter_number }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter state</div>
                    <div class="mt-2"><x-admin.role-badge :role="$quarter->state->value" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Closed at</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $quarter->closed_at?->format('Y-m-d H:i') ?? 'Not closed' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Closed by</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $quarter->closedByFaculty?->name ?? 'Not recorded' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->scenario?->name ?? 'Not assigned' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Institution</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->institution?->name ?? 'Not assigned' }}</div>
                </div>
            </div>
        </x-admin.card>

        @if(! $isClosed)
            <x-admin.card>
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Results are not available until the quarter is closed.</h2>
                    <p class="mt-2 text-sm text-gray-600">This page only verifies existing engine results and does not run the engine.</p>
                </div>
            </x-admin.card>
        @else
            <div class="flex justify-end">
                <div class="flex flex-wrap gap-3">
                    <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.analytics', [$course, $quarter])">Analytics Overview</x-admin.button>
                    <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.firm-rankings', [$course, $quarter])">Firm Rankings</x-admin.button>
                    <x-admin.button variant="secondary" :href="route('faculty.courses.quarters.decision-impact', [$course, $quarter])">Decision Impact Review</x-admin.button>
                    <x-admin.button variant="primary" :href="route('faculty.courses.quarters.firm-comparison', [$course, $quarter])">Compare firms</x-admin.button>
                </div>
            </div>

            <x-admin.card>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-5">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $firmCount }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Engine results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $engineResultCount }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Missing results</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $missingResultCount }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated range</div>
                        <div class="mt-1 text-sm text-gray-900">
                            @if($earliestGeneratedAt && $latestGeneratedAt)
                                {{ $earliestGeneratedAt->format('Y-m-d H:i') }} to {{ $latestGeneratedAt->format('Y-m-d H:i') }}
                            @else
                                Not generated
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated by</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $generatedByUsers->isNotEmpty() ? $generatedByUsers->join(', ') : 'Not recorded' }}</div>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Firm result verification</h2>
                </div>

                @if($verificationRows->isEmpty())
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No firms are configured for this course.</div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">EngineResult</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Generated at</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Generated by</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Result fields</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Detail</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($verificationRows as $row)
                                    <tr wire:key="faculty-quarter-results-firm-{{ $row['firm']->id }}">
                                        <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $row['firm']->name }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $row['engineResult'] ? 'Exists' : 'Missing' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $row['engineResult']?->generated_at?->format('Y-m-d H:i') ?? 'Not generated' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $row['engineResult']?->generatedBy?->name ?? 'Not recorded' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $row['fieldCount'] ?? 'None' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $row['status'] }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm">
                                            @if($row['engineResult'])
                                                <div class="flex flex-wrap gap-3">
                                                    <a href="{{ route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">Financial results</a>
                                                    <a href="{{ route('faculty.courses.quarters.firms.result', [$course, $quarter, $row['firm']]) }}" class="font-semibold text-indigo-600 hover:text-indigo-500">View detail</a>
                                                </div>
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
        @endif
    </div>
</div>
