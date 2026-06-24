<div class="space-y-6">
    <div class="space-y-2 text-center">
        <h1 class="text-2xl font-semibold text-gray-900">Verify Certificate</h1>
        <p class="text-sm text-gray-600">
            Enter the exact certificate number to verify a FLEXEE Corporate Finance Manufacturing certificate.
        </p>
    </div>

    <form wire:submit="verify" class="space-y-4">
        <div>
            <label for="certificate_number" class="block text-sm font-medium text-gray-700">Certificate number</label>
            <input
                id="certificate_number"
                type="text"
                wire:model="certificateNumber"
                autocomplete="off"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                placeholder="FLEXEE-CF-..."
            >
            @error('certificateNumber')
                <p class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button
            type="submit"
            class="inline-flex w-full justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
        >
            Verify Certificate
        </button>
    </form>

    @if ($verificationResult !== null)
        <section class="rounded-md border border-gray-200 bg-gray-50 p-4">
            @if ($verificationResult['status'] === 'not_found')
                <h2 class="text-lg font-semibold text-gray-900">Certificate not found.</h2>
                <p class="mt-2 text-sm text-gray-600">
                    No certificate was found for the exact certificate number entered.
                </p>
            @elseif ($verificationResult['status'] === 'revoked')
                <h2 class="text-lg font-semibold text-red-700">Certificate revoked.</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div>
                        <dt class="font-medium text-gray-700">Certificate number</dt>
                        <dd class="text-gray-900">{{ $verificationResult['certificate_number'] }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-700">Certificate status</dt>
                        <dd class="text-gray-900">{{ $verificationResult['certificate_status'] }}</dd>
                    </div>
                    @if ($verificationResult['issued_date_display'])
                        <div>
                            <dt class="font-medium text-gray-700">Issued date</dt>
                            <dd class="text-gray-900">{{ $verificationResult['issued_date_display'] }}</dd>
                        </div>
                    @endif
                    @if ($verificationResult['revoked_date_display'])
                        <div>
                            <dt class="font-medium text-gray-700">Revoked date</dt>
                            <dd class="text-gray-900">{{ $verificationResult['revoked_date_display'] }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="font-medium text-gray-700">Program</dt>
                        <dd class="text-gray-900">{{ $verificationResult['program_title'] }}</dd>
                    </div>
                    @if ($verificationResult['student_display_name'])
                        <div>
                            <dt class="font-medium text-gray-700">Student</dt>
                            <dd class="text-gray-900">{{ $verificationResult['student_display_name'] }}</dd>
                        </div>
                    @endif
                    @if ($verificationResult['course_display_name'])
                        <div>
                            <dt class="font-medium text-gray-700">Course</dt>
                            <dd class="text-gray-900">{{ $verificationResult['course_display_name'] }}</dd>
                        </div>
                    @endif
                </dl>
            @else
                <h2 class="text-lg font-semibold text-green-700">Certificate verified.</h2>
                <dl class="mt-4 space-y-3 text-sm">
                    <div>
                        <dt class="font-medium text-gray-700">Certificate number</dt>
                        <dd class="text-gray-900">{{ $verificationResult['certificate_number'] }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-gray-700">Certificate status</dt>
                        <dd class="text-gray-900">{{ $verificationResult['certificate_status'] }}</dd>
                    </div>
                    @if ($verificationResult['issued_date_display'])
                        <div>
                            <dt class="font-medium text-gray-700">Issued date</dt>
                            <dd class="text-gray-900">{{ $verificationResult['issued_date_display'] }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="font-medium text-gray-700">Program</dt>
                        <dd class="text-gray-900">{{ $verificationResult['program_title'] }}</dd>
                    </div>
                    @if ($verificationResult['student_display_name'])
                        <div>
                            <dt class="font-medium text-gray-700">Student</dt>
                            <dd class="text-gray-900">{{ $verificationResult['student_display_name'] }}</dd>
                        </div>
                    @endif
                    @if ($verificationResult['course_display_name'])
                        <div>
                            <dt class="font-medium text-gray-700">Course</dt>
                            <dd class="text-gray-900">{{ $verificationResult['course_display_name'] }}</dd>
                        </div>
                    @endif
                </dl>
            @endif
        </section>
    @endif
</div>
