<x-guest-layout>
    <div class="mb-6 space-y-2">
        <p class="text-sm font-medium uppercase tracking-wide text-indigo-600">FLEXEE registration</p>
        <h1 class="text-2xl font-semibold text-gray-900">Create your student account</h1>
        <p class="text-sm text-gray-600">
            Register for {{ $course?->name ?? 'this course' }} at {{ $institution?->name ?? 'your institution' }}.
        </p>
    </div>

    <form method="POST" action="{{ route('invitations.register.store', $invitation->token) }}">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Invitation email')" />
            <x-text-input id="email" class="mt-1 block w-full bg-gray-100 text-gray-700" type="email" name="email" :value="$invitation->email" readonly />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
            <p class="mt-1 text-xs text-gray-500">This email is locked to your invitation.</p>
        </div>

        <div class="mt-4">
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="mt-1 block w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="mt-1 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>

        <div class="mt-6">
            <x-primary-button class="w-full justify-center">
                {{ __('Complete Registration') }}
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
