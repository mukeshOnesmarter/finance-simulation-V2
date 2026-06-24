<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / Decisions</div>
            <h1 class="text-2xl font-semibold text-gray-900">Decision Workspace</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">Quarter {{ $quarter->quarter_number }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $firm->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter state</div>
                    <div class="mt-2">
                        <span class="inline-flex items-center rounded-md bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-700/10">{{ $quarter->state->value }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Decision Categories</h2>
                <p class="mt-1 text-sm text-gray-600">Enter decisions for each enabled category. Drafts and submissions stay editable until the quarter is closed.</p>
            </div>

            @if($enabledCategories->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No decision categories are enabled for this quarter yet.</div>
            @else
                <div class="border-b border-gray-200 px-6 pt-4">
                    <nav class="flex flex-wrap gap-2" aria-label="Decision categories">
                        @foreach($enabledCategories as $enablement)
                            @php($category = $enablement->scenarioDecisionCategory)
                            <button type="button" class="rounded-t-md border border-b-0 border-gray-200 bg-gray-50 px-4 py-2 text-sm font-semibold text-gray-700" wire:key="student-decision-tab-{{ $enablement->id }}">
                                {{ $category?->display_name ?? $category?->code ?? 'Decision category' }}
                            </button>
                        @endforeach
                    </nav>
                </div>

                <div class="divide-y divide-gray-200">
                    @foreach($enabledCategories as $enablement)
                        @php($category = $enablement->scenarioDecisionCategory)
                        @php($categoryCode = $category?->code)
                        @php($fields = data_get($category?->input_fields, 'fields', []))
                        @php($decisionRow = $categoryCode ? $decisionRows->get($categoryCode) : null)
                        <div class="px-6 py-4" wire:key="student-decision-status-{{ $enablement->id }}">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <div class="text-sm font-semibold text-gray-900">{{ $category?->display_name ?? $category?->code ?? 'Decision category' }}</div>
                                    <div class="mt-1 text-xs text-gray-500">{{ $category?->code }}</div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if($decisionRow?->submitted_at)
                                        <span class="inline-flex w-fit rounded-md bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700 ring-1 ring-inset ring-emerald-700/10">Submitted</span>
                                    @elseif($decisionRow)
                                        <span class="inline-flex w-fit rounded-md bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-700/10">Draft saved</span>
                                    @else
                                        <span class="inline-flex w-fit rounded-md bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700">Not saved</span>
                                    @endif

                                    @if($enablement->read_only)
                                        <span class="inline-flex w-fit rounded-md bg-amber-50 px-2 py-1 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-700/10">Read only</span>
                                    @endif
                                </div>
                            </div>

                            @if($categoryCode)
                                @error('decisionValues.'.$categoryCode)
                                    <p class="mt-3 text-sm font-medium text-red-600">{{ $message }}</p>
                                @enderror
                            @endif

                            @if(count($fields) > 0)
                                <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                    @foreach($fields as $field)
                                        @php($fieldKey = $field['key'] ?? '')
                                        <x-student.decision-field :field="$field" :parameter-defaults="$scenarioParameterDefaults" :model-path="'decisionValues.'.$categoryCode.'.'.$fieldKey" />
                                    @endforeach
                                </div>
                            @else
                                <p class="mt-3 text-sm text-gray-600">Decision input fields for this category will be added in the next Phase 4 tasks.</p>
                            @endif

                            @if($categoryCode && ! $enablement->read_only && count($fields) > 0)
                                <div class="mt-5 flex flex-wrap gap-3">
                                    <button type="button" wire:click="saveDraft('{{ $categoryCode }}')" wire:loading.attr="disabled" wire:target="saveDraft('{{ $categoryCode }}')" class="rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50 disabled:opacity-60">
                                        Save changes
                                    </button>
                                    <button type="button" wire:click="submitDecision('{{ $categoryCode }}')" wire:loading.attr="disabled" wire:target="submitDecision('{{ $categoryCode }}')" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-60">
                                        Submit final
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
