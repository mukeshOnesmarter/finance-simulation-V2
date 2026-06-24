<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Admin / Products / {{ $product->code }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">{{ $product->name }}</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('admin.products.index')">Back to products</x-admin.button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Code</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $product->code }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Subdomain</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $product->subdomain }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Version</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $product->version ?? 'Not set' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                    <div class="mt-2"><x-admin.status-badge :active="$product->active" /></div>
                </div>
                <div class="sm:col-span-2">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Description</div>
                    <div class="mt-1 text-sm text-gray-700">{{ $product->description ?? 'No description provided.' }}</div>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Scenarios</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Code</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Version</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Engine class</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($product->scenarios as $scenario)
                            <tr wire:key="scenario-{{ $scenario->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $scenario->code }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $scenario->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $scenario->version ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$scenario->active" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-mono text-gray-700">{{ $scenario->engine_class_name }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-500">No scenarios found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    </div>
</div>
