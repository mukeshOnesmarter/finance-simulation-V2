@props(['active' => true])

<span {{ $attributes->merge(['class' => ($active ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-gray-100 text-gray-700 ring-gray-500/20').' inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset']) }}>
    {{ $active ? 'Active' : 'Inactive' }}
</span>
