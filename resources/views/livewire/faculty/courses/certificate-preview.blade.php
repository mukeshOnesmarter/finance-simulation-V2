<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Certificate HTML Preview</h1>
            </div>
            <div class="flex flex-wrap gap-3 print:hidden">
                @if($certificate->status !== \App\Models\Certificate::STATUS_REVOKED)
                    <x-admin.button type="button" wire:click="generatePdf" wire:loading.attr="disabled" wire:target="generatePdf">Generate PDF</x-admin.button>
                @endif
                @if($canEmailCertificate)
                    <x-admin.button type="button" wire:click="sendEmail" wire:loading.attr="disabled" wire:target="sendEmail">Email Certificate</x-admin.button>
                @endif
                <x-admin.button type="button" onclick="window.print()">Print preview</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.certificates', $course)">Certificate Records</x-admin.button>
            </div>
        </div>
    </x-slot>

    <style>
        @media print {
            body {
                background: #fff !important;
            }

            .certificate-preview-shell {
                box-shadow: none !important;
                border-color: #111827 !important;
            }
        }
    </style>

    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div class="flex flex-col gap-3 rounded-md bg-amber-50 px-4 py-3 text-sm font-medium text-amber-900 ring-1 ring-inset ring-amber-700/10 print:hidden sm:flex-row sm:items-center sm:justify-between">
            <span>PDF generation stores the certificate file for student download and faculty email delivery. Public verification will be added later.</span>
            <button type="button" onclick="window.print()" class="inline-flex items-center justify-center rounded-md border border-amber-700/20 bg-white px-3 py-2 text-sm font-semibold text-amber-900 shadow-sm hover:bg-amber-100">
                Print preview
            </button>
        </div>

        @if($pdfGenerationMessage)
            <div class="rounded-md bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-700/10 print:hidden">
                {{ $pdfGenerationMessage }}
            </div>
        @endif

        @if($pdfGenerationError)
            <div class="rounded-md bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-inset ring-red-700/10 print:hidden">
                {{ $pdfGenerationError }}
            </div>
        @endif

        @if(data_get($certificate->metadata, 'pdf_path'))
            <div class="rounded-md bg-indigo-50 px-4 py-3 text-sm font-medium text-indigo-800 ring-1 ring-inset ring-indigo-700/10 print:hidden">
                PDF generated and stored.
            </div>
        @endif

        @if($emailMessage)
            <div class="rounded-md bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-700/10 print:hidden">
                {{ $emailMessage }}
            </div>
        @endif

        @if($emailError)
            <div class="rounded-md bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-inset ring-red-700/10 print:hidden">
                {{ $emailError }}
            </div>
        @endif

        @if(data_get($certificate->metadata, 'email_sent_at'))
            <div class="rounded-md bg-sky-50 px-4 py-3 text-sm font-medium text-sky-800 ring-1 ring-inset ring-sky-700/10 print:hidden">
                Certificate email sent to {{ data_get($certificate->metadata, 'email_sent_to', 'the student') }} on {{ \Illuminate\Support\Carbon::parse(data_get($certificate->metadata, 'email_sent_at'))->format('Y-m-d H:i') }}.
            </div>
        @endif

        <div class="rounded-md bg-gray-50 px-4 py-3 text-sm text-gray-700 ring-1 ring-inset ring-gray-200 print:hidden">
            @if($certificate->status === \App\Models\Certificate::STATUS_REVOKED)
                Revoked certificates cannot be emailed.
            @elseif($certificate->status !== \App\Models\Certificate::STATUS_GENERATED)
                Generate the PDF before emailing.
            @elseif($generatedPdfFileMissing)
                Generated PDF file is missing.
            @elseif($canEmailCertificate)
                This certificate can be emailed to the student. No public verification link will be included.
            @endif
        </div>

        <section class="certificate-preview-shell overflow-hidden rounded-lg border border-gray-300 bg-white shadow-sm">
            @if($data['certificate']['status'] === \App\Models\Certificate::STATUS_REVOKED)
                <div class="border-b border-red-200 bg-red-50 px-8 py-4 text-center">
                    <div class="text-sm font-semibold uppercase tracking-wide text-red-800">Certificate revoked</div>
                    @if($data['certificate']['revocation_reason'])
                        <div class="mt-1 text-sm text-red-700">{{ $data['certificate']['revocation_reason'] }}</div>
                    @endif
                </div>
            @endif

            <div class="space-y-10 px-8 py-12 text-center sm:px-16">
                <div class="space-y-2">
                    <div class="text-sm font-semibold uppercase tracking-[0.22em] text-gray-500">FLEXEE</div>
                    <h2 class="text-3xl font-bold text-gray-950">{{ $data['program']['title'] }}</h2>
                    <p class="text-sm text-gray-600">Certificate of Completion</p>
                </div>

                <div class="space-y-4">
                    <p class="text-sm uppercase tracking-[0.18em] text-gray-500">This certifies that</p>
                    <div class="text-4xl font-semibold text-gray-950">{{ $data['student']['name'] }}</div>
                    <p class="mx-auto max-w-2xl text-base text-gray-700">{{ $data['program']['completion_text'] }}</p>
                </div>

                <div class="mx-auto grid max-w-3xl gap-6 border-y border-gray-200 py-8 text-left sm:grid-cols-2">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['course']['name'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Institution</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['institution']['name'] ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['firm']['name'] ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Issued date</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['certificate']['issued_date_display'] ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Certificate number</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['certificate']['certificate_number'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['certificate']['status'] }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Issued by</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['issuer']['name'] ?? 'Not recorded' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</div>
                        <div class="mt-1 text-sm font-medium text-gray-900">{{ $data['quarter']['quarter_number'] ? 'Q'.$data['quarter']['quarter_number'] : 'Not recorded' }}</div>
                    </div>
                </div>

                <div class="flex items-end justify-between gap-8 text-left">
                    <div>
                        <div class="h-px w-48 bg-gray-300"></div>
                        <div class="mt-2 text-sm font-semibold text-gray-900">{{ $data['issuer']['name'] ?? 'Authorized Faculty' }}</div>
                        <div class="text-xs text-gray-500">Issuer</div>
                    </div>
                    <div class="text-right text-xs text-gray-500">
                        {{ $data['certificate']['certificate_number'] }}
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
