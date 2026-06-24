<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Products</div>
            <h1 class="text-2xl font-semibold text-gray-900">Products</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <x-admin.card>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Code</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Version</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Subdomain</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Scenarios</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($products as $product)
                            <tr wire:key="product-{{ $product->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $product->code }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $product->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$product->active" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $product->version ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $product->subdomain }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $product->scenarios_count }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <x-admin.button variant="secondary" :href="route('admin.products.show', $product)">View</x-admin.button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-sm text-gray-500">No products found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    </div>
</div>
