@props(['user', 'class' => 'h-9 w-9 rounded-xl text-xs'])

@php
    $iniciales = collect(explode(' ', trim((string) $user->name)))
        ->filter()
        ->take(2)
        ->map(fn ($parte) => mb_strtoupper(mb_substr($parte, 0, 1)))
        ->join('');
@endphp

@if ($user->avatar)
    <img src="{{ $user->avatar }}" alt="" loading="lazy" {{ $attributes->merge(['class' => "shrink-0 object-cover {$class}"]) }}>
@else
    <span aria-hidden="true" {{ $attributes->merge(['class' => "flex shrink-0 items-center justify-center bg-indigo-50 font-bold text-indigo-600 {$class}"]) }}>{{ $iniciales }}</span>
@endif
