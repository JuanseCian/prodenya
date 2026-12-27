<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('medidas-abrigo:avisar-vencimientos')
    ->daily()
    ->description('Avisar vencimientos próximos de medidas de abrigo');

Schedule::command('derivaciones:avisar-vencimientos')
    ->daily()
    ->description('Avisar vencimientos próximos de derivaciones pendientes');

Schedule::command('mailbox:sync')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->description('Sincronizar nuevos correos del correo institucional con Mailbox');

Schedule::command('mailbox:gmail-sync')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->description('Sincronizar nuevos correos de Gmail con Mailbox');

Schedule::command('puntaje:controles')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->description('Restas por derivaciones sin responder y legajos sin seguimiento, y bono mensual de seguimiento');
