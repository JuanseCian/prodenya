@php
    $institucion = config('institucion');
@endphp

{{-- «actualizado»: fecha de la última modificación del texto; actualizala cada vez que cambie el contenido. --}}
<x-legal.page
    titulo="Términos y condiciones de uso"
    intro="Reglas para acceder y usar PRODENYA, el sistema con el que el Servicio Local acompaña la promoción y protección integral de los derechos de niñas, niños y adolescentes."
    actualizado="2026-12-11"
    lectura="5 minutos"
    :secciones="[
        'objeto' => 'Objeto',
        'marco-normativo' => 'Marco normativo',
        'aceptacion' => 'Aceptación',
        'acceso' => 'Acceso y cuentas',
        'confidencialidad' => 'Confidencialidad y datos personales',
        'uso-responsable' => 'Uso responsable',
        'propiedad-intelectual' => 'Propiedad intelectual',
        'disponibilidad' => 'Disponibilidad y cambios',
        'legislacion' => 'Legislación aplicable',
        'contacto' => 'Contacto',
    ]"
    :resumen="[
        'PRODENYA es de uso exclusivamente institucional y cada cuenta debe ser aprobada por un administrador.',
        'La información de niñas, niños, adolescentes y sus familias es confidencial: no se comparte fuera de los canales autorizados.',
        'Cada acceso y cada descarga de un legajo quedan registrados.',
        'El trabajo se encuadra en la Ley 26.061, la Ley 13.298 de la Provincia de Buenos Aires y la Ley 25.326.',
    ]"
>
    <x-legal.section id="objeto" numero="1" titulo="Objeto">
        <p>
            PRODENYA es el sistema de gestión institucional de la {{ $institucion['municipio'] }}
            destinado a acompañar la promoción y protección integral de los derechos de niñas, niños y
            adolescentes. Estos términos y condiciones regulan el acceso y el uso del sistema por parte de las
            personas usuarias autorizadas.
        </p>
    </x-legal.section>

    <x-legal.section id="marco-normativo" numero="2" titulo="Marco normativo">
        <p>
            El sistema da soporte al trabajo del Servicio Local de Promoción y Protección de Derechos,
            que forma parte del Sistema de Promoción y Protección Integral de los Derechos de niñas,
            niños y adolescentes. Su uso se encuadra en las siguientes normas:
        </p>
        <div class="laws">
            @foreach (\App\Support\MarcoNormativo::leyes() as $ley)
                <article class="law">
                    <span class="law-tag">{{ $ley['jurisdiccion'] }} · {{ $ley['anio'] }}</span>
                    <h3>Ley N.º {{ $ley['numero'] }} · {{ $ley['titulo'] }}</h3>
                    <p>{{ $ley['resumen'] }}</p>
                    <ul>
                        @foreach ($ley['puntos'] as $punto)
                            <li>{{ $punto }}</li>
                        @endforeach
                    </ul>
                    <a class="law-link" href="{{ $ley['url'] }}" target="_blank" rel="noopener noreferrer">
                        Texto oficial de la Ley N.º {{ $ley['numero'] }}
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></svg>
                    </a>
                </article>
            @endforeach
        </div>
    </x-legal.section>

    <x-legal.section id="aceptacion" numero="3" titulo="Aceptación">
        <p>
            Al crear una cuenta o utilizar el sistema, la persona usuaria declara haber leído, comprendido y
            aceptado estos términos. Si no está de acuerdo con alguno de sus puntos, debe abstenerse de
            utilizar el sistema.
        </p>
    </x-legal.section>

    <x-legal.section id="acceso" numero="4" titulo="Acceso y cuentas de usuario">
        <ul>
            <li>El acceso está reservado a personal autorizado por la institución, cuya cuenta debe ser aprobada por un administrador antes de habilitarse.</li>
            <li>Cada persona usuaria es responsable de la confidencialidad de sus credenciales y de toda actividad realizada desde su cuenta.</li>
            <li>El uso del sistema debe limitarse a las funciones y secciones habilitadas según el rol asignado.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="confidencialidad" numero="5" titulo="Confidencialidad y protección de datos personales">
        <p>
            El sistema procesa datos personales y, en muchos casos, datos sensibles de niñas, niños,
            adolescentes y sus familias. Su tratamiento se rige por la Ley N.º 25.326 de Protección de Datos
            Personales, por la Ley N.º 26.061 de Protección Integral de los Derechos de las Niñas, Niños y
            Adolescentes y por la Ley N.º 13.298 de la Promoción y Protección Integral de los Derechos de los
            Niños de la Provincia de Buenos Aires. La persona usuaria se compromete a:
        </p>
        <ul>
            <li>Utilizar la información exclusivamente para las finalidades institucionales que motivan su acceso.</li>
            <li>No divulgar, copiar ni compartir legajos, comunicaciones o datos personales fuera de los canales institucionales autorizados.</li>
            <li>Mantener el deber de confidencialidad incluso después de dejar de prestar funciones en la institución.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="uso-responsable" numero="6" titulo="Uso responsable del sistema">
        <p>
            Queda prohibido utilizar el sistema para fines ajenos a la gestión institucional, intentar vulnerar
            sus medidas de seguridad, o acceder a información de legajos, personas o módulos para los que no
            se cuenta con autorización.
        </p>
        <p>
            Los accesos y las descargas de legajos y de sus estadísticas quedan registrados. Los
            archivos descargados o impresos conservan el mismo carácter confidencial y deben resguardarse y
            eliminarse cuando ya no sean necesarios.
        </p>
    </x-legal.section>

    <x-legal.section id="propiedad-intelectual" numero="7" titulo="Propiedad intelectual">
        <p>
            El software, el diseño y los contenidos del sistema son propiedad de la {{ $institucion['municipio'] }}
            o de sus proveedores, y no pueden reproducirse ni distribuirse sin autorización.
        </p>
    </x-legal.section>

    <x-legal.section id="disponibilidad" numero="8" titulo="Disponibilidad y modificaciones">
        <p>
            El sistema puede presentar interrupciones por tareas de mantenimiento o causas ajenas a la
            institución. Estos términos pueden actualizarse para reflejar cambios normativos o funcionales;
            el uso continuado del sistema luego de una actualización implica su aceptación.
        </p>
    </x-legal.section>

    <x-legal.section id="legislacion" numero="9" titulo="Legislación aplicable">
        <p>
            Estos términos se rigen por las leyes de la República Argentina. Cualquier controversia derivada
            de su interpretación o aplicación se someterá a los tribunales competentes del Departamento
            Judicial de San Nicolás.
        </p>
    </x-legal.section>

    <x-legal.section id="contacto" numero="10" titulo="Contacto">
        <p>
            Ante dudas sobre estos términos o sobre el tratamiento de datos personales en el sistema, escribí a
            <a href="mailto:{{ $institucion['email'] }}">{{ $institucion['email'] }}</a> o consultá los
            <a href="{{ route('legal.contacto') }}">canales de contacto institucional</a>.
        </p>
    </x-legal.section>
</x-legal.page>
