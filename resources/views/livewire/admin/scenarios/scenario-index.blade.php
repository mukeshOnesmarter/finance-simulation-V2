<div>
    <x-slot name="header">
        <div class="space-y-1">
            <div class="text-sm text-gray-500">Admin / Scenarios</div>
            <h1 class="text-2xl font-semibold text-gray-900">Scenarios</h1>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-4 p-4 sm:grid-cols-2">
                <div>
                    <label for="product-filter" class="block text-sm font-medium text-gray-700">Product</label>
                    <select id="product-filter" wire:model.live="productFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                        <option value="all">All products</option>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->code }} - {{ $product->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="active-filter" class="block text-sm font-medium text-gray-700">Status</label>
                    <select id="active-filter" wire:model.live="activeFilter" class="mt-2 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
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
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Product</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Code</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Name</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Version</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Engine class</th>
                            <th scope="col" class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($scenarios as $scenario)
                            <tr wire:key="scenario-{{ $scenario->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $scenario->product->code }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $scenario->code }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $scenario->name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $scenario->version ?? 'Not set' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$scenario->active" /></td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-mono text-gray-700">{{ $scenario->engine_class_name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <x-admin.button variant="secondary" :href="route('admin.scenarios.show', $scenario)">View</x-admin.button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-8 text-center text-sm text-gray-500">No scenarios found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>
    </div>
</div>
