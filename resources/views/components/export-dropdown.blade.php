@props([
    'module',
    'filters' => [],
    'client' => false,
    'size' => 'sm',
])

@php
    $routeName = $client ? 'client.exports.download' : 'exports.download';
    $query = array_filter($filters, fn ($value) => $value !== null && $value !== '');
    $classes = 'btn-outline'.($size === 'sm' ? ' btn-sm' : '');
@endphp

<details class="relative inline-block text-left">
    <summary class="{{ $classes }} cursor-pointer list-none [&::-webkit-details-marker]:hidden">
        <x-icon name="download" class="size-4" />
        Export
    </summary>
    <div class="absolute right-0 z-30 mt-2 w-40 overflow-hidden rounded-xl border border-ink-100 bg-white shadow-lg dark:border-ink-800 dark:bg-ink-900">
        @foreach (['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'] as $format => $label)
            <a href="{{ route($routeName, array_merge(['module' => $module, 'format' => $format], $query)) }}"
               class="block px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50 dark:text-ink-200 dark:hover:bg-ink-800">
                {{ $label }}
            </a>
        @endforeach
    </div>
</details>
