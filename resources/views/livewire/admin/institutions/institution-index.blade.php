<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Admin / Institutions</div>
                <h1 class="text-2xl font-semibold text-gray-900">Institutions</h1>
            </div>
            <x-admin.button :href="route('admin.institutions.create')">Create institution</x-admin.button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-4 p-4 sm:grid-cols-[1fr_180px]">
                <div>
                    <label for="institution-search" class="sr-only">Search institutions</label>
                    <input
                        id="institution-search"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Search by name or contact email"
                    >
                </div>
                <div>
                    <label for="active-filter" class="sr-only">Filter by active status</label>
                    <select id="active-filter" wire:model.live="activeFilter" class="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-1">Name</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Contact</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('active')" class="inline-flex items-center gap-1">Status</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <button type="button" wire:click="sortBy('created_at')" class="inline-flex items-center gap-1">Created</button>
                            </th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($institutions as $institution)
                            <tr wire:key="institution-{{ $institution->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900">{{ $institution->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $institution->contact_email ?? 'No contact email' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$institution->active" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $institution->created_at?->format('Y-m-d') }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <div class="flex justify-end gap-2">
                                        <x-admin.button variant="secondary" :href="route('admin.institutions.edit', $institution)">Edit</x-admin.button>
                                        @if($institution->active)
                                            <x-admin.button variant="danger" wire:click="deactivate('{{ $institution->id }}')">Deactivate</x-admin.button>
                                        @else
                                            <x-admin.button variant="success" wire:click="activate('{{ $institution->id }}')">Activate</x-admin.button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">No institutions found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-200 px-6 py-4">
                {{ $institutions->links() }}
            </div>
        </x-admin.card>
    </div>
</div>
