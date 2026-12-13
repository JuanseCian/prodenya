@php
    $institucion = config('institucion');
@endphp

{{-- «actualizado»: fecha de la última modificación del texto; actualizala cada vez que cambie el contenido. --}}
<x-legal.page
    titulo="Privacidad y tratamiento de datos"
    intro="Qué datos trata PRODENYA, para qué, quién puede verlos y cómo se protegen."
    actualizado="2026-12-11"
    lectura="4 minutos"
    :secciones="[
        'alcance' => 'Alcance',
        'datos' => 'Datos que se tratan',
        'finalidad' => 'Finalidad y marco legal',
        'acceso' => 'Quién accede',
        'seguridad' => 'Medidas de seguridad',
        'terceros' => 'Servicios de terceros',
        'conservacion' => 'Conservación',
        'derechos' => 'Tus derechos',
        'contacto' => 'Consultas',
    ]"
    :resumen="[
        'Los datos se usan solo para las funciones del Servicio Local de Promoción y Protección de Derechos.',
        'Solo acceden personas autorizadas, según su rol y las secciones del legajo habilitadas.',
        'Cada acceso y cada descarga de un legajo quedan registrados.',
        'Podés pedir acceso, rectificación o actualización de tus datos escribiendo a '.$institucion['email'].'.',
    ]"
>
    <x-legal.section id="alcance" numero="1" titulo="Alcance">
        <p>
            Esta política describe cómo la {{ $institucion['municipio'] }}, a través del
            {{ $institucion['dependencia'] }}, trata los datos personales registrados en PRODENYA. Se aplica a los
            datos de las personas usuarias del sistema y a los de las niñas, niños, adolescentes y familias
            acompañados por el Servicio Local.
        </p>
    </x-legal.section>

    <x-legal.section id="datos" numero="2" titulo="Datos que se tratan">
        <ul>
            <li><strong>Personas usuarias:</strong> nombre, correo electrónico, rol, foto de perfil (si se carga) y el registro de su actividad en el sistema.</li>
            <li><strong>Niñas, niños, adolescentes y sus familias:</strong> datos de identificación y domicilio, grupo familiar, situación y problemáticas, intervenciones, derivaciones, medidas de protección y la documentación asociada al caso.</li>
        </ul>
        <p>
            Parte de esta información es sensible, como los datos de salud o los vinculados a situaciones de
            vulneración de derechos, y recibe la máxima reserva.
        </p>
    </x-legal.section>

    <x-legal.section id="finalidad" numero="3" titulo="Finalidad y marco legal">
        <p>
            Los datos se tratan exclusivamente para cumplir las funciones del Servicio Local: recibir y registrar
            situaciones, planificar y documentar intervenciones, coordinar con otros organismos y producir
            información estadística para la gestión. No se usan con fines comerciales ni se ceden a terceros
            ajenos a esas funciones.
        </p>
        <p>
            El tratamiento se rige por la Ley 25.326 de Protección de Datos Personales, la Ley 26.061 de
            Protección Integral de los Derechos de las Niñas, Niños y Adolescentes, que en su art. 22 prohíbe
            difundir datos que permitan identificarlos, y la Ley 13.298 de la Provincia de Buenos Aires. Ver el
            <a href="{{ route('legal.terminos') }}#marco-normativo">marco normativo completo</a>.
        </p>
    </x-legal.section>

    <x-legal.section id="acceso" numero="4" titulo="Quién accede a la información">
        <ul>
            <li>Solo personal autorizado, con una cuenta aprobada por un administrador.</li>
            <li>Cada rol tiene permisos distintos, y el acceso a cada sección del legajo puede habilitarse o restringirse por persona.</li>
            <li>Las estadísticas generales se presentan de forma agregada, sin identificar a las personas.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="seguridad" numero="5" titulo="Medidas de seguridad">
        <ul>
            <li>Verificación del correo electrónico y aprobación de cada cuenta antes de habilitarla.</li>
            <li>Autenticación en dos pasos y llaves de acceso (passkeys) disponibles en la configuración de seguridad de cada cuenta.</li>
            <li>Registro de cada visualización y descarga de un legajo, consultable por la coordinación y la administración.</li>
            <li>Registro de auditoría de los cambios relevantes, como el cambio de problemática de un legajo.</li>
        </ul>
    </x-legal.section>

    <x-legal.section id="terceros" numero="6" titulo="Servicios de terceros">
        <p>
            Para algunas funciones puntuales el sistema utiliza proveedores externos: la ubicación de domicilios en
            el mapa, el envío de notificaciones en tiempo real y la integración con el correo institucional. Solo
            reciben la información necesaria para esa función. PRODENYA no utiliza herramientas de publicidad ni de
            analítica de terceros.
        </p>
        <p>
            El sistema guarda en tu navegador la sesión iniciada y tu preferencia de apariencia (modo claro u
            oscuro). No se usan cookies de seguimiento.
        </p>
    </x-legal.section>

    <x-legal.section id="conservacion" numero="7" titulo="Conservación">
        <p>
            Los legajos se conservan, como mínimo, hasta diez años después de que la persona cumpla 18 años. Su
            eliminación requiere una autorización expresa una vez cumplido ese plazo.
        </p>
    </x-legal.section>

    <x-legal.section id="derechos" numero="8" titulo="Tus derechos">
        <p>
            De acuerdo con la Ley 25.326, podés solicitar el acceso a tus datos personales y su rectificación,
            actualización o supresión cuando corresponda. El órgano de control de esa ley es la
            Agencia de Acceso a la Información Pública.
        </p>
    </x-legal.section>

    <x-legal.section id="contacto" numero="9" titulo="Consultas">
        <p>
            Para ejercer tus derechos o hacer consultas sobre el tratamiento de datos, escribí a
            <a href="mailto:{{ $institucion['email'] }}">{{ $institucion['email'] }}</a> o acercate a
            {{ $institucion['direccion'] }} ({{ mb_strtolower($institucion['horario']) }}).
        </p>
    </x-legal.section>
</x-legal.page>
