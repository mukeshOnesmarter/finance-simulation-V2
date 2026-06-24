<div>
    <x-slot name="header">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1">
                <div class="text-sm text-gray-500">Admin / Scenarios / {{ $scenario->code }}</div>
                <h1 class="text-2xl font-semibold text-gray-900">{{ $scenario->name }}</h1>
            </div>
            <x-admin.button variant="secondary" :href="route('admin.scenarios.index')">Back to scenarios</x-admin.button>
        </div>
    </x-slot>

    <div class="max-w-7xl mx-auto py-8 px-4 sm:px-6 lg:px-8 space-y-6">
        <x-admin.card>
            <div class="grid gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Product</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $scenario->product->code }} - {{ $scenario->product->name }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Code</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $scenario->code }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Version</div>
                    <div class="mt-1 text-sm font-medium text-gray-900">{{ $scenario->version ?? 'Not set' }}</div>
                </div>
                <div>
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Status</div>
                    <div class="mt-2"><x-admin.status-badge :active="$scenario->active" /></div>
                </div>
                <div class="sm:col-span-2">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Engine class</div>
                    <div class="mt-1 text-sm font-mono text-gray-900">{{ $scenario->engine_class_name }}</div>
                </div>
                <div class="sm:col-span-2 lg:col-span-3">
                    <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Scenario summary</div>
                    <div class="mt-1 text-sm text-gray-700">{{ $scenario->narrative_text ?? 'No summary provided.' }}</div>
                </div>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Scenario parameters</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Key</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Value</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Type</th>
                            <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Description</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 bg-white">
                        @forelse($scenario->parameters as $parameter)
                            <tr wire:key="parameter-{{ $parameter->id }}">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $parameter->parameter_key }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-mono text-gray-700">{{ $this->formatParameterValue($parameter->parameter_value) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $parameter->data_type }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ $parameter->description }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-8 text-center text-sm text-gray-500">No scenario parameters found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">Decision categories</h2>
            </div>
            <div class="divide-y divide-gray-200">
                @forelse($scenario->decisionCategories as $category)
                    <div class="p-6" wire:key="category-{{ $category->id }}">
                        <div class="grid gap-4 sm:grid-cols-4">
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Code</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">{{ $category->code }}</div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Name</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">{{ $category->display_name }}</div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Sort order</div>
                                <div class="mt-1 text-sm font-medium text-gray-900">{{ $category->sort_order }}</div>
                            </div>
                            <div>
                                <div class="text-xs font-semibold uppercase tracking-wide text-gray-500">Metadata</div>
                                <div class="mt-1 text-sm text-gray-700">
                                    Version: {{ $category->input_fields['version'] ?? 'Not set' }}<br>
                                    Source: {{ $category->input_fields['source'] ?? 'Not set' }}
                                </div>
                            </div>
                        </div>
                        <pre class="mt-4 overflow-x-auto rounded-md bg-gray-950 p-4 text-xs text-gray-100">{{ $this->prettyJson($category->input_fields) }}</pre>
                    </div>
                @empty
                    <div class="px-6 py-8 text-center text-sm text-gray-500">No decision categories found.</div>
                @endforelse
            </div>
        </x-admin.card>

        <x-admin.card>
            <div class="border-b border-gray-200 px-6 py-4">
                <h2 class="text-lg font-semibold text-gray-900">KPI definitions</h2>
            </div>
            @if($scenario->kpiDefinitions->isEmpty())
                <div class="px-6 py-8 text-center text-sm text-gray-500">No KPI definitions configured for this scenario.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Code</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Display name</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Category</th>
                                <th scope="col" class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            @foreach($scenario->kpiDefinitions as $kpi)
                                <tr wire:key="kpi-{{ $kpi->id }}">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-semibold text-gray-900">{{ $kpi->code }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $kpi->display_name }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ $kpi->balanced_scorecard_category }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm"><x-admin.status-badge :active="$kpi->active" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>
    </div>
</div>
