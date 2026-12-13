<?php

use App\Models\DerivacionCaso;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\User;
use App\Notifications\DerivacionVencimientoNotification;
use App\Services\DerivacionNotificationService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 4, 'nombre' => 'coordinador', 'descripcion' => 'Supervisión', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
});

test('it notifies solicitante and destinatario when a pending derivation is about to expire', function () {
    $coordinador = User::factory()->create(['rol_id' => 4]);
    $profesional = User::factory()->create(['rol_id' => 5]);
    $legajo = crearLegajoParaDerivacionVencimiento($coordinador);
    $derivacion = DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $coordinador->id,
        'destinatario_id' => $profesional->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_PENDIENTE,
        'motivo' => 'Revisión',
        'fecha_limite' => today()->addDay(),
    ]);

    $avisadas = app(DerivacionNotificationService::class)->avisarVencimientosProximos();

    expect($avisadas)->toBe(1);

    foreach ([$coordinador, $profesional] as $usuario) {
        expect($usuario->notifications()
            ->where('type', DerivacionVencimientoNotification::class)
            ->where('data->derivacion_id', $derivacion->id)
            ->where('data->dias_restantes', 1)
            ->where('data->url', route('legajos.show', ['legajo' => $derivacion->legajo_id, 'derivacion' => $derivacion->id]))
            ->exists())->toBeTrue();
    }
});

test('expiring derivation notifications are also broadcast in real time', function () {
    $notification = new DerivacionVencimientoNotification(
        titulo: 'Derivación por vencer',
        mensaje: 'La derivación vence mañana.',
        url: 'https://prodenya.test/legajos/1',
        legajoId: 1,
        derivacionId: 1,
        diasRestantes: 1,
    );

    expect($notification->via(User::factory()->make()))->toContain('broadcast');
});

test('it does not notify a derivation that is not within an alert threshold', function () {
    $coordinador = User::factory()->create(['rol_id' => 4]);
    $profesional = User::factory()->create(['rol_id' => 5]);
    $legajo = crearLegajoParaDerivacionVencimiento($coordinador);
    DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $coordinador->id,
        'destinatario_id' => $profesional->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_PENDIENTE,
        'motivo' => 'Revisión',
        'fecha_limite' => today()->addDays(10),
    ]);

    $avisadas = app(DerivacionNotificationService::class)->avisarVencimientosProximos();

    expect($avisadas)->toBe(0)
        ->and($coordinador->notifications()->count())->toBe(0)
        ->and($profesional->notifications()->count())->toBe(0);
});

test('it does not notify a derivation that was already accepted', function () {
    $coordinador = User::factory()->create(['rol_id' => 4]);
    $profesional = User::factory()->create(['rol_id' => 5]);
    $legajo = crearLegajoParaDerivacionVencimiento($coordinador);
    DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $coordinador->id,
        'destinatario_id' => $profesional->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_ACEPTADA,
        'motivo' => 'Revisión',
        'fecha_limite' => today(),
        'aceptada_en' => now(),
    ]);

    $avisadas = app(DerivacionNotificationService::class)->avisarVencimientosProximos();

    expect($avisadas)->toBe(0)
        ->and($profesional->notifications()->count())->toBe(0);
});

function crearLegajoParaDerivacionVencimiento(User $creador): Legajo
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $persona = Persona::create([
        'nombre' => 'Ana',
        'apellido' => 'Vencimiento',
        'dni' => '30'.random_int(100000, 999999),
        'fecha_nacimiento' => '2010-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'DER-VEN-'.$creador->id.'-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Institución',
        'estado' => 'Abierto',
        'creado_por' => $creador->id,
    ]);
}
