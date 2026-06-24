@props([
    'enabledModel',
    'readOnlyModel',
    'label',
])

<div class="min-w-36 space-y-3 rounded-md border border-gray-200 bg-white p-3">
    <label class="flex items-center gap-2 text-sm text-gray-800">
        <input type="checkbox" wire:model="{{ $enabledModel }}" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
        <span>Enabled</span>
    </label>

    <label class="flex items-center gap-2 text-sm text-gray-800">
        <input type="checkbox" wire:model="{{ $readOnlyModel }}" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500">
        <span>Read only</span>
    </label>

    <div class="sr-only">{{ $label }}</div>
</div>
