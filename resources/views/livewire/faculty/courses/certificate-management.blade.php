<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Faculty / My Courses / {{ $course->name }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">Certificate Records</h1>
            </div>
            <div class="flex flex-wrap gap-3">
                <x-admin.button variant="secondary" :href="route('faculty.courses.certification-readiness', $course)">Certification Readiness</x-admin.button>
                <x-admin.button variant="secondary" :href="route('faculty.courses.show', $course)">Back to course</x-admin.button>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Course</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $course->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total certificates</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $certificates->count() }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Pending generation</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $statusCounts[\App\Models\Certificate::STATUS_ISSUED_PENDING_GENERATION] }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Generated</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $statusCounts[\App\Models\Certificate::STATUS_GENERATED] }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Revoked</div>
                    <div class="mt-1 text-2xl font-semibold text-gray-900">{{ $statusCounts[\App\Models\Certificate::STATUS_REVOKED] }}</div>
                </div>
            </div>
        </x-admin.card>

        @if($revocationMessage)
            <div class="rounded-md bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800 ring-1 ring-inset ring-emerald-700/10">
                {{ $revocationMessage }}
            </div>
        @endif

        @if($this->revokingCertificate)
            <x-admin.card>
                <div class="space-y-4 p-6">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900">Confirm Certificate Revocation</h2>
                        <p class="mt-1 text-sm text-gray-600">Revocation marks the certificate as revoked. It does not delete the certificate record.</p>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Certificate</div>
                            <div class="mt-1 text-sm font-semibold text-gray-900">{{ $this->revokingCertificate->certificate_number }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Student</div>
                            <div class="mt-1 text-sm font-semibold text-gray-900">{{ $this->revokingCertificate->user?->name ?? 'Unknown student' }}</div>
                        </div>
                    </div>
                    <div>
                        <label for="revocation_reason" class="block text-sm font-medium text-gray-700">Reason</label>
                        <textarea id="revocation_reason" wire:model="revocationReason" rows="4" maxlength="1000" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"></textarea>
                        @error('revocationReason')
                            <div class="mt-1 text-sm text-red-600">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <x-admin.button type="button" wire:click="revokeCertificate" wire:loading.attr="disabled" wire:target="revokeCertificate">
                            Confirm Revocation
                        </x-admin.button>
                        <x-admin.button type="button" variant="secondary" wire:click="cancelRevocation">
                            Cancel
                        </x-admin.button>
                    </div>
                </div>
            </x-admin.card>
        @endif

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Issued certificate records</h2>
            </div>

            @if($certificates->isEmpty())
                <div class="space-y-4 px-6 py-8 text-center">
                    <p class="text-sm text-gray-600">No certificate records have been issued yet.</p>
                    <x-admin.button variant="secondary" :href="route('faculty.courses.certification-readiness', $course)">Certification Readiness</x-admin.button>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Certificate</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Student</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Enrollment</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Firm</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Quarter</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Issued</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Revocation</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($certificates as $certificate)
                                <tr wire:key="faculty-certificate-record-{{ $certificate->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $certificate->certificate_number }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm">
                                        <div class="font-semibold text-gray-900">{{ $certificate->user?->name ?? 'Unknown student' }}</div>
                                        <div class="text-xs text-gray-500">{{ $certificate->user?->email ?? 'No email recorded' }}</div>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $certificate->enrollment?->state?->value ?? 'Not recorded' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $certificate->firm?->name ?? 'Not recorded' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $certificate->courseQuarter ? 'Q'.$certificate->courseQuarter->quarter_number : 'Not recorded' }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $certificate->status }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">
                                        <div>{{ $certificate->issued_at?->format('Y-m-d H:i') ?? 'Not recorded' }}</div>
                                        <div class="text-xs text-gray-500">{{ $certificate->issuedBy?->name ?? 'Issuer not recorded' }}</div>
                                        @if(data_get($certificate->metadata, 'pdf_path'))
                                            <div class="mt-1 text-xs font-semibold text-indigo-700">PDF stored</div>
                                        @endif
                                        @if(data_get($certificate->metadata, 'email_sent_at'))
                                            <div class="mt-1 text-xs font-semibold text-sky-700">Email sent</div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-700">
                                        @if($certificate->status === \App\Models\Certificate::STATUS_REVOKED)
                                            <div>{{ $certificate->revoked_at?->format('Y-m-d H:i') ?? 'Not recorded' }}</div>
                                            <div class="text-xs text-gray-500">{{ $certificate->revokedBy?->name ?? 'Revoker not recorded' }}</div>
                                            @if($certificate->revocation_reason)
                                                <div class="mt-1 max-w-xs text-xs text-gray-600">{{ $certificate->revocation_reason }}</div>
                                            @endif
                                        @else
                                            <span class="text-gray-500">Not revoked</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm">
                                        <a href="{{ route('faculty.courses.certificates.preview', [$course, $certificate]) }}" class="font-semibold text-indigo-700 hover:text-indigo-900">
                                            Preview
                                        </a>
                                        @if($certificate->status !== \App\Models\Certificate::STATUS_REVOKED)
                                            <button type="button" wire:click="beginRevocation('{{ $certificate->id }}')" class="ml-3 font-semibold text-red-700 hover:text-red-900">
                                                Revoke
                                            </button>
                                        @else
                                            <span class="ml-3 text-gray-500">Revoked</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>
</div>
