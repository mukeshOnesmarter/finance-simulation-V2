<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Quarters</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="quarters" :course="$course" />

        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-gray-900">Quarter schedule</h2>
                    <p class="text-sm text-gray-600">Configure one row for each quarter in {{ $course->name }}.</p>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Start date</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">End date</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Decision deadline</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Certification deadline</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($quarters as $index => $quarter)
                                <tr wire:key="quarter-row-{{ $quarter['quarter_number'] }}">
                                    <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">
                                        Q{{ $quarter['quarter_number'] }}
                                        <input type="hidden" wire:model="quarters.{{ $index }}.quarter_number">
                                        @error('quarters.'.$index.'.quarter_number') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="px-4 py-4">
                                        <input type="date" wire:model="quarters.{{ $index }}.start_date" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        @error('quarters.'.$index.'.start_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="px-4 py-4">
                                        <input type="date" wire:model="quarters.{{ $index }}.end_date" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        @error('quarters.'.$index.'.end_date') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="px-4 py-4">
                                        <input type="datetime-local" wire:model="quarters.{{ $index }}.decision_deadline_at" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        @error('quarters.'.$index.'.decision_deadline_at') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                    <td class="px-4 py-4">
                                        <input type="datetime-local" wire:model="quarters.{{ $index }}.certification_deadline_at" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                        @error('quarters.'.$index.'.certification_deadline_at') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    This step creates or updates quarter schedule rows only. Decisions, industry settings, faculty assignment, deployment, and firms are configured later.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.index')">Cancel</x-admin.button>
                    <x-admin.button type="submit">Save and continue</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>
