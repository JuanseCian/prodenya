<?php

use App\Models\DerivacionCaso;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\Tarea;
use App\Models\TipoIntervencion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);
    $this->travelTo('2026-11-20 10:00:00');
});

test('the statistics page summarizes activity, referrals and signatures in key points', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Admin Auditor']);
    $profesionalA = User::factory()->create(['name' => 'Lic. Paula Díaz']);
    $profesionalB = User::factory()->create(['name' => 'Lic. Juan Ríos']);
    $legajo = crearLegajoParaEstadisticas($admin);

    $entrevista = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    $visita = TipoIntervencion::create(['nombre' => 'Visita domiciliaria', 'activo' => true]);
    crearIntervencionParaEstadisticas($legajo, $entrevista, $profesionalA, '2026-08-15', firmada: true);
    crearIntervencionParaEstadisticas($legajo, $entrevista, $profesionalA, '2026-09-01', firmada: false);
    crearIntervencionParaEstadisticas($legajo, $visita, $profesionalB, '2026-11-12', firmada: true);

    crearDerivacionParaEstadisticas($legajo, $admin, $profesionalB, 'pendiente', '2026-11-15 10:00:00');
    crearDerivacionParaEstadisticas($legajo, $admin, $profesionalA, 'aceptada', '2026-10-01 10:00:00', aceptadaEn: '2026-10-03 10:00:00');

    $legajo->registrarAcceso($admin, 'Visualizacion');
    $legajo->registrarAcceso($admin, 'Descarga');

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('legajos/estadisticas')
            ->where('legajo.nombre', 'Estadística, Luz')
            ->where('estadisticas.resumen.intervenciones', 3)
            ->where('estadisticas.resumen.intervenciones_ultimos_30_dias', 1)
            ->where('estadisticas.resumen.ultima_intervencion', '2026-11-12')
            ->where('estadisticas.resumen.dias_desde_ultima', 8)
            ->where('estadisticas.resumen.dias_abierto', 102)
            ->where('estadisticas.resumen.derivaciones_pendientes', 1)
            ->where('estadisticas.resumen.firmas.porcentaje', 67)
            ->where('estadisticas.actividad.por_mes.valores', [1, 1, 0, 1])
            ->where('estadisticas.actividad.por_mes.intervalos.0.label', 'ago 26')
            ->where('estadisticas.actividad.dias_promedio_entre', 45)
            ->where('estadisticas.actividad.por_tipo.0', ['nombre' => 'Entrevista', 'total' => 2])
            ->where('estadisticas.circuito.dias_promedio_respuesta', 2)
            ->where('estadisticas.circuito.pendiente_mas_antigua_dias', 5)
            ->where('estadisticas.documentacion.firmas.sin_firma', 1)
            ->where('estadisticas.auditoria.total', 2)
            ->where('estadisticas.auditoria.descargas', 1)
            ->where('estadisticas.auditoria.por_usuario.0', ['nombre' => 'Admin Auditor', 'total' => 2])
            ->where('estadisticas.puntos_clave', [
                ['tema' => 'actividad', 'texto' => 'Se registraron 3 intervenciones desde la apertura (0,8 por mes en promedio).'],
                ['tema' => 'actividad', 'texto' => 'La última intervención fue el 12/11/2026 (hace 8 días).'],
                ['tema' => 'actividad', 'texto' => 'El tipo más frecuente es «Entrevista» (2 de 3).'],
                ['tema' => 'actividad', 'texto' => 'Intervinieron 2 profesionales; quien más intervino es Lic. Paula Díaz (2).'],
                ['tema' => 'circuito', 'texto' => '1 derivación espera respuesta; la más antigua lleva 5 días.'],
                ['tema' => 'documentacion', 'texto' => '1 intervención está sin la firma del responsable.'],
                ['tema' => 'auditoria', 'texto' => 'El legajo fue consultado 2 veces por 1 usuario; último acceso el 20/11/2026.'],
            ]));
});

test('an empty legajo explains that there is no activity yet', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('estadisticas.resumen.intervenciones', 0)
            ->where('estadisticas.resumen.ultima_intervencion', null)
            ->where('estadisticas.resumen.firmas.porcentaje', null)
            ->where('estadisticas.puntos_clave', [
                ['tema' => 'actividad', 'texto' => 'Todavía no hay intervenciones registradas en este legajo.'],
            ]));
});

