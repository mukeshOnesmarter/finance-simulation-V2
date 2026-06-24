@props(['field', 'parameterDefaults' => [], 'modelPath' => null])

@php
    $key = $field['key'] ?? '';
    $label = $field['label'] ?? $key;
    $type = $field['type'] ?? 'text';
    $default = array_key_exists('default_from_parameter', $field)
        ? data_get($parameterDefaults, $field['default_from_parameter'])
        : ($field['default'] ?? null);
    $helpText = $field['help_text'] ?? null;
    $validation = $field['validation'] ?? [];
    $allowedValues = $field['allowed_values'] ?? [];
@endphp

<div class="space-y-2 rounded-md border border-gray-200 bg-gray-50 p-4">
    <label for="decision-{{ $key }}" class="block text-sm font-semibold text-gray-900">{{ $label }}</label>

    @if($type === 'dropdown')
        <select id="decision-{{ $key }}" name="{{ $key }}" @if($modelPath) wire:model="{{ $modelPath }}" @endif class="block w-full rounded-md border-gray-300 bg-white text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
            @foreach($allowedValues as $value)
                <option value="{{ $value }}" @selected($value === $default)>{{ ucfirst((string) $value) }}</option>
            @endforeach
        </select>
    @elseif($type === 'number')
        <input
            id="decision-{{ $key }}"
            name="{{ $key }}"
            type="number"
            @if($modelPath) wire:model="{{ $modelPath }}" @else value="{{ $default }}" @endif
            @if(array_key_exists('min', $validation)) min="{{ $validation['min'] }}" @endif
            @if(array_key_exists('max', $validation)) max="{{ $validation['max'] }}" @endif
            class="block w-full rounded-md border-gray-300 bg-white text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
        />
    @else
        <input
            id="decision-{{ $key }}"
            name="{{ $key }}"
            type="text"
            @if($modelPath) wire:model="{{ $modelPath }}" @else value="{{ $default }}" @endif
            class="block w-full rounded-md border-gray-300 bg-white text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
        />
    @endif

    @if($helpText)
        <p class="text-xs text-gray-500">{{ $helpText }}</p>
    @endif

    @if($modelPath)
        @error($modelPath)
            <p class="text-xs font-medium text-red-600">{{ $message }}</p>
        @enderror
    @endif
</div>
