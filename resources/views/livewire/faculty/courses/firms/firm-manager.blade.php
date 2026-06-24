<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }} / Firms</div>
                <h1 class="text-2xl font-semibold text-gray-900">Firm Formation</h1>
            </div>
            <div class="flex flex-wrap gap-3">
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">State</div>
                    <div class="mt-2"><x-admin.role-badge :role="$course->state->value" /></div>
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
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Session code</div>
                    <div class="mt-1 font-mono text-sm font-medium text-gray-900">{{ $course->session_code }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Planned firms</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $course->num_firms }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your faculty role</div>
                    <div class="mt-2"><x-admin.role-badge :role="$currentFacultyRole" /></div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Formation status</div>
                    @if($isLocked)
                        <div class="mt-1 text-sm font-semibold text-gray-700">Read-only / locked</div>
                    @elseif($showPlaceholders)
                        <div class="mt-1 text-sm font-semibold text-indigo-700">Available soon</div>
                    @else
                        <div class="mt-1 text-sm font-semibold text-gray-600">Awaiting invitation phase</div>
                    @endif
                </div>
            </div>
        </x-admin.card>

        @if($firmSizeSettings['min'] !== null || $firmSizeSettings['max'] !== null)
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Firm Size Guidance</h2>
                </div>
                <div class="grid gap-4 p-6 sm:grid-cols-2">
                    @if($firmSizeSettings['min'] !== null)
                        <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Soft warning: recommended minimum firm size is {{ $firmSizeSettings['min'] }} students.
                        </div>
                    @endif
                    @if($firmSizeSettings['max'] !== null)
                        <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                            Soft warning: recommended maximum firm size is {{ $firmSizeSettings['max'] }} students.
                        </div>
                    @endif
                </div>
            </x-admin.card>
        @endif

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Firms</h2>
            </div>
            @if($course->firms->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No firms have been created for this course yet.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Number</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">State</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Active members</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Members</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($course->firms as $firm)
                                <tr wire:key="faculty-firm-manager-firm-{{ $firm->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $firm->name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $firm->firm_number }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.role-badge :role="$firm->state->value" /></td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $firm->teamMembers->count() }}</td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        @if($firm->teamMembers->isEmpty())
                                            <span class="font-medium text-gray-500">Empty firm</span>
                                        @else
                                            <div class="space-y-2">
                                                @foreach($firm->teamMembers as $member)
                                                    <div class="flex items-center justify-between gap-3" wire:key="faculty-firm-manager-member-{{ $member->id }}">
                                                        <div>
                                                            {{ $member->user?->name ?? 'Unknown student' }}
                                                            <span class="text-gray-500">{{ $member->user?->email }}</span>
                                                        </div>
                                                        @if($canCreateFirms)
                                                            <button type="button" wire:click="removeMember({{ $member->id }})" class="text-xs font-semibold text-red-700 hover:text-red-900">Remove</button>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm">
                                        @if($canCreateFirms && $firm->teamMembers->isEmpty())
                                            <button type="button" wire:click="deleteEmptyFirm('{{ $firm->id }}')" class="font-semibold text-red-700 hover:text-red-900">Delete empty firm</button>
                                        @elseif($firm->teamMembers->isNotEmpty())
                                            <span class="text-gray-500">Not empty</span>
                                        @else
                                            <span class="text-gray-500">Locked</span>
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
                <h2 class="text-lg font-semibold text-gray-900">Unassigned Enrolled Students</h2>
            </div>
            @if($unassignedEnrollments->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No enrolled students are waiting for firm assignment.</div>
            @else
                <div class="divide-y divide-gray-200">
                    @foreach($unassignedEnrollments as $enrollment)
                        <div class="flex items-center justify-between px-6 py-4" wire:key="faculty-firm-manager-enrollment-{{ $enrollment->id }}">
                            <div>
                                <div class="text-sm font-medium text-gray-900">{{ $enrollment->user?->name ?? 'Pending student account' }}</div>
                                <div class="text-xs text-gray-500">{{ $enrollment->user?->email ?? 'No user linked yet' }}</div>
                            </div>
                            <x-admin.role-badge :role="$enrollment->state->value" />
                        </div>
                    @endforeach
                </div>
            @endif
        </x-admin.card>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Create Firm</h2>
                </div>
                <form wire:submit="createFirm" class="space-y-5 p-6">
                    <div class="text-sm text-gray-600">Create firm form placeholder is active for this phase. Member changes outside creation come later.</div>

                    <div>
                        <label for="firmName" class="block text-sm font-medium text-gray-700">Firm name</label>
                        <input
                            id="firmName"
                            type="text"
                            wire:model="firmName"
                            @disabled(! $canCreateFirms)
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500 sm:text-sm"
                        />
                        @error('firmName') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                    </div>

                    <div>
                        <div class="text-sm font-medium text-gray-700">Initial members</div>
                        @if($unassignedEnrollments->isEmpty())
                            <div class="mt-2 rounded-md border border-dashed border-gray-300 px-4 py-3 text-sm text-gray-500">No enrolled unassigned students are available for initial assignment.</div>
                        @else
                            <div class="mt-2 max-h-56 space-y-2 overflow-y-auto rounded-md border border-gray-200 p-3">
                                @foreach($unassignedEnrollments as $enrollment)
                                    <label class="flex items-start gap-3 text-sm text-gray-700" wire:key="faculty-firm-manager-create-member-{{ $enrollment->id }}">
                                        <input
                                            type="checkbox"
                                            wire:model="initialMemberEnrollmentIds"
                                            value="{{ $enrollment->id }}"
                                            @disabled(! $canCreateFirms || $enrollment->user_id === null)
                                            class="mt-1 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:bg-gray-100"
                                        />
                                        <span>
                                            <span class="font-medium text-gray-900">{{ $enrollment->user?->name ?? 'Pending student account' }}</span>
                                            <span class="block text-xs text-gray-500">{{ $enrollment->user?->email ?? 'No user linked yet' }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                        @error('initialMemberEnrollmentIds') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                        @error('initialMemberEnrollmentIds.*') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                    </div>

                    <div class="flex items-center justify-between gap-4">
                        @if($canCreateFirms)
                            <div class="text-xs text-gray-500">Creates the firm and assigns selected enrolled students transactionally.</div>
                            <x-admin.button type="submit">Create firm</x-admin.button>
                        @elseif($isLocked)
                            <div class="text-sm font-medium text-gray-600">Firm creation is locked for this course state.</div>
                        @else
                            <div class="text-sm font-medium text-gray-600">Firm creation becomes available after student invitations begin.</div>
                        @endif
                    </div>
                </form>
            </x-admin.card>
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Member Assignment</h2>
                </div>
                <form wire:submit="addMember" class="space-y-5 p-6">
                    <div class="text-sm text-gray-600">Add an enrolled, unassigned student to an existing firm. Removal controls are shown beside active members.</div>

                    <div>
                        <label for="addMemberFirmId" class="block text-sm font-medium text-gray-700">Firm</label>
                        <select id="addMemberFirmId" wire:model="addMemberFirmId" @disabled(! $canCreateFirms) class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500 sm:text-sm">
                            <option value="">Select firm</option>
                            @foreach($course->firms as $firm)
                                <option value="{{ $firm->id }}">{{ $firm->name }}</option>
                            @endforeach
                        </select>
                        @error('addMemberFirmId') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                    </div>

                    <div>
                        <label for="addMemberEnrollmentId" class="block text-sm font-medium text-gray-700">Student</label>
                        <select id="addMemberEnrollmentId" wire:model="addMemberEnrollmentId" @disabled(! $canCreateFirms) class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500 sm:text-sm">
                            <option value="">Select enrolled student</option>
                            @foreach($unassignedEnrollments as $enrollment)
                                @if($enrollment->user_id !== null)
                                    <option value="{{ $enrollment->id }}">{{ $enrollment->user?->name }} - {{ $enrollment->user?->email }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('addMemberEnrollmentId') <div class="mt-1 text-sm text-red-600">{{ $message }}</div> @enderror
                    </div>

                    <div class="flex items-center justify-between gap-4">
                        @if($canCreateFirms)
                            <div class="text-xs text-gray-500">Moves the selected enrollment to ASSIGNED and creates an active firm member record.</div>
                            <x-admin.button type="submit">Add member</x-admin.button>
                        @elseif($isLocked)
                            <div class="text-sm font-medium text-gray-600">Member assignment is locked for this course state.</div>
                        @else
                            <div class="text-sm font-medium text-gray-600">Member assignment becomes available after student invitations begin.</div>
                        @endif
                    </div>
                </form>
            </x-admin.card>
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4"><h2 class="text-lg font-semibold text-gray-900">Lock Firms</h2></div>
                <div class="space-y-4 p-6">
                    @if($canLockFirms)
                        <div class="text-sm text-gray-600">Lock firm assignments once every enrolled student has been assigned. This freezes firm composition for later deployment steps.</div>
                        @error('lockFirms') <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror
                        <x-admin.button type="button" wire:click="lockFirms">Lock firms</x-admin.button>
                    @elseif($isLocked)
                        <div class="rounded-md border border-gray-200 bg-gray-50 p-4 text-sm font-medium text-gray-700">Firm assignments are locked and read-only.</div>
                    @else
                        <div class="text-sm font-medium text-gray-600">Firm locking becomes available after student invitations begin.</div>
                    @endif
                </div>
            </x-admin.card>
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4"><h2 class="text-lg font-semibold text-gray-900">Deploy to Students</h2></div>
                <div class="space-y-4 p-6">
                    @if($canDeployToStudents)
                        <div class="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Students will be notified that the course is now accessible. This action cannot be undone.</div>
                        @error('deployToStudents') <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div> @enderror
                        <x-admin.button type="button" wire:click="deployToStudents" wire:loading.attr="disabled" wire:target="deployToStudents">
                            <span wire:loading.remove wire:target="deployToStudents">Deploy to students</span>
                            <span wire:loading wire:target="deployToStudents">Deploying...</span>
                        </x-admin.button>
                    @elseif($isDeployedToStudents)
                        <div class="rounded-md border border-green-200 bg-green-50 p-4 text-sm font-medium text-green-800">Course has been deployed to students.</div>
                    @else
                        <div class="px-0 py-2 text-sm text-gray-600">Deploy-to-students becomes available after firm assignments are locked.</div>
                    @endif
                </div>
            </x-admin.card>
        </div>
    </div>
</div>




