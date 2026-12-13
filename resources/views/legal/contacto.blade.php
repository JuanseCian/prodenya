@php
    $institucion = config('institucion');
    $telefono = $institucion['telefono'] ?? null;
@endphp

{{-- «actualizado»: fecha de la última modificación del texto; actualizala cada vez que cambie el contenido. --}}
<x-legal.page
    titulo="Contacto institucional"
    intro="Canales oficiales del {{ $institucion['dependencia'] }} para consultas sobre el sistema y la gestión institucional."
    actualizado="2026-12-11"
    :secciones="[
        'canales' => 'Canales de atención',
        'urgencias' => 'Situaciones urgentes',
    ]"
>
    <x-legal.section id="canales" numero="1" titulo="Canales de atención">
        <div class="cards">
            <div class="card">
                <span class="card-label">Dirección</span>
                <p><a href="{{ route('legal.ubicacion') }}" target="_blank" rel="noopener">{{ $institucion['direccion'] }}</a></p>
                <small>{{ $institucion['ciudad'] }}</small>
            </div>
            <div class="card">
                <span class="card-label">Horario</span>
                <p>{{ $institucion['horario'] }}</p>
            </div>
            <div class="card">
                <span class="card-label">Correo institucional</span>
                <p><a href="mailto:{{ $institucion['email'] }}">{{ $institucion['email'] }}</a></p>
            </div>
            @if ($telefono)
                <div class="card">
                    <span class="card-label">Teléfono</span>
                    <p><a href="tel:{{ preg_replace('/[^\d+]/', '', $telefono) }}">{{ $telefono }}</a></p>
                </div>
            @endif
            @if ($institucion['sitio_municipal'] ?? null)
                <div class="card">
                    <span class="card-label">Municipalidad</span>
                    <p><a href="{{ $institucion['sitio_municipal'] }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://(www\.)?#', '', $institucion['sitio_municipal']) }}</a></p>
                </div>
            @endif
        </div>
    </x-legal.section>

    <x-legal.section id="urgencias" numero="2" titulo="Situaciones urgentes">
        <p>
            Si una niña, niño o adolescente está en peligro inmediato, llamá al <strong>911</strong>. Para orientación
            y denuncias sobre vulneración de derechos de niñas, niños y adolescentes en la Provincia de Buenos Aires
            está disponible la <strong>Línea 102</strong>, gratuita y confidencial.
        </p>
    </x-legal.section>
</x-legal.page>
