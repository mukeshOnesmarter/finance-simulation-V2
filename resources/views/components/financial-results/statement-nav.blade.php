@props([
    'active' => 'overview',
    'variant' => 'student',
    'course' => null,
    'quarter' => null,
    'firm' => null,
])

@php
    $items = $variant === 'faculty'
        ? [
            ['key' => 'overview', 'label' => 'Financial Results Overview', 'route' => route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm])],
            ['key' => 'income-statement', 'label' => 'Income Statement', 'route' => route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm])],
            ['key' => 'balance-sheet', 'label' => 'Balance Sheet', 'route' => route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm])],
            ['key' => 'cash-flow', 'label' => 'Cash Flow Statement', 'route' => route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm])],
            ['key' => 'notes', 'label' => 'Notes', 'route' => route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm])],
        ]
        : [
            ['key' => 'overview', 'label' => 'Results Overview', 'route' => route('student.results.index')],
            ['key' => 'income-statement', 'label' => 'Income Statement', 'route' => route('student.results.income-statement')],
            ['key' => 'balance-sheet', 'label' => 'Balance Sheet', 'route' => route('student.results.balance-sheet')],
            ['key' => 'cash-flow', 'label' => 'Cash Flow Statement', 'route' => route('student.results.cash-flow')],
            ['key' => 'notes', 'label' => 'Notes', 'route' => route('student.results.notes')],
        ];
@endphp

<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
    <nav class="flex flex-wrap gap-2 p-4" aria-label="Financial results navigation">
        @foreach($items as $item)
            <a
                href="{{ $item['route'] }}"
                class="rounded-md px-3 py-2 text-sm font-semibold {{ $active === $item['key'] ? 'bg-indigo-600 text-white' : 'text-gray-700 hover:bg-gray-50 hover:text-gray-900' }}"
            >
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>
</div>
