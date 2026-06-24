<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Institutions / Create</div>
            <h1 class="text-2xl font-semibold text-gray-900">Create institution</h1>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <x-admin.card>
            <form wire:submit="save" class="space-y-6 p-6">
                @include('livewire.admin.institutions.partials.form')

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-6">
                    <x-admin.button variant="secondary" :href="route('admin.institutions.index')">Cancel</x-admin.button>
                    <x-admin.button type="submit">Create institution</x-admin.button>
                </div>
            </form>
        </x-admin.card>
    </div>
</div>
