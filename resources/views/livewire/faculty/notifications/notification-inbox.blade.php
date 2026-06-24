<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Faculty / Notifications</div>
            <h1 class="text-2xl font-semibold text-gray-900">Notifications</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <x-admin.card>
            <div class="flex flex-col gap-4 border-b border-gray-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Notification Inbox</h2>
                    <p class="mt-1 text-sm text-gray-600">Course deployment and faculty workflow notices will appear here.</p>
                </div>

                <x-admin.button type="button" wire:click="markAllAsRead">
                    Mark all as read
                </x-admin.button>
            </div>

            <div class="divide-y divide-gray-100">
                @forelse($notifications as $notification)
                    @php
                        $courseId = $notification->data['course_id'] ?? null;
                        $course = $courseId ? $courses->get($courseId) : null;
                        $courseLabel = $course?->name ?? ($courseId ? 'Course unavailable' : ($notification->data['course_name'] ?? 'Course unavailable'));
                        $isUnread = is_null($notification->read_at);
                    @endphp

                    <div class="px-5 py-4 {{ $isUnread ? 'bg-indigo-50/50' : 'bg-white' }}" wire:key="notification-{{ $notification->id }}">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-gray-900">
                                        {{ str_contains($notification->type, 'CourseDeployedToFaculty') ? 'Course deployed to faculty' : class_basename($notification->type) }}
                                    </span>
                                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $isUnread ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-100 text-gray-700' }}">
                                        {{ $isUnread ? 'Unread' : 'Read' }}
                                    </span>
                                </div>

                                <div class="mt-1 text-base font-semibold text-gray-900">
                                    {{ $courseLabel }}
                                </div>

                                <div class="mt-1 text-sm text-gray-700">
                                    {{ $notification->data['message'] ?? 'No message provided.' }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $notification->created_at?->format('Y-m-d H:i') }}
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-3">
                                <button type="button" wire:click="toggleDetails('{{ $notification->id }}')" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">
                                    {{ $expandedNotificationId === $notification->id ? 'Hide details' : 'Show details' }}
                                </button>

                                @if($isUnread)
                                    <button type="button" wire:click="markAsRead('{{ $notification->id }}')" class="text-sm font-semibold text-indigo-700 hover:text-indigo-900">
                                        Mark read
                                    </button>
                                @endif
                            </div>
                        </div>

                        @if($expandedNotificationId === $notification->id)
                            <div class="mt-4 rounded-md border border-gray-200 bg-white p-4">
                                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-4">
                                    <div>
                                        <dt class="font-medium text-gray-500">Course</dt>
                                        <dd class="mt-1 text-gray-900">{{ $courseLabel }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-gray-500">Institution</dt>
                                        <dd class="mt-1 text-gray-900">{{ $course?->institution?->name ?? $notification->data['institution'] ?? 'Unknown institution' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-gray-500">Scenario</dt>
                                        <dd class="mt-1 text-gray-900">{{ $course?->scenario?->name ?? $notification->data['scenario'] ?? 'Unknown scenario' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-gray-500">Session code</dt>
                                        <dd class="mt-1 font-mono text-gray-900">{{ $notification->data['session_code'] ?? 'Not provided' }}</dd>
                                    </div>
                                    <div>
                                        <dt class="font-medium text-gray-500">Join code</dt>
                                        <dd class="mt-1 font-mono text-gray-900">{{ $notification->data['join_code'] ?? 'Not provided' }}</dd>
                                    </div>
                                </dl>
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-10 text-sm text-gray-500">No notifications yet.</div>
                @endforelse
            </div>

            @if($notifications->hasPages())
                <div class="border-t border-gray-200 px-5 py-4">
                    {{ $notifications->links() }}
                </div>
            @endif
        </x-admin.card>
    </div>
</div>


