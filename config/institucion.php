<?php

/*
|--------------------------------------------------------------------------
| Datos institucionales
|--------------------------------------------------------------------------
|
| Información pública de la dependencia que se muestra en el footer y en
| las páginas legales. El teléfono queda vacío hasta que se defina; mientras
| tanto el footer no lo muestra.
|
*/

return [
    'municipio' => 'Municipalidad de San Nicolás de los Arroyos',
    'dependencia' => 'Servicio Local de Promoción y Protección de Derechos',
    'direccion' => 'Alte. Brown y José Luis Lazarte',
    'ciudad' => 'San Nicolás de los Arroyos, Buenos Aires',
    'email' => env('INSTITUCION_EMAIL', 'prodenya.sn@gmail.com'),
    'telefono' => env('INSTITUCION_TELEFONO'),
    'horario' => 'Lunes a viernes de 08:00 a 14:00',
    'sitio_municipal' => 'https://www.sannicolas.gob.ar',
];
