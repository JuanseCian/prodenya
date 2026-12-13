@props(['id', 'numero', 'titulo'])

<section class="section" id="{{ $id }}">
    <div class="section-head"><span class="section-number">{{ $numero }}</span><h2>{{ $titulo }}</h2></div>
    {{ $slot }}
</section>
