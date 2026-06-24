<nav aria-label="Course wizard progress">
    <x-admin.card>
        <ol class="grid gap-0 divide-y divide-gray-200 md:grid-cols-6 md:divide-x md:divide-y-0">
            @foreach($items as $item)
                <li class="p-4" wire:key="wizard-step-{{ $item['step']->value }}">
                    @if($item['url'])
                        <a href="{{ $item['url'] }}" class="block">
                            <span class="block text-xs font-semibold uppercase tracking-wide {{ $item['active'] ? 'text-indigo-700' : 'text-gray-500' }}">Step {{ $item['position'] }}</span>
                            <span class="mt-1 block text-sm font-semibold {{ $item['active'] ? 'text-indigo-900' : 'text-gray-900' }}">{{ $item['label'] }}</span>
                        </a>
                    @else
                        <div class="block opacity-50">
                            <span class="block text-xs font-semibold uppercase tracking-wide text-gray-400">Step {{ $item['position'] }}</span>
                            <span class="mt-1 block text-sm font-semibold text-gray-500">{{ $item['label'] }}</span>
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    </x-admin.card>
</nav>
