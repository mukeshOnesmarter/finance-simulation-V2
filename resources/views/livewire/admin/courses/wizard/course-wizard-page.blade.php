<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Courses / Wizard</div>
            <h1 class="text-2xl font-semibold text-gray-900">{{ $currentStep->label() }}</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <livewire:admin.courses.wizard.wizard-progress :current-step="$currentStep->value" :course="$course" />

        <x-admin.card>
            <div class="p-6 space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">{{ $currentStep->label() }}</h2>
                <p class="text-sm text-gray-600">
                    This wizard step is reserved for Phase 2 Batch 2 implementation. Step save logic will be added in later tasks.
                </p>
                @if($course)
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        <div>
                            <dt class="font-medium text-gray-500">Course</dt>
                            <dd class="mt-1 text-gray-900">{{ $course->name }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium text-gray-500">Current state</dt>
                            <dd class="mt-1 text-gray-900">{{ $course->state->value }}</dd>
                        </div>
                    </dl>
                @endif
            </div>
        </x-admin.card>
    </div>
</div>
