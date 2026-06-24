<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">Decisions</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress current-step="decisions" :course="$course" />

        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                <div class="space-y-1">
                    <h2 class="text-lg font-semibold text-gray-900">Decision enablement matrix</h2>
                    <p class="text-sm text-gray-600">Configure which scenario decision categories are available for each quarter in {{ $course->name }}.</p>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $course->state->value }}</p>
                </div>

                @if(empty($quarters) || empty($categories))
                    <div class="rounded-md bg-amber-50 p-4 text-sm text-amber-900">
                        Configure course quarters and scenario decision categories before saving this step.
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="sticky left-0 z-10 bg-gray-50 px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Decision category</th>
                                    @foreach($quarters as $quarter)
                                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Q{{ $quarter['quarter_number'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($categories as $category)
                                    <tr wire:key="decision-category-{{ $category['id'] }}">
                                        <th class="sticky left-0 z-10 bg-white px-4 py-4 text-left align-top">
                                            <div class="font-semibold text-gray-900">{{ $category['display_name'] }}</div>
                                            <div class="mt-1 text-xs text-gray-500">{{ $category['code'] }}</div>
                                        </th>
                                        @foreach($quarters as $quarter)
                                            @php
                                                $enabledModel = 'matrix.'.$quarter['quarter_number'].'.'.$category['id'].'.enabled';
                                                $readOnlyModel = 'matrix.'.$quarter['quarter_number'].'.'.$category['id'].'.read_only';
                                                $label = $category['display_name'].' Q'.$quarter['quarter_number'];
                                            @endphp
                                            <td class="px-4 py-4 align-top" wire:key="decision-cell-{{ $quarter['quarter_number'] }}-{{ $category['id'] }}">
                                                <x-admin.decision-matrix-cell :enabled-model="$enabledModel" :read-only-model="$readOnlyModel" :label="$label" />
                                                @error($enabledModel) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                                @error($readOnlyModel) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="rounded-md bg-blue-50 p-4 text-sm text-blue-900">
                    This step creates or updates decision enablement rows only. Industry settings, faculty assignment, deployment, firms, notifications, and engine processing are configured later.
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.courses.wizard.quarters', $course)">Back</x-admin.button>
                    @if(! empty($quarters) && ! empty($categories))
                        <x-admin.button type="submit">Save and continue</x-admin.button>
                    @endif
                </div>
            </form>
        </x-admin.card>
    </div>
</div>

