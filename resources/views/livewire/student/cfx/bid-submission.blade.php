<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / CFX</div>
            <h1 class="text-2xl font-semibold text-gray-900">Bid Submission</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null || $biddingFirm === null || $course === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Bid submission is not available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your course and firm assignment must be active before bid submission can be shown.</p>
                </div>
            </div>
        @elseif(! $canSubmit && ! $isLocked)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Bid submission is available only during the final Adversarial Phase quarter.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your team can submit or revise its bid once that quarter is open.</p>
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
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Bidding firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $biddingFirm->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $submissionQuarter ? 'Q'.$submissionQuarter->quarter_number : 'Final Adversarial Phase' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $isLocked ? 'Locked' : ($existingBid ? 'Submitted' : 'Draft') }}</div>
                    </div>
                </div>
            </div>

            @if($isLocked)
                <div class="rounded-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700">
                    This bid was locked {{ $existingBid->locked_at?->format('Y-m-d H:i') ?? 'after submission' }} and can no longer be edited.
                </div>
            @elseif($existingBid)
                <div class="rounded-md border border-indigo-200 bg-indigo-50 px-4 py-3 text-sm text-indigo-900">
                    Existing submitted bid loaded. You can revise it until bids are locked.
                </div>
            @endif

            @if($existingBid)
                <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h2 class="text-base font-semibold text-gray-900">Submitted bid summary</h2>
                    </div>
                    <div class="grid gap-4 p-6 text-sm sm:grid-cols-3">
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Target</div>
                            <div class="mt-1 font-medium text-gray-900">{{ $existingBid->targetFirm?->name ?? 'No bid' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Bid amount</div>
                            <div class="mt-1 font-medium text-gray-900">{{ $existingBid->bid_amount === null ? 'No bid' : number_format((float) $existingBid->bid_amount, 2) }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Financing</div>
                            <div class="mt-1 font-medium text-gray-900">{{ $existingBid->financing_method ? ucfirst($existingBid->financing_method) : 'No bid' }}</div>
                        </div>
                    </div>
                    <div class="grid gap-4 border-t border-gray-100 p-6 text-sm lg:grid-cols-2">
                        <div>
                            <div class="font-semibold text-gray-900">Weakness Signals</div>
                            <p class="mt-1 text-gray-700">{{ $existingBid->reasoning_weakness_signals ?? 'No bid reasoning provided.' }}</p>
                        </div>
                        <div>
                            <div class="font-semibold text-gray-900">Hidden Value</div>
                            <p class="mt-1 text-gray-700">{{ $existingBid->reasoning_hidden_value ?? 'No bid reasoning provided.' }}</p>
                        </div>
                        <div>
                            <div class="font-semibold text-gray-900">Accounting Elections</div>
                            <p class="mt-1 text-gray-700">{{ $existingBid->reasoning_accounting_elections ?? 'No bid reasoning provided.' }}</p>
                        </div>
                        <div>
                            <div class="font-semibold text-gray-900">Valuation Method and Assumptions</div>
                            <p class="mt-1 text-gray-700">{{ $existingBid->reasoning_valuation_method ?? 'No bid reasoning provided.' }}</p>
                        </div>
                    </div>
                </div>
            @endif

            <div class="grid gap-6 lg:grid-cols-3">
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
                                @disabled($isLocked)
                            >
                                {{ $target->name }}
                            </button>
                        @empty
                            <div class="rounded-md bg-gray-50 p-4 text-sm text-gray-600">No rival targets are available for this course.</div>
                        @endforelse
                    </div>
                </div>

                <div class="lg:col-span-2">
                    <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h2 class="text-lg font-semibold text-gray-900">{{ $selectedTarget ? 'Bid for '.$selectedTarget->name : 'Select a rival target' }}</h2>
                            <p class="mt-1 text-sm text-gray-600">
                                @if($existingBid?->submitted_at)
                                    Last submitted {{ $existingBid->submitted_at?->format('Y-m-d H:i') }}
                                @else
                                    Submit the final Adversarial Phase acquisition bid.
                                @endif
                            </p>
                        </div>

                        <form wire:submit.prevent="submitBid" class="space-y-6 p-6">
                            @if($savedMessage)
                                <div class="rounded-md bg-green-50 p-3 text-sm text-green-800">{{ $savedMessage }}</div>
                            @endif

                            @error('selectedTargetFirmId')
                                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                            @enderror

                            @error('submission')
                                <div class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</div>
                            @enderror

                            <div class="grid gap-6 sm:grid-cols-2">
                                <div>
                                    <label for="cfx-bid-amount" class="block text-sm font-semibold text-gray-900">Bid amount</label>
                                    <input
                                        wire:key="bid-amount-{{ $selectedTarget?->id }}"
                                        id="cfx-bid-amount"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        wire:model.defer="bidAmount"
                                        class="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        @disabled($isLocked)
                                    >
                                </div>

                                <div>
                                    <label for="cfx-financing-method" class="block text-sm font-semibold text-gray-900">Financing method</label>
                                    <select
                                        wire:key="financing-method-{{ $selectedTarget?->id }}"
                                        id="cfx-financing-method"
                                        wire:model.defer="financingMethod"
                                        class="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        @disabled($isLocked)
                                    >
                                        <option value="">Select method</option>
                                        @foreach($financingMethods as $method)
                                            <option value="{{ $method }}">{{ ucfirst($method) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            @foreach($reasoningSections as $key => $label)
                                <div wire:key="bid-reasoning-section-{{ $selectedTarget?->id }}-{{ $key }}">
                                    <label for="bid-reasoning-{{ $key }}" class="block text-sm font-semibold text-gray-900">{{ $label }}</label>
                                    <textarea
                                        id="bid-reasoning-{{ $key }}"
                                        wire:model.defer="reasoning.{{ $key }}"
                                        maxlength="5000"
                                        rows="5"
                                        class="mt-2 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                        @disabled($isLocked)
                                    ></textarea>
                                    <p class="mt-1 text-xs text-gray-500">Maximum 5000 characters.</p>
                                </div>
                            @endforeach

                            <div class="flex justify-end border-t border-gray-100 pt-4">
                                <button
                                    type="submit"
                                    class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-60"
                                    @disabled($isLocked || $selectedTarget === null)
                                >
                                    Submit bid
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