test('only admins and coordinators see who accessed the legajo, and hidden sections stay hidden', function () {
    $consulta = User::factory()->create([
        'rol_id' => 3,
        'secciones_legajo_visibles' => ['estadisticas'],
    ]);
    $legajo = crearLegajoParaEstadisticas($consulta);
    $legajo->registrarAcceso($consulta, 'Visualizacion');

    $this->actingAs($consulta)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.nombre', null)
            ->where('legajo.nivel_riesgo', null)
            ->where('estadisticas.auditoria.total', 1)
            ->where('estadisticas.auditoria.puede_ver_detalle', false)
            ->where('estadisticas.auditoria.por_usuario', [])
            ->where('estadisticas.documentacion.auh', null)
            ->where('estadisticas.problematicas', null));
});

test('the statistics page shows the current problematica and its change history', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Lic. Paula Díaz']);
    $legajo = crearLegajoParaEstadisticas($admin);
    $consumo = Problematica::create(['nombre' => 'Consumo problemático']);
    $violencia = Problematica::create(['nombre' => 'Violencia familiar']);
    $legajo->asignarProblematica($consumo->id);
    $legajo->cambiarProblematica($violencia->id, null, null, 'Nueva evaluación del equipo.', Carbon::parse('2026-10-05'), $admin);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('estadisticas.problematicas', [
                'vigente' => 'Violencia familiar',
                'cambios' => 1,
                'historial' => [[
                    'fecha' => '2026-10-05',
                    'anterior' => 'Consumo problemático',
                    'nueva' => 'Violencia familiar',
                    'motivo' => 'Nueva evaluación del equipo.',
                    'registrado_por' => 'Lic. Paula Díaz',
                ]],
            ])
            ->where('estadisticas.puntos_clave', [
                ['tema' => 'actividad', 'texto' => 'Todavía no hay intervenciones registradas en este legajo.'],
                ['tema' => 'problematicas', 'texto' => 'La problemática cambió 1 vez; la vigente es «Violencia familiar».'],
            ]));
});

test('an open legajo warns when it goes too long without interventions according to its risk level', function (string $nivelRiesgo, string $ultimaIntervencion, array $alertas) {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);
    $legajo->update(['nivel_riesgo' => $nivelRiesgo]);
    $tipo = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    crearIntervencionParaEstadisticas($legajo, $tipo, $admin, $ultimaIntervencion, firmada: true);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('estadisticas.alertas', $alertas));
})->with([
    'critical risk after 8 days gets a warning' => ['Critico', '2026-11-12', [
        ['nivel' => 'aviso', 'texto' => 'Lleva 8 días sin intervenciones (riesgo crítico: aviso a los 7 días, alerta a los 15).'],
    ]],
    'critical risk after 16 days gets an alert' => ['Critico', '2026-11-04', [
        ['nivel' => 'alerta', 'texto' => 'Lleva 16 días sin intervenciones (riesgo crítico: aviso a los 7 días, alerta a los 15).'],
    ]],
    'low risk after 16 days has no alert' => ['Bajo', '2026-11-04', []],
]);

test('a legajo without interventions counts the days since it was opened', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('estadisticas.alertas', [
            ['nivel' => 'alerta', 'texto' => 'Desde la apertura pasaron 102 días sin intervenciones (riesgo medio: aviso a los 30 días, alerta a los 45).'],
        ]));
});

test('overdue tasks and referrals raise alerts and the ones about to expire raise warnings', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $destinatario = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);
    $tipo = TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true]);
    crearIntervencionParaEstadisticas($legajo, $tipo, $admin, '2026-11-19', firmada: true);

    crearTareaParaEstadisticas($legajo, $admin, 'pendiente', '2026-11-18');
    crearTareaParaEstadisticas($legajo, $admin, 'en_progreso', '2026-11-22');
    crearTareaParaEstadisticas($legajo, $admin, 'completada', '2026-11-01');
    crearTareaParaEstadisticas($legajo, $admin, 'pendiente', '2026-12-15');
    crearDerivacionParaEstadisticas($legajo, $admin, $destinatario, 'pendiente', '2026-11-10 10:00:00')
        ->update(['fecha_limite' => '2026-11-19 12:00:00']);
    crearDerivacionParaEstadisticas($legajo, $admin, $destinatario, 'pendiente', '2026-11-15 10:00:00')
        ->update(['fecha_limite' => '2026-11-21 12:00:00']);
    crearDerivacionParaEstadisticas($legajo, $admin, $destinatario, 'aceptada', '2026-11-01 10:00:00', aceptadaEn: '2026-11-02 10:00:00')
        ->update(['fecha_limite' => '2026-11-05 12:00:00']);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('estadisticas.alertas', [
            ['nivel' => 'alerta', 'texto' => '1 tarea vencida sin completar.'],
            ['nivel' => 'alerta', 'texto' => '1 derivación sin respuesta con el plazo vencido.'],
            ['nivel' => 'aviso', 'texto' => '1 tarea vence en los próximos 3 días.'],
            ['nivel' => 'aviso', 'texto' => '1 derivación sin respuesta vence en los próximos 3 días.'],
        ]));
});

