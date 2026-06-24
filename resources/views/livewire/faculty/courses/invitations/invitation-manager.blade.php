<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Invitations</div>
                <h1 class="text-2xl font-semibold text-gray-900">Invitation Management</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Institution</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->institution?->name ?? 'Not assigned' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->scenario?->name ?? 'Not assigned' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Enrollment Status</h2>
            </div>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($enrollmentCounts as $state => $count)
                <x-admin.card wire:key="enrollment-count-{{ $state }}">
                    <div class="p-5">
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ str_replace('_', ' ', ucfirst(strtolower($state))) }}</div>
                        <div class="mt-2 text-3xl font-semibold text-gray-900">{{ $count }}</div>
                    </div>
                </x-admin.card>
            @endforeach
        </x-admin.card>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Single invitation</h2>
                </div>
                <form wire:submit="sendInvitation" class="space-y-4 p-6">
                    <x-admin.form-field label="Email" for="email" :error="$errors->first('email')">
                        <input id="email" type="email" wire:model="email" placeholder="student@example.edu" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500" />
                    </x-admin.form-field>

                    <x-admin.button type="submit">Send invitation</x-admin.button>
                    <p class="text-sm text-gray-600">Sends one queued student invitation and creates an invited enrollment record.</p>
                </form>
            </x-admin.card>

            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Bulk CSV import</h2>
                </div>
                <form wire:submit="importCsv" class="space-y-4 p-6">
                    <x-admin.form-field label="CSV file" for="csvFile" :error="$errors->first('csvFile')">
                        <input id="csvFile" type="file" wire:model="csvFile" accept=".csv,text/csv,text/plain" class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200" />
                    </x-admin.form-field>

                    <x-admin.button type="submit">Upload CSV</x-admin.button>
                    <p class="text-sm text-gray-600">Upload up to 500 rows with an email column and optional name column.</p>
                </form>
            </x-admin.card>
        </div>

        @if($importResult)
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Import results</h2>
                </div>
                <div class="space-y-4 p-6">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="rounded-md bg-green-50 p-4 text-sm text-green-800">Created: {{ $importResult['created'] }}</div>
                        <div class="rounded-md bg-amber-50 p-4 text-sm text-amber-800">Skipped: {{ $importResult['skipped'] }}</div>
                        <div class="rounded-md bg-red-50 p-4 text-sm text-red-800">Errors: {{ $importResult['errors'] }}</div>
                    </div>

                    @if(! empty($importResult['messages']))
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Type</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Row</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Email</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Message</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white">
                                    @foreach($importResult['messages'] as $message)
                                        <tr wire:key="import-message-{{ $loop->index }}">
                                            <td class="whitespace-nowrap px-4 py-2 text-sm text-gray-700">{{ $message['type'] }}</td>
                                            <td class="whitespace-nowrap px-4 py-2 text-sm text-gray-700">{{ $message['row_number'] ?? 'File' }}</td>
                                            <td class="whitespace-nowrap px-4 py-2 text-sm text-gray-700">{{ $message['email'] ?? 'N/A' }}</td>
                                            <td class="px-4 py-2 text-sm text-gray-700">{{ $message['message'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </x-admin.card>
        @endif

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Invitations</h2>
            </div>

            @if($invitations->isEmpty())
                <div class="px-6 py-10 text-center text-sm text-gray-500">No invitations have been created for this course yet.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Email</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Sent</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Expires</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Used</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Superseded</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Sent by</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Created</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($invitations as $invitation)
                                <tr wire:key="faculty-invitation-{{ $invitation->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">{{ $invitation->email }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $invitation->sent_at?->format('Y-m-d H:i') ?? 'Not sent' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $invitation->expires_at?->format('Y-m-d H:i') ?? 'Not set' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $invitation->used_at?->format('Y-m-d H:i') ?? 'Not used' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $invitation->superseded_at?->format('Y-m-d H:i') ?? 'Not superseded' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$this->invitationStatus($invitation)" /></td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">
                                        {{ $invitation->sentByFaculty?->name ?? 'System' }}
                                        @if($invitation->sentByFaculty?->email)
                                            <div class="text-xs text-gray-500">{{ $invitation->sentByFaculty->email }}</div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $invitation->created_at?->format('Y-m-d H:i') }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">
                                        @if($this->invitationStatus($invitation) === 'expired')
                                            <button type="button" wire:click="resendExpiredInvitation({{ $invitation->id }})" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Resend</button>
                                        @else
                                            <span class="text-xs text-gray-400">Not available</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($invitations->hasPages())
                    <div class="border-t border-gray-200 px-6 py-4">
                        {{ $invitations->links() }}
                    </div>
                @endif
            @endif
        </x-admin.card>


        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Recent Invitation Activity</h2>
            </div>

            @if($recentActivities->isEmpty())
                <div class="px-6 py-8 text-sm text-gray-500">No recent invitation or enrollment activity yet.</div>
            @else
                <div class="divide-y divide-gray-200">
                    @foreach($recentActivities as $activity)
                        <div class="px-6 py-4" wire:key="invitation-activity-{{ $activity->id }}">
                            <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <div class="text-sm font-medium text-gray-900">{{ $activity->description }}</div>
                                    <div class="text-xs text-gray-500">{{ $activity->log_name }} ? {{ $activity->created_at?->format('Y-m-d H:i') }}</div>
                                </div>
                                <div class="text-sm text-gray-600">
                                    {{ $activity->causer?->name ?? 'System' }}
                                    @if($activity->causer?->email)
                                        <span class="text-xs text-gray-500">{{ $activity->causer->email }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.card>
    </div>
</div>
