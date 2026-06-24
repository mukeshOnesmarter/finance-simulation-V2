<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / CFX</div>
            <h1 class="text-2xl font-semibold text-gray-900">Final CFX Results</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if($enrollment === null || $course === null || $firm === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Final CFX results are not available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your course and firm assignment must be active before final results can be shown.</p>
                </div>
            </div>
        @elseif(! $isCfx)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Final CFX results are unavailable for this course.</h2>
                    <p class="mt-2 text-sm text-gray-600">This page is available only for CFX courses.</p>
                </div>
            </div>
        @elseif(! $isPublished)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">Final CFX results are not yet published.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your faculty team will publish final results when scoring review is complete.</p>
                </div>
            </div>
        @else
            @php($score = $result['score'] ?? null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ $firm->name }} Final Result</h2>
                    <p class="mt-1 text-sm text-gray-600">Your team's final CFX score and rank are shown below.</p>
                </div>
                <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Rank</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ ($result['rank'] ?? null) === null ? 'Not ranked' : '#'.$result['rank'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Overall score</div>
                        <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $this->formatScore($score?->overall_score) }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">Firm {{ $firm->firm_number }}</div>
                    </div>
                </div>
            </div>

            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-base font-semibold text-gray-900">Score Breakdown</h2>
                </div>
                <div class="grid gap-4 p-6 sm:grid-cols-3">
                    <div class="rounded-md bg-gray-50 p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Build</div>
                        <div class="mt-2 text-xl font-semibold text-gray-900">{{ $this->formatScore($score?->build_score) }}</div>
                        <div class="mt-1 text-sm text-gray-600">Weight {{ $this->formatWeight($score?->build_weight) }}</div>
                    </div>
                    <div class="rounded-md bg-gray-50 p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Adversarial</div>
                        <div class="mt-2 text-xl font-semibold text-gray-900">{{ $this->formatScore($score?->adversarial_score) }}</div>
                        <div class="mt-1 text-sm text-gray-600">Weight {{ $this->formatWeight($score?->adversarial_weight) }}</div>
                    </div>
                    <div class="rounded-md bg-gray-50 p-4">
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Post-Bid</div>
                        <div class="mt-2 text-xl font-semibold text-gray-900">{{ $this->formatScore($score?->post_bid_score) }}</div>
                        <div class="mt-1 text-sm text-gray-600">Weight {{ $this->formatWeight($score?->post_bid_weight) }}</div>
                    </div>
                </div>
            </div>

            <p class="text-sm text-gray-600">Only your team's final CFX result is shown here.</p>
        @endif
    </div>
</div>
