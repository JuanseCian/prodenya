<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Inicio de las reglas de puntaje
    |--------------------------------------------------------------------------
    |
    | Las reglas que suman o restan por plazos (tarea a tiempo, derivaciones,
    | seguimiento de legajos, cargas en REUNA) solo cuentan desde esta fecha.
    | Lo anterior no se recalcula ni se castiga.
    |
    */

    'reglas_desde' => env('PUNTAJE_REGLAS_DESDE', '2026-12-28'),

];
