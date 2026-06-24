<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Student / Certificate</div>
            <h1 class="text-2xl font-semibold text-gray-900">Certificate Status</h1>
        </div>
    </x-slot>

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        @if(session('certificate_download_message'))
            <div class="rounded-md bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 ring-1 ring-inset ring-amber-700/10">
                {{ session('certificate_download_message') }}
            </div>
        @endif

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $enrollment->course?->name ?? 'Course unavailable' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $enrollment->assignedFirm?->name ?? 'Firm unavailable' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Enrollment</div>
                    <div class="mt-1 text-sm text-gray-900">{{ $enrollment->state->value }}</div>
                </div>
            </div>
        </div>

        @if($certificate === null)
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="px-6 py-8 text-center">
                    <h2 class="text-lg font-semibold text-gray-900">No certificate record is available yet.</h2>
                    <p class="mt-2 text-sm text-gray-600">Your faculty member must issue certificate records after certification readiness is complete.</p>
                </div>
            </div>
        @else
            <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-200 px-6 py-4">
                    <h2 class="text-lg font-semibold text-gray-900">Certificate Record Found</h2>
                </div>
                <div class="grid gap-6 p-6 sm:grid-cols-2">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Certificate number</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $certificate->certificate_number }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $certificate->status }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Issued at</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $certificate->issued_at?->format('Y-m-d H:i') ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Issued by</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $certificate->issuedBy?->name ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Latest quarter</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $certificate->courseQuarter ? 'Q'.$certificate->courseQuarter->quarter_number : 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Certificate course</div>
                        <div class="mt-1 text-sm text-gray-900">{{ $certificate->course?->name ?? 'Not recorded' }}</div>
                    </div>
                </div>

                @if($certificate->status === \App\Models\Certificate::STATUS_REVOKED)
                    <div class="border-t border-gray-200 bg-red-50 p-6">
                        <div class="text-sm font-semibold text-red-800">Revoked status</div>
                        <div class="mt-2 text-sm text-red-700">Revoked at {{ $certificate->revoked_at?->format('Y-m-d H:i') ?? 'Not recorded' }}.</div>
                        @if($certificate->revocation_reason)
                            <div class="mt-1 text-sm text-red-700">{{ $certificate->revocation_reason }}</div>
                        @endif
                    </div>
                @endif

                <div class="border-t border-gray-200 bg-gray-50 p-6">
                    @if($certificate->status === \App\Models\Certificate::STATUS_REVOKED)
                        <p class="text-sm text-gray-700">Revoked certificates cannot be downloaded.</p>
                    @elseif($canDownloadCertificate)
                        <p class="mb-3 text-sm text-gray-700">Your certificate PDF is ready to download.</p>
                        <a href="{{ route('student.certificate.download') }}" class="inline-flex items-center rounded-md border border-transparent bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                            Download Certificate
                        </a>
                    @elseif($certificate->status === \App\Models\Certificate::STATUS_GENERATED)
                        <p class="text-sm text-gray-700">Certificate PDF file is not available yet.</p>
                    @else
                        <p class="text-sm text-gray-700">Certificate PDF is not available yet.</p>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
