<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / {{ $course->name }} / CFX</div>
                <h1 class="text-2xl font-semibold text-gray-900">Overall CFX Scores</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(! $isCfx)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">Overall CFX scoring unavailable</h2>
                    <p class="mt-2 text-sm text-gray-600">Overall CFX score review is available only for CFX courses.</p>
                </div>
            </x-admin.card>
        @elseif(! $hasFirms)
            <x-admin.card>
                <div class="p-6">
                    <h2 class="text-lg font-semibold text-gray-900">No firms are available for this course.</h2>
                    <p class="mt-2 text-sm text-gray-600">Overall CFX scores will be available after firms are created.</p>
                </div>
            </x-admin.card>
        @else
            <x-admin.card>
                <div class="border-b border-gray-200 px-6 py-4">
                    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-gray-900">Faculty Overall Score Review</h2>
                            <p class="mt-1 text-sm text-gray-600">Review Build, Adversarial, Post-Bid, and overall CFX scores by firm.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $isPublished ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-700' }}">
                                {{ $isPublished ? 'Published' : 'Unpublished' }}
                            </span>
                            @if($recalculated)
                                <span class="text-sm font-medium text-green-700">Overall scores recalculated</span>
                            @endif
                            <button
                                type="button"
                                wire:click="recalculateScores"
                                class="inline-flex items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                            >
                                Recalculate Overall Scores
                            </button>
                            @if($isPublished)
                                <button
                                    type="button"
                                    wire:click="unpublishFinalResults"
                                    class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 shadow-sm hover:bg-gray-50"
                                >
                                    Unpublish Final Results
                                </button>
                            @else
                                <button
                                    type="button"
                                    wire:click="publishFinalResults"
                                    class="inline-flex items-center justify-center rounded-md bg-green-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-green-600"
                                >
                                    Publish Final Results
                                </button>
                            @endif
                        </div>
                    </div>
                </div>

                @if($publicationMessage)
                    <div class="border-b border-green-200 bg-green-50 px-6 py-3 text-sm font-medium text-green-800">{{ $publicationMessage }}</div>
                @endif

                @if($publicationError)
                    <div class="border-b border-red-200 bg-red-50 px-6 py-3 text-sm font-medium text-red-700">{{ $publicationError }}</div>
                @endif

                @if(! $hasAnyScore)
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-gray-900">No overall CFX scores have been calculated yet.</h3>
                        <p class="mt-2 text-sm text-gray-600">Use Recalculate Overall Scores to score firms across Build, Adversarial, and Post-Bid performance.</p>
                    </div>
                @elseif($rows->isEmpty())
                    <div class="p-6">
                        <h3 class="text-base font-semibold text-gray-900">No firms are available for this course.</h3>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Rank</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Build</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Adversarial</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Post-Bid</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Overall</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Weights</th>
                                    <th scope="col" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Missing Components</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($rows as $index => $row)
                                    @php
                                        $firm = $row['firm'];
                                        $score = $row['score'];
                                    @endphp
                                    <tr wire:key="overall-score-{{ $firm->id }}">
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">#{{ $index + 1 }}</td>
                                        <td class="px-4 py-4 text-sm text-gray-700">
                                            <div class="font-semibold text-gray-900">{{ $firm->name }}</div>
                                            <div class="text-gray-500">Firm {{ $firm->firm_number }}</div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->build_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->adversarial_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">{{ $this->formatScore($score?->post_bid_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm font-semibold text-gray-900">{{ $this->formatScore($score?->overall_score) }}</td>
                                        <td class="whitespace-nowrap px-4 py-4 text-sm text-gray-700">
                                            <div>Build {{ $this->formatWeight($score?->build_weight) }}</div>
                                            <div>Adversarial {{ $this->formatWeight($score?->adversarial_weight) }}</div>
                                            <div>Post-Bid {{ $this->formatWeight($score?->post_bid_weight) }}</div>
                                        </td>
                                        <td class="px-4 py-4 text-sm text-gray-700">
                                            @if($score === null)
                                                <div>Overall score not calculated</div>
                                            @else
                                                <div>Build {{ ($score->score_inputs['missing_build_score'] ?? false) ? 'missing' : 'available' }}</div>
                                                <div>Adversarial {{ ($score->score_inputs['missing_adversarial_score'] ?? false) ? 'missing' : 'available' }}</div>
                                                <div>Post-Bid {{ ($score->score_inputs['missing_post_bid_score'] ?? false) ? 'missing' : 'available' }}</div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>

            <p class="text-sm text-gray-600">
                Faculty review only. Students can see their own final CFX result only after publication.
                @if($isPublished && ($publicationState['final_results_published_at'] ?? null))
                    Published {{ \Illuminate\Support\Carbon::parse($publicationState['final_results_published_at'])->format('Y-m-d H:i') }}.
                @endif
            </p>
        @endif
    </div>
</div>
