<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Faculty</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="faculty" :course="$course" />

        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-gray-900">Faculty selection</h2>
                    <p class="text-sm text-gray-600">Assign primary and optional co-faculty for {{ $course->name }}.</p>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $course->state->value }}</p>
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <label for="primary_faculty_user_id" class="block text-sm font-medium text-gray-700">Primary faculty</label>
                        <select id="primary_faculty_user_id" wire:model="primary_faculty_user_id" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Select primary faculty</option>
                            @foreach($facultyUsers as $facultyUser)
                                <option value="{{ $facultyUser->id }}">{{ $facultyUser->name }} - {{ $facultyUser->email }}</option>
                            @endforeach
                        </select>
                        @error('primary_faculty_user_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="co_faculty_user_ids" class="block text-sm font-medium text-gray-700">Co-faculty</label>
                        <select id="co_faculty_user_ids" wire:model="co_faculty_user_ids" multiple size="8" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach($facultyUsers as $facultyUser)
                                <option value="{{ $facultyUser->id }}">{{ $facultyUser->name }} - {{ $facultyUser->email }}</option>
                            @endforeach
                        </select>
                        <p class="mt-2 text-xs text-gray-500">Hold Ctrl or Cmd to select more than one co-faculty member.</p>
                        @error('co_faculty_user_ids') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @error('co_faculty_user_ids.*') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    This step updates course faculty assignment data and course state only. Deployment, notifications, firms, dashboards, and engine processing are configured later.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.wizard.industry', $course)">Back</x-admin.button>
                    <x-admin.button type="submit">Save and continue</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>

