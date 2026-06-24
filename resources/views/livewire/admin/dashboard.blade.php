<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin</div>
            <h1 class="text-2xl font-semibold text-gray-900">Dashboard</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="text-lg font-semibold text-gray-900">Recent Courses</h2>
                        <a href="{{ route('admin.courses.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">View courses</a>
                    </div>
                </div>

                <div class="divide-y divide-gray-100">
                    @forelse($recentCourses as $course)
                        <div class="px-5 py-4" wire:key="recent-course-{{ $course->id }}">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="font-semibold text-gray-900">{{ $course->name }}</div>
                                    <div class="mt-1 text-sm text-gray-600">{{ $course->institution?->name ?? 'No institution' }}</div>
                                </div>
                                <x-admin.role-badge :role="$course->state->value" />
                            </div>
                            <div class="mt-2 text-sm text-gray-500">Created {{ $course->created_at?->format('Y-m-d') }}</div>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-sm text-gray-500">No courses have been created yet.</div>
                    @endforelse
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Institutions Count</h2>
                </div>

                <div class="px-5 py-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <div class="text-sm font-medium text-gray-500">Active</div>
                            <div class="mt-1 text-3xl font-semibold text-gray-900">{{ $activeInstitutionCount }}</div>
                        </div>
                        <div>
                            <div class="text-sm font-medium text-gray-500">Total</div>
                            <div class="mt-1 text-3xl font-semibold text-gray-900">{{ $totalInstitutionCount }}</div>
                        </div>
                    </div>

                    <div class="mt-6">
                        <x-admin.button :href="route('admin.institutions.create')" variant="secondary">Quick add institution</x-admin.button>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Faculty Count</h2>
                </div>

                <div class="px-5 py-5">
                    <div class="text-sm font-medium text-gray-500">Users with faculty role</div>
                    <div class="mt-1 text-3xl font-semibold text-gray-900">{{ $facultyCount }}</div>
                    <div class="mt-6">
                        <x-admin.button :href="$facultyUsersUrl" variant="secondary">View faculty users</x-admin.button>
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Recent Activity</h2>
                </div>

                <div class="divide-y divide-gray-100">
                    @forelse($recentActivities as $activity)
                        <div class="px-5 py-4" wire:key="activity-{{ $activity->id }}">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="text-sm font-semibold text-gray-900">{{ $activity->log_name ?? 'activity' }}</div>
                                    <div class="mt-1 text-sm text-gray-700">{{ $activity->description }}</div>
                                    <div class="mt-1 text-xs text-gray-500">
                                        Caused by
                                        @if($activity->causer)
                                            {{ $activity->causer->name ?? 'Unknown' }}
                                            @if(isset($activity->causer->email))
                                                ({{ $activity->causer->email }})
                                            @endif
                                        @else
                                            System
                                        @endif
                                    </div>
                                </div>
                                <div class="whitespace-nowrap text-xs text-gray-500">{{ $activity->created_at?->format('Y-m-d H:i') }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-sm text-gray-500">No activity has been recorded yet.</div>
                    @endforelse
                </div>
            </x-admin.card>
        </div>
    </div>
</div>
