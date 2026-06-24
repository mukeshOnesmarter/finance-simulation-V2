<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Industry</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="industry" :course="$course" />

        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-gray-900">Industry configuration</h2>
                    <p class="text-sm text-gray-600">Set course-level industry assumptions for {{ $course->name }}.</p>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $course->state->value }}</p>
                </div>

                <div class="grid gap-6 md:grid-cols-3">
                    <div>
                        <label for="gdp_growth" class="block text-sm font-medium text-gray-700">GDP growth</label>
                        <input id="gdp_growth" type="number" step="0.01" wire:model="gdp_growth" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('gdp_growth') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="gdp_drift" class="block text-sm font-medium text-gray-700">GDP drift</label>
                        <input id="gdp_drift" type="number" step="0.01" wire:model="gdp_drift" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        @error('gdp_drift') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="demand_profile" class="block text-sm font-medium text-gray-700">Demand profile</label>
                        <select id="demand_profile" wire:model="demand_profile" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            @foreach($demandProfiles as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('demand_profile') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="rounded-md border border-dashed border-gray-300 bg-gray-50 p-4">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Pre-history placeholder</h3>
                            <p class="mt-1 text-sm text-gray-600">Record that pre-history generation was requested for this course. No engine work or jobs run in this step.</p>
                            @if($prehistoryRequested)
                                <p class="mt-2 text-sm font-medium text-emerald-700">Pre-history placeholder requested.</p>
                            @endif
                        </div>
                        <x-admin.button type="button" variant="secondary" wire:click="requestPrehistory">Generate Pre-history</x-admin.button>
                    </div>
                </div>

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    This step updates industry configuration and course state only. Faculty assignment, deployment, firms, notifications, queue jobs, and engine processing are configured later.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.wizard.decisions', $course)">Back</x-admin.button>
                    <x-admin.button type="submit">Save and continue</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>
