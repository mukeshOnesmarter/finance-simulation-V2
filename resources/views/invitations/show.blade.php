<x-guest-layout>
    <div class="space-y-6">
        <div class="space-y-2">
            <p class="text-sm font-medium uppercase tracking-wide text-indigo-600">FLEXEE invitation</p>
            <h1 class="text-2xl font-semibold text-gray-900">Join {{ $course->name }}</h1>
            <p class="text-sm text-gray-600">You have been invited to continue registration for this course.</p>
        </div>

        <dl class="space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm">
            <div>
                <dt class="font-medium text-gray-700">Institution</dt>
                <dd class="mt-1 text-gray-900">{{ $institution?->name ?? 'Institution unavailable' }}</dd>
            </div>
            <div>
                <dt class="font-medium text-gray-700">Invited email</dt>
                <dd class="mt-1 text-gray-900">{{ $invitation->email }}</dd>
            </div>
            <div>
                <dt class="font-medium text-gray-700">Invitation expires</dt>
                <dd class="mt-1 text-gray-900">{{ $invitation->expires_at->format('F j, Y g:i A') }}</dd>
            </div>
        </dl>

        <div class="space-y-3">
            <a href="{{ $registrationUrl }}" class="inline-flex w-full items-center justify-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Continue Registration
            </a>
            <p class="text-xs text-gray-500">Continue to create your student account for this invitation.</p>
        </div>
    </div>
</x-guest-layout>
