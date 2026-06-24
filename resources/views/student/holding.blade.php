<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-gray-800">
            {{ __('Student Holding') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
            <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                <div class="space-y-2 p-6 text-gray-900">
                    <h1 class="text-lg font-semibold">Registration complete</h1>
                    <p>Your course will become available when faculty completes setup. We'll notify you when it is ready.</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