test('a closed legajo shows no follow-up alerts', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);
    $legajo->update(['estado' => 'Cerrado', 'fecha_cierre' => '2026-11-01']);
    crearTareaParaEstadisticas($legajo, $admin, 'pendiente', '2026-11-10');

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertInertia(fn (Assert $page) => $page->where('estadisticas.alertas', []));
});

test('the statistics page includes the national and provincial child protection laws', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);

    $this->actingAs($admin)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('marcoNormativo.leyes.0.numero', '26.061')
            ->where('marcoNormativo.leyes.1.numero', '13.298')
            ->where('marcoNormativo.leyenda', fn (string $leyenda) => str_contains($leyenda, 'Información confidencial')));
});

test('the legajo statistics are exported to Excel and the download is audited', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoParaEstadisticas($admin);

    $response = $this->actingAs($admin)
        ->get(route('legajos.estadisticas.exportar', $legajo))
        ->assertOk()
        ->assertDownload("estadisticas-legajo-{$legajo->numero_legajo}.xlsx");

    expect(IOFactory::load($response->getFile()->getPathname())->getSheetNames())
        ->toBe(['Resumen', 'Actividad', 'Problemáticas', 'Derivaciones', 'Documentación y accesos', 'Marco normativo'])
        ->and($legajo->accesos()->where('usuario_id', $admin->id)->pluck('tipo_accion')->all())
        ->toBe(['Descarga']);
});

test('users who cannot see the legajo statistics cannot export them', function () {
    $consulta = User::factory()->create([
        'rol_id' => 3,
        'secciones_legajo_visibles' => ['persona'],
    ]);
    $legajo = crearLegajoParaEstadisticas($consulta);

    $this->actingAs($consulta)
        ->get(route('legajos.estadisticas.exportar', $legajo))
        ->assertForbidden();

    expect($legajo->accesos()->count())->toBe(0);
});

function crearLegajoParaEstadisticas(User $usuario): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Luz',
        'apellido' => 'Estadística',
        'dni' => '41'.random_int(100000, 999999),
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'EST-'.uniqid(),
        'fecha_apertura' => '2026-08-10',
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
}

function crearIntervencionParaEstadisticas(Legajo $legajo, TipoIntervencion $tipo, User $profesional, string $fecha, bool $firmada): Intervencion
{
    return Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => $tipo->id,
        'profesional_id' => $profesional->id,
        'fecha_intervencion' => $fecha,
        'detalle' => 'Seguimiento.',
        'firma_nombre' => $firmada ? $profesional->name : null,
        'creado_por' => $profesional->id,
    ]);
}

function crearTareaParaEstadisticas(Legajo $legajo, User $usuario, string $estado, string $fechaLimite): Tarea
{
    return Tarea::create([
        'titulo' => 'Seguimiento',
        'prioridad' => 'normal',
        'estado' => $estado,
        'fecha_limite' => $fechaLimite,
        'asignado_a' => $usuario->id,
        'creado_por' => $usuario->id,
        'legajo_id' => $legajo->id,
    ]);
}

function crearDerivacionParaEstadisticas(Legajo $legajo, User $solicitante, User $destinatario, string $estado, string $creadaEn, ?string $aceptadaEn = null): DerivacionCaso
{
    $derivacion = DerivacionCaso::create([
        'legajo_id' => $legajo->id,
        'solicitado_por' => $solicitante->id,
        'destinatario_id' => $destinatario->id,
        'modo' => 'compartir',
        'estado' => $estado,
        'motivo' => 'Seguimiento conjunto',
        'aceptada_en' => $aceptadaEn,
    ]);
    $derivacion->forceFill(['created_at' => $creadaEn])->save();

    return $derivacion;
}
