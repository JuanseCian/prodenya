@php
    $institucion = config('institucion');
    $telefono = $institucion['telefono'] ?? null;
    $telefonoHref = $telefono ? 'tel:'.preg_replace('/[^\d+]/', '', $telefono) : null;
    $sitioMunicipal = $institucion['sitio_municipal'] ?? null;
@endphp

<footer class="site-footer-institutional border-t border-[#304753] bg-[#173247] text-white" data-site-footer>
    <div class="mx-auto w-full max-w-[1440px] px-5 py-10 sm:px-8 lg:py-12">
        <div class="grid gap-10 lg:grid-cols-[1.35fr_repeat(3,minmax(0,1fr))] lg:gap-12">
            <div class="max-w-sm">
                <a href="{{ $sitioMunicipal ?? route('home') }}" class="inline-flex items-center gap-3" @if ($sitioMunicipal) target="_blank" rel="noopener" @endif aria-label="Sitio oficial de la {{ $institucion['municipio'] }}">
                    <span class="flex size-14 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/10 p-2">
                        <img src="{{ asset('assets/img/SN.png') }}" alt="Escudo de San Nicolás de los Arroyos" class="size-full object-contain">
                    </span>
                    <span>
                        <span class="block text-[11px] font-semibold tracking-[0.12em] text-[#9ccfb2] uppercase">{{ $institucion['municipio'] }}</span>
                        <strong class="mt-1 block text-sm leading-snug font-semibold">{{ $institucion['dependencia'] }}</strong>
                    </span>
                </a>
                <p class="mt-5 text-sm leading-6 text-[#b8cbd2]">
                    <strong class="font-semibold tracking-[0.12em] text-white">PRODENYA</strong> · Sistema de Promoción y Protección de los Derechos de Niños, Niñas y Adolescentes.
                </p>
            </div>

            <div>
                <h2 class="text-xs font-bold tracking-[0.14em] text-[#9ccfb2] uppercase">Institución</h2>
                <nav class="mt-4 flex flex-col items-start gap-3 text-sm text-[#dce8ec]" aria-label="Información institucional">
                    <a href="{{ route('legal.terminos') }}" class="transition-colors hover:text-white">Aviso legal</a>
                    <a href="{{ route('legal.privacidad') }}" class="transition-colors hover:text-white">Privacidad</a>
                    <a href="{{ route('legal.accesibilidad') }}" class="transition-colors hover:text-white">Accesibilidad</a>
                    @if ($sitioMunicipal)
                        <a href="{{ $sitioMunicipal }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 transition-colors hover:text-white">
                            Sitio de la Municipalidad
                            <i class="bi bi-box-arrow-up-right text-[11px]" aria-hidden="true"></i>
                        </a>
                    @endif
                </nav>
            </div>

            <div>
                <h2 class="text-xs font-bold tracking-[0.14em] text-[#9ccfb2] uppercase">Contacto</h2>
                <address class="mt-4 flex flex-col gap-3 text-sm leading-5 not-italic text-[#dce8ec]">
                    <a href="{{ route('legal.ubicacion') }}" class="flex items-start gap-2 transition-colors hover:text-white">
                        <i class="bi bi-geo-alt mt-0.5 text-[#9ccfb2]" aria-hidden="true"></i>
                        <span>{{ $institucion['direccion'] }}<span class="block text-[#b8cbd2]">{{ $institucion['ciudad'] }}</span></span>
                    </a>
                    @if ($telefono)
                        <a href="{{ $telefonoHref }}" class="flex items-center gap-2 transition-colors hover:text-white">
                            <i class="bi bi-telephone text-[#9ccfb2]" aria-hidden="true"></i>
                            {{ $telefono }}
                        </a>
                    @endif
                    <a href="mailto:{{ $institucion['email'] }}" class="flex items-center gap-2 break-all transition-colors hover:text-white">
                        <i class="bi bi-envelope text-[#9ccfb2]" aria-hidden="true"></i>
                        {{ $institucion['email'] }}
                    </a>
                    <span class="flex items-center gap-2 text-[#b8cbd2]">
                        <i class="bi bi-clock text-[#9ccfb2]" aria-hidden="true"></i>
                        {{ $institucion['horario'] }}
                    </span>
                </address>
            </div>

            <div>
                <h2 class="text-xs font-bold tracking-[0.14em] text-[#9ccfb2] uppercase">Acceso</h2>
                <nav class="mt-4 flex flex-col items-start gap-3 text-sm text-[#dce8ec]" aria-label="Accesos del sistema">
                    @auth
                        <a href="{{ route('home') }}" class="transition-colors hover:text-white">Ir al panel</a>
                    @else
                        <a href="{{ route('login') }}" class="transition-colors hover:text-white">Ingresar</a>
                    @endauth
                    <a href="{{ route('legal.contacto') }}" class="transition-colors hover:text-white">Contacto institucional</a>
                    <a href="{{ route('legal.ubicacion') }}" class="transition-colors hover:text-white">Ver ubicación</a>
                </nav>
            </div>
        </div>

        <div class="mt-10 flex flex-col gap-3 border-t border-white/10 pt-5 text-xs text-[#9fb5bd] sm:flex-row sm:items-center sm:justify-between">
            <p>© {{ now()->year }} {{ $institucion['municipio'] }} · {{ $institucion['dependencia'] }}</p>
            <p>Uso institucional · Información protegida por la Ley 25.326 de Protección de Datos Personales</p>
        </div>
    </div>
</footer>
