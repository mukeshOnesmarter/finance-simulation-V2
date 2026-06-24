<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / CFX</div>
            <h1 class="text-2xl font-semibold text-gray-900">Target Analysis Workspace</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null || $viewerFirm === null || $course === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Target analysis workspace is not available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your course and firm assignment must be active before target analysis can be shown.</p>
                </div>
            </div>
        @elseif(! $canView)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Target analysis workspace is locked until Build Phase disclosure.</h2>
                    <p class="mt-2 text-sm text-gray-600">This private workspace opens after the final Build Phase quarter is closed.</p>
                </div>
            </div>
        @else
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Your firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $viewerFirm->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Disclosure</div>
                        <div class="mt-1 text-sm text-gray-900">Build Phase disclosed</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Mode</div>
                        <div class="mt-1 text-sm text-gray-900">Private draft</div>
                    </div>
                </div>
            </div>

            <div class="rounded-md border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                This draft is private to your team until bid submission.
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <div class="space-y-6">
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-base font-semibold text-gray-900">Select target</h2>
                        </div>
                        <div class="space-y-2 p-4">
                            @forelse($targets as $target)
                                <button
                                    type="button"
                                    wire:click="selectTarget('{{ $target->id }}')"
                                    class="block w-full rounded-md px-3 py-2 text-left text-sm font-medium {{ $selectedTarget?->id === $target->id ? 'bg-indigo-600 text-white' : 'text-gray-700 hover:bg-gray-50' }}"
                                >
                                    {{ $target->name }}
                                </button>
                            @empty
                                <div class="rounded-md bg-gray-50 p-4 text-sm text-gray-600">No rival targets are available for this course.</div>
                            @endforelse
                        </div>
                    </div>

                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-base font-semibold text-gray-900">Existing drafts</h2>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @forelse($drafts as $draft)
                                <button
                                    type="button"
                                    wire:click="selectTarget('{{ $draft->target_firm_id }}')"
                                    class="block w-full px-4 py-3 text-left text-sm hover:bg-gray-50"
                                >
                                    <span class="block font-medium text-gray-900">{{ $draft->targetFirm?->name ?? 'Target firm' }}</span>
                                    <span class="mt-1 block text-xs text-gray-500">Updated {{ $draft->updated_at?->format('Y-m-d H:i') ?? 'not yet' }}</span>
                                </button>
                            @empty
                                <div class="p-4 text-sm text-gray-600">No target drafts yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">{{ $selectedTarget ? 'Analysis for '.$selectedTarget->name : 'Select a rival target' }}</h2>
                            <p class="mt-1 text-sm text-gray-600">
                                @if($selectedDraft !== null)
                                    Last updated {{ $selectedDraft->updated_at?->format('Y-m-d H:i') ?? 'not yet' }}
                                @else
                                    Draft will be created when you save.
                                @endif
                            </p>
                        </div>

                        <form wire:submit.prevent="saveDraft" class="space-y-6 p-6">
                            @if($savedMessage)
                                <div class="rounded-md bg-green-50 p-3 text-sm text-green-800">{{ $savedMessage }}</div>
                            @endif

                            @if($targetSelectionError)
                                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $targetSelectionError }}</div>
                            @endif

                            @error('selectedTargetFirmId')
                                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                            @enderror

                            @error('analysis')
                                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                            @enderror

                            @foreach($sections as $key => $label)
                                <div wire:key="target-analysis-{{ $selectedTarget?->id }}-{{ $key }}">
                                    <label for="target-analysis-{{ $key }}" class="block text-sm font-semibold text-gray-900">{{ $label }}</label>
                                    <textarea
                                        id="target-analysis-{{ $key }}"
                                        wire:model.defer="analysis.{{ $key }}"
                                        maxlength="5000"
                                        rows="5"
                                        class="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                    ></textarea>
                                    <p class="mt-1 text-xs text-gray-500">Maximum 5000 characters.</p>
                                </div>
                            @endforeach

                            <div class="flex justify-end border-t border-gray-100 pt-4">
                                <button
                                    type="submit"
                                    class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-60"
                                    @disabled($selectedTarget === null)
                                >
                                    Save draft
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
