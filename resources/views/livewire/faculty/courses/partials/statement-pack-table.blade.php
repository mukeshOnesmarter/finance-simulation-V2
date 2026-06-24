<div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200">
        <tbody class="divide-y divide-gray-200 bg-white">
            @foreach($sections as $section)
                <tr>
                    <th colspan="2" class="bg-gray-50 px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $section['title'] }}</th>
                </tr>
                @foreach($section['rows'] as $row)
                    <tr wire:key="statement-pack-{{ $section['title'] }}-{{ $row['label'] }}">
                        <td class="px-6 py-3 text-sm {{ ($row['total'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">{{ $row['label'] }}</td>
                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm tabular-nums {{ ($row['total'] ?? false) ? 'font-semibold text-gray-900' : 'text-gray-700' }}">{{ number_format($row['value'], 2) }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</div>
