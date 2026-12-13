@php
    $institucion = config('institucion');
    $telefono = $institucion['telefono'] ?? null;
    $telefonoHref = $telefono ? 'tel:'.preg_replace('/[^\d+]/', '', $telefono) : null;
    $sitioMunicipal = $institucion['sitio_municipal'] ?? null;
    $enlaces = [
        ['label' => 'Términos y condiciones', 'href' => route('legal.terminos')],
        ['label' => 'Privacidad', 'href' => route('legal.privacidad')],
        ['label' => 'Accesibilidad', 'href' => route('legal.accesibilidad')],
    ];
    $dato = 'inline-flex items-start gap-2 text-[#b8cbd2]';
    $enlaceDato = $dato.' transition-colors hover:text-white';
@endphp

<footer class="site-footer-institutional bg-[#173247] text-white" data-site-footer>
    <div class="mx-auto w-full max-w-[1440px] px-5 sm:px-8">
        <div class="flex flex-col items-start justify-between gap-6 pt-8 md:flex-row md:items-center">
            <a href="{{ $sitioMunicipal ?? route('home') }}" class="inline-flex items-center gap-3" @if ($sitioMunicipal) target="_blank" rel="noopener" @endif aria-label="Sitio oficial de la {{ $institucion['municipio'] }}">
                <img src="{{ asset('assets/img/SN.png') }}" alt="" class="size-8 object-contain">
                <span class="leading-tight">
                    <strong class="block text-sm font-semibold tracking-[0.12em]">PRODENYA</strong>
                    <span class="block text-xs text-[#9fb5bd]">{{ $institucion['dependencia'] }}</span>
                </span>
            </a>

            <nav aria-label="Información institucional">
                <ul class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                    @foreach ($enlaces as $enlace)
                        <li>
                            <a href="{{ $enlace['href'] }}" class="text-[#b8cbd2] transition-colors hover:text-white">{{ $enlace['label'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </div>

        <address class="flex flex-col gap-x-6 gap-y-2.5 py-6 text-sm not-italic sm:flex-row sm:flex-wrap" aria-label="Contacto institucional">
            <a href="{{ route('legal.ubicacion') }}" target="_blank" rel="noopener" class="{{ $enlaceDato }}">
                <i class="bi bi-geo-alt mt-px text-[#9ccfb2]" aria-hidden="true"></i>
                {{ $institucion['direccion'] }}, {{ $institucion['ciudad'] }}
            </a>
            <span class="{{ $dato }}">
                <i class="bi bi-clock mt-px text-[#9ccfb2]" aria-hidden="true"></i>
                {{ $institucion['horario'] }}
            </span>
            <a href="mailto:{{ $institucion['email'] }}" class="{{ $enlaceDato }} break-all">
                <i class="bi bi-envelope mt-px text-[#9ccfb2]" aria-hidden="true"></i>
                {{ $institucion['email'] }}
            </a>
            @if ($telefono)
                <a href="{{ $telefonoHref }}" class="{{ $enlaceDato }}">
                    <i class="bi bi-telephone mt-px text-[#9ccfb2]" aria-hidden="true"></i>
                    {{ $telefono }}
                </a>
            @endif
        </address>

        <div class="flex flex-col-reverse items-start justify-between gap-3 border-t border-white/10 py-5 text-xs leading-5 text-[#9fb5bd] sm:flex-row sm:items-center">
            <p>© {{ now()->year }} {{ $institucion['municipio'] }} · Uso institucional y confidencial (Leyes 26.061 y 13.298)</p>
        </div>
    </div>
</footer>
