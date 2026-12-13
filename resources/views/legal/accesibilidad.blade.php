@php
    $institucion = config('institucion');
@endphp

{{-- «actualizado»: fecha de la última modificación del texto; actualizala cada vez que cambie el contenido. --}}
<x-legal.page
    titulo="Accesibilidad"
    intro="Trabajamos para que todas las personas puedan usar PRODENYA de forma clara y autónoma."
    actualizado="2026-12-11"
    lectura="3 minutos"
    :secciones="[
        'compromiso' => 'Nuestro compromiso',
        'funciones' => 'Qué incluye el sistema',
        'limitaciones' => 'Limitaciones conocidas',
        'normativa' => 'Normativa de referencia',
        'reportar' => 'Reportar una barrera',
    ]"
    :resumen="[
        'Se puede usar con teclado, con lectores de pantalla y desde el celular.',
        'Podés elegir modo claro u oscuro en Configuración › Apariencia.',
        'Los gráficos de estadísticas tienen su versión en Excel como alternativa.',
        'Si encontrás una barrera, escribinos indicando la pantalla y lo que necesitabas hacer.',
    ]"
>
    <x-legal.section id="compromiso" numero="1" titulo="Nuestro compromiso">
        <p>
            Tomamos como referencia las Pautas de Accesibilidad para el Contenido Web (WCAG) 2.1, nivel AA, y
            revisamos el sistema a medida que incorporamos funciones nuevas. Sabemos que todavía hay aspectos para
            mejorar y contamos con los reportes de quienes lo usan todos los días.
        </p>
    </x-legal.section>

    <x-legal.section id="funciones" numero="2" titulo="Qué incluye el sistema">
        <ul>
            <li><strong>Teclado:</strong> los menús, formularios y botones se pueden recorrer con el teclado, con el foco visible en todo momento.</li>
            <li><strong>Lectores de pantalla:</strong> los íconos y controles tienen etiquetas descriptivas y las páginas usan encabezados y regiones para orientarse.</li>
            <li><strong>Apariencia:</strong> modo claro, oscuro o el del sistema operativo, desde Configuración › Apariencia.</li>
            <li><strong>Celulares y tablets:</strong> el diseño se adapta a pantallas chicas, con una barra de navegación inferior.</li>
            <li><strong>Movimiento reducido:</strong> si tu dispositivo tiene activada la opción de reducir movimiento, el sistema desactiva las animaciones.</li>
            <li><strong>Documentos:</strong> los legajos, actas y estadísticas se pueden descargar en Word, PDF o Excel para leerlos con otras herramientas.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="limitaciones" numero="3" titulo="Limitaciones conocidas">
        <ul>
            <li>Los gráficos de estadísticas pueden no ser legibles con un lector de pantalla. La misma información está disponible en la descarga en Excel.</li>
            <li>Los documentos escaneados que se adjuntan a un legajo, como certificados o notas, pueden no tener texto accesible.</li>
            <li>El mapa de estadísticas requiere interacción con el mouse o la pantalla táctil; los datos por barrio también figuran en las tablas y en el Excel.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="normativa" numero="4" titulo="Normativa de referencia">
        <p>
            Tomamos como referencia la Ley 26.653 de Accesibilidad de la Información en las Páginas Web y la
            Convención sobre los Derechos de las Personas con Discapacidad, con jerarquía constitucional en la
            Argentina.
        </p>
    </x-legal.section>

    <x-legal.section id="reportar" numero="5" titulo="Reportar una barrera">
        <p>
            Si encontrás una barrera de acceso o necesitás una alternativa para hacer una gestión, escribí a
            <a href="mailto:{{ $institucion['email'] }}">{{ $institucion['email'] }}</a> indicando la pantalla o
            función que querías usar y, si podés, el dispositivo y el navegador. También podés acercarte a
            {{ $institucion['direccion'] }} ({{ mb_strtolower($institucion['horario']) }}).
        </p>
    </x-legal.section>
</x-legal.page>
