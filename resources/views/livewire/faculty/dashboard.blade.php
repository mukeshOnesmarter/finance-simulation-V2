<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Faculty</div>
            <h1 class="text-2xl font-semibold text-gray-900">Faculty Dashboard</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="text-lg font-semibold text-gray-900">My Courses</h2>
                        <a href="{{ route('faculty.courses.index') }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">View courses</a>
                    </div>
                </div>
                <div class="px-5 py-5">
                    <div class="text-sm font-medium text-gray-500">Assigned courses</div>
                    <div class="mt-1 text-3xl font-semibold text-gray-900">{{ $assignedCoursesCount }}</div>
                    <p class="mt-3 text-sm text-gray-600">Only courses where you are assigned as faculty are included.</p>
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Recent Notifications</h2>
                </div>
                <div class="divide-y divide-gray-100">
                    @forelse($recentNotifications as $notification)
                        <div class="px-5 py-4" wire:key="faculty-notification-{{ $notification->id }}">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="text-sm font-semibold text-gray-900">{{ $notification->data['title'] ?? $notification->data['message'] ?? 'Notification' }}</div>
                                    @if(isset($notification->data['message']) && ($notification->data['title'] ?? null) !== $notification->data['message'])
                                        <div class="mt-1 text-sm text-gray-700">{{ $notification->data['message'] }}</div>
                                    @endif
                                    <div class="mt-1 text-xs text-gray-500">{{ $notification->created_at?->format('Y-m-d H:i') }}</div>
                                </div>
                                <button type="button" wire:click="markNotificationAsRead('{{ $notification->id }}')" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">Mark read</button>
                            </div>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-sm text-gray-500">No unread notifications.</div>
                    @endforelse
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Pending Actions</h2>
                </div>
                <div class="divide-y divide-gray-100">
                    @forelse($pendingActionCourses as $item)
                        <div class="px-5 py-4" wire:key="pending-action-{{ $item['course']->id }}">
                            <div class="flex items-start justify-between gap-4">
                                <div>
                                    <div class="font-semibold text-gray-900">{{ $item['course']->name }}</div>
                                    <div class="mt-1 text-sm text-gray-700">{{ $item['action']->label }}</div>
                                    <div class="mt-1 text-sm text-gray-500">{{ $item['action']->description }}</div>
                                </div>
                                <x-admin.role-badge :role="$item['action']->status" />
                            </div>
                            @if($item['action']->routeName)
                                <div class="mt-3">
                                    <a href="{{ route($item['action']->routeName, $item['action']->routeParameters ?? []) }}" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">Open action</a>
                                </div>
                            @else
                                <div class="mt-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Coming soon</div>
                            @endif
                        </div>
                    @empty
                        <div class="px-5 py-8 text-sm text-gray-500">No pending faculty actions.</div>
                    @endforelse
                </div>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Recent Activity</h2>
                </div>
                <div class="divide-y divide-gray-100">
                    @forelse($recentActivities as $activity)
                        <div class="px-5 py-4" wire:key="faculty-activity-{{ $activity->id }}">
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
                        <div class="px-5 py-8 text-sm text-gray-500">No recent activity for your assigned courses.</div>
                    @endforelse
                </div>
            </x-admin.card>
        </div>
    </div>
</div>

