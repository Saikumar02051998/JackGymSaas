@props(['status' => 'pending'])

@php
    $color = match ($status) {
        'success', 'paid' => 'green',
        'processing' => 'blue',
        'pending' => 'amber',
        'partially_paid', 'partially_refunded' => 'amber',
        'refunded' => 'purple',
        'failed', 'cancelled' => 'red',
        default => 'gray',
    };
@endphp

<x-badge :color="$color">{{ ucfirst(str_replace('_', ' ', $status)) }}</x-badge>
