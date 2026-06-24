<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses</div>
            <h1 class="text-2xl font-semibold text-gray-900">Courses</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <div>
                    <label for="state-filter" class="block text-sm font-medium text-gray-700">State</label>
                    <select id="state-filter" wire:model.live="stateFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All states</option>
                        @foreach($states as $state)
                            <option value="{{ $state->value }}">{{ $state->value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="institution-filter" class="block text-sm font-medium text-gray-700">Institution</label>
                    <select id="institution-filter" wire:model.live="institutionFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All active institutions</option>
                        @foreach($institutions as $institution)
                            <option value="{{ $institution->id }}">{{ $institution->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('name')">Name</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('institution')">Institution</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('scenario')">Scenario</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('state')">State</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarters</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firms</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Primary faculty</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('created_at')">Created</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($courses as $course)
                            @php
                                $resumeLabel = match ($course->state) {
                                    \App\Enums\CourseState::CREATED,
                                    \App\Enums\CourseState::QUARTERS_CONFIGURED,
                                    \App\Enums\CourseState::DECISIONS_CONFIGURED,
                                    \App\Enums\CourseState::DEMAND_GENERATED,
                                    \App\Enums\CourseState::FACULTY_ASSIGNED => 'Continue',
                                    default => 'View',
                                };
                            @endphp
                            <tr wire:key="course-{{ $course->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold"><a href="{{ route('admin.courses.resume', $course) }}" class="text-indigo-700 hover:text-indigo-900">{{ $course->name }}</a></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $course->institution?->name ?? 'Not assigned' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $course->scenario?->name ?? 'Not assigned' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$course->state->value" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $course->num_quarters }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $course->num_firms }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $course->primaryFaculty?->name ?? 'Not assigned' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $course->created_at?->format('Y-m-d') }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-semibold"><a href="{{ route('admin.courses.resume', $course) }}" class="text-indigo-700 hover:text-indigo-900">{{ $resumeLabel }}</a></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-6 py-8 text-center text-sm text-gray-500">No courses found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-200 px-6 py-4">
                {{ $courses->links() }}
            </div>
        </x-admin.card>
    </div>
</div>
