<dl class="divide-y divide-gray-100">
    @forelse($rows as $row)
        <div class="grid gap-2 px-6 py-3 text-sm sm:grid-cols-2">
            <dt class="font-medium text-gray-700">{{ $row['label'] }}</dt>
            <dd class="text-gray-900 sm:text-right">
                @if(is_numeric($row['value']))
                    {{ number_format((float) $row['value'], 2) }}
                @elseif($row['value'] === null || $row['value'] === '')
                    Not available
                @else
                    {{ $row['value'] }}
                @endif
            </dd>
        </div>
    @empty
        <div class="p-6 text-sm text-gray-600">Summary is not available for this result.</div>
    @endforelse
</dl>
