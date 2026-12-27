<?php

use App\Models\DerivacionCaso;
use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\TipoIntervencion;
use App\Models\User;
use App\Services\PuntajeService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00'));
    config(['puntaje.reglas_desde' => '2027-01-01', 'services.reuna.pendientes_desde' => '2027-01-01']);

    DB::table('roles')->insert(collect([
        1 => 'admin', 2 => 'operador', 4 => 'coordinador', 5 => 'profesional', 6 => 'administrativo',
    ])->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre, 'descripcion' => $nombre, 'creado_en' => now()])->values()->all());

    $this->coordinador = User::factory()->create(['rol_id' => 4]);
    $this->profesional = User::factory()->create(['rol_id' => 5]);
});

function legajoDeReglas(User $creador, array $datos = []): Legajo
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Luz',
        'apellido' => 'Ficticia',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'REG-'.uniqid(),
        'fecha_apertura' => '2027-01-02',
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $creador->id,
        ...$datos,
    ]);
}

function derivacionDeReglas(User $solicitante, User $destinatario, array $datos = []): DerivacionCaso
{
    return DerivacionCaso::create([
        'legajo_id' => legajoDeReglas($solicitante)->id,
        'solicitado_por' => $solicitante->id,
        'destinatario_id' => $destinatario->id,
        'modo' => DerivacionCaso::MODO_ADICIONAL,
        'estado' => DerivacionCaso::ESTADO_PENDIENTE,
        'motivo' => 'Seguimiento',
        ...$datos,
    ]);
}

function intervencionDeReglas(Legajo $legajo, User $profesional, string $fecha): Intervencion
{
    return Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => TipoIntervencion::firstOrCreate(['nombre' => 'Seguimiento'], ['activo' => true])->id,
        'profesional_id' => $profesional->id,
        'fecha_intervencion' => $fecha,
        'detalle' => 'Seguimiento de prueba.',
    ]);
}

function puntosDe(User $usuario, ?string $evento = null): int
{
    return (int) PuntajeMovimiento::query()
        ->where('usuario_id', $usuario->id)
        ->when($evento, fn ($query) => $query->where('evento', $evento))
        ->sum('puntos');
}

test('una tarea completada hasta su fecha límite suma un punto extra y reabrirla lo descuenta todo', function () {
    $puntaje = app(PuntajeService::class);
    $tarea = Tarea::create([
        'titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'completada',
        'fecha_limite' => '2027-03-10', 'completada_en' => now(), 'asignado_a' => $this->profesional->id, 'creado_por' => $this->coordinador->id,
    ]);

    $puntaje->registrarTareaCompletada($tarea);
    expect(puntosDe($this->profesional))->toBe(PuntajeService::PUNTOS_TAREA + PuntajeService::PUNTOS_TAREA_A_TIEMPO);

    $puntaje->revertirTareaCompletada($tarea);
    expect(puntosDe($this->profesional))->toBe(0);

    $tarea->update(['completada_en' => now()]);
    $puntaje->registrarTareaCompletada($tarea);
    expect(puntosDe($this->profesional, 'tarea.a_tiempo'))->toBe(2)
        ->and(puntosDe($this->profesional))->toBe(4);
});

test('una tarea completada después de su fecha límite no suma el extra', function () {
    $tarea = Tarea::create([
        'titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'urgente', 'estado' => 'completada',
        'fecha_limite' => '2027-03-09', 'completada_en' => now(), 'asignado_a' => $this->profesional->id, 'creado_por' => $this->coordinador->id,
    ]);

    app(PuntajeService::class)->registrarTareaCompletada($tarea);

    expect(puntosDe($this->profesional))->toBe(PuntajeService::PUNTOS_TAREA_URGENTE);
});

test('aceptar una derivación a tiempo suma y aceptarla tarde no', function () {
    $aTiempo = derivacionDeReglas($this->coordinador, $this->profesional, ['fecha_limite' => '2027-03-12']);
    $tarde = derivacionDeReglas($this->coordinador, $this->profesional, ['fecha_limite' => '2027-03-01']);

    $this->actingAs($this->profesional)->patch(route('derivaciones.aceptar', $aTiempo))->assertRedirect();
    $this->actingAs($this->profesional)->patch(route('derivaciones.aceptar', $tarde))->assertRedirect();

    expect(puntosDe($this->profesional, 'derivacion.respondida'))->toBe(PuntajeService::PUNTOS_DERIVACION_RESPONDIDA)
        ->and(PuntajeMovimiento::where('clave', "derivacion:{$tarde->id}:a_tiempo")->exists())->toBeFalse();
});

test('sin fecha límite la derivación tiene siete días para responderse', function () {
    $derivacion = derivacionDeReglas($this->coordinador, $this->profesional);
    $derivacion->forceFill(['created_at' => '2027-03-01 09:00'])->save();

    expect($derivacion->plazo()->toDateTimeString())->toBe('2027-03-08 23:59:59');
});

test('un rechazo con motivo válido suma, uno no válido resta y «Otro» queda pendiente', function () {
    $valido = derivacionDeReglas($this->coordinador, $this->profesional);
    $invalido = derivacionDeReglas($this->coordinador, $this->profesional);
    $otro = derivacionDeReglas($this->coordinador, $this->profesional);

    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $valido), ['motivo_rechazo_codigo' => 'licencia'])->assertRedirect();
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $invalido), ['motivo_rechazo_codigo' => 'carga_trabajo'])->assertRedirect();
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $otro), [
        'motivo_rechazo_codigo' => 'otro',
        'motivo_rechazo' => 'Explicación ficticia.',
    ])->assertRedirect();

    expect($valido->fresh()->rechazo_valoracion)->toBe(DerivacionCaso::VALORACION_VALIDO)
        ->and($invalido->fresh()->rechazo_valoracion)->toBe(DerivacionCaso::VALORACION_INVALIDO)
        ->and($otro->fresh())->rechazo_valoracion->toBe(DerivacionCaso::VALORACION_PENDIENTE)
        ->motivo_rechazo->toBe('Explicación ficticia.')
        ->and(puntosDe($this->profesional, 'derivacion.respondida'))->toBe(2)
        ->and(puntosDe($this->profesional, 'derivacion.rechazo_injustificado'))->toBe(PuntajeService::PUNTOS_RECHAZO_INJUSTIFICADO)
        ->and(PuntajeMovimiento::where('origen_type', $otro->getMorphClass())->where('origen_id', $otro->id)->exists())->toBeFalse();
});

test('el rechazo exige un motivo de la lista y explicación cuando es «Otro»', function () {
    $derivacion = derivacionDeReglas($this->coordinador, $this->profesional);

    $this->actingAs($this->profesional)
        ->patch(route('derivaciones.rechazar', $derivacion), ['motivo_rechazo_codigo' => 'porque_si'])
        ->assertSessionHasErrors('motivo_rechazo_codigo');

    $this->actingAs($this->profesional)
        ->patch(route('derivaciones.rechazar', $derivacion), ['motivo_rechazo_codigo' => 'otro', 'motivo_rechazo' => ''])
        ->assertSessionHasErrors('motivo_rechazo');

    expect($derivacion->fresh()->estado)->toBe(DerivacionCaso::ESTADO_PENDIENTE);
});

test('coordinación valora un rechazo y cambiar la valoración corrige los puntos', function () {
    $derivacion = derivacionDeReglas($this->coordinador, $this->profesional);
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $derivacion), [
        'motivo_rechazo_codigo' => 'otro',
        'motivo_rechazo' => 'Explicación ficticia.',
    ]);

    $this->actingAs($this->coordinador)
        ->patch(route('derivaciones.valorar', $derivacion), ['valoracion' => 'valido'])
        ->assertRedirect();
    expect(puntosDe($this->profesional))->toBe(2)
        ->and($derivacion->fresh()->rechazo_revisado_por)->toBe($this->coordinador->id);

    $this->actingAs($this->coordinador)
        ->patch(route('derivaciones.valorar', $derivacion), ['valoracion' => 'invalido'])
        ->assertRedirect();
    expect(puntosDe($this->profesional))->toBe(PuntajeService::PUNTOS_RECHAZO_INJUSTIFICADO)
        ->and(puntosDe($this->profesional, 'puntaje.correccion'))->toBe(-2);

    $this->actingAs($this->coordinador)->patch(route('derivaciones.valorar', $derivacion), ['valoracion' => 'valido']);
    expect(puntosDe($this->profesional))->toBe(2);
});

test('solo admin y coordinación pueden valorar un rechazo', function (int $rolId) {
    $derivacion = derivacionDeReglas($this->coordinador, $this->profesional);
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $derivacion), ['motivo_rechazo_codigo' => 'carga_trabajo']);

    $this->actingAs(User::factory()->create(['rol_id' => $rolId]))
        ->patch(route('derivaciones.valorar', $derivacion), ['valoracion' => 'valido'])
        ->assertForbidden();

    expect($derivacion->fresh()->rechazo_valoracion)->toBe(DerivacionCaso::VALORACION_INVALIDO);
})->with(['profesional' => 5, 'administrativo' => 6, 'operador' => 2]);

test('una derivación vencida sin responder resta una sola vez aunque el control corra dos veces', function () {
    $vencida = derivacionDeReglas($this->coordinador, $this->profesional, ['fecha_limite' => '2027-03-05']);
    $vigente = derivacionDeReglas($this->coordinador, $this->profesional, ['fecha_limite' => '2027-03-20']);

    $this->artisan('puntaje:controles')->assertSuccessful();
    $this->artisan('puntaje:controles')->assertSuccessful();

    expect(puntosDe($this->profesional, 'derivacion.sin_responder'))->toBe(PuntajeService::PUNTOS_DERIVACION_SIN_RESPONDER)
        ->and(PuntajeMovimiento::where('origen_id', $vigente->id)->where('evento', 'derivacion.sin_responder')->exists())->toBeFalse();

    $this->actingAs($this->profesional)->patch(route('derivaciones.aceptar', $vencida));
    expect(puntosDe($this->profesional))->toBe(PuntajeService::PUNTOS_DERIVACION_SIN_RESPONDER);
});

test('lo anterior al inicio de las reglas no suma ni resta', function () {
    $vieja = derivacionDeReglas($this->coordinador, $this->profesional, ['fecha_limite' => '2026-12-10']);
    $vieja->forceFill(['created_at' => '2026-12-01 09:00'])->save();

    $this->artisan('puntaje:controles')->assertSuccessful();
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $vieja), ['motivo_rechazo_codigo' => 'falta_tiempo']);

    expect(PuntajeMovimiento::count())->toBe(0);
});

test('un legajo que pasa el umbral de su riesgo resta una vez por ocasión', function () {
    // Riesgo medio: alerta a los 45 días.
    $legajo = legajoDeReglas($this->coordinador, ['nivel_riesgo' => 'Medio', 'profesional_id' => $this->profesional->id]);
    intervencionDeReglas($legajo, $this->profesional, '2027-01-20');

    $this->artisan('puntaje:controles');
    $this->artisan('puntaje:controles');
    expect(puntosDe($this->profesional, 'legajo.sin_seguimiento'))->toBe(PuntajeService::PUNTOS_LEGAJO_SIN_SEGUIMIENTO);

    intervencionDeReglas($legajo, $this->profesional, '2027-03-10');
    $this->artisan('puntaje:controles');
    expect(puntosDe($this->profesional, 'legajo.sin_seguimiento'))->toBe(-2);

    $this->travelTo(CarbonImmutable::parse('2027-04-25 10:00'));
    $this->artisan('puntaje:controles');
    expect(puntosDe($this->profesional, 'legajo.sin_seguimiento'))->toBe(-4);
});

test('el bono mensual se da a los legajos con seguimiento al día y no a los atrasados', function () {
    $alDia = legajoDeReglas($this->coordinador, ['fecha_apertura' => '2027-01-02', 'profesional_id' => $this->profesional->id]);
    intervencionDeReglas($alDia, $this->profesional, '2027-02-10');
    $otro = User::factory()->create(['rol_id' => 5]);
    $atrasado = legajoDeReglas($this->coordinador, ['fecha_apertura' => '2026-10-01', 'nivel_riesgo' => 'Critico', 'profesional_id' => $otro->id]);

    $this->artisan('puntaje:controles');
    $this->artisan('puntaje:controles');

    expect(PuntajeMovimiento::where('clave', "legajo:{$alDia->id}:al_dia:2027-02")->value('puntos'))->toBe(PuntajeService::PUNTOS_SEGUIMIENTO_AL_DIA)
        ->and(puntosDe($this->profesional, 'legajo.seguimiento_al_dia'))->toBe(1)
        ->and(puntosDe($otro, 'legajo.seguimiento_al_dia'))->toBe(0)
        ->and(PuntajeMovimiento::where('clave', 'like', "legajo:{$atrasado->id}:sin_seguimiento:%")->exists())->toBeTrue();
});

test('marcar en REUNA suma para quien marca y desmarcar lo descuenta', function () {
    $administrativo = User::factory()->create(['rol_id' => 6]);
    $legajo = legajoDeReglas($this->coordinador);
    $legajo->forceFill(['creado_en' => '2027-02-01'])->save();
    $intervencion = intervencionDeReglas($legajo, $this->profesional, '2027-02-02');
    $intervencion->forceFill(['creado_en' => '2027-02-02'])->save();

    $this->actingAs($administrativo)->post(route('reuna.cargas.store'), ['items' => [
        ['tipo' => 'legajo', 'id' => $legajo->id],
        ['tipo' => 'intervencion', 'id' => $intervencion->id],
    ]])->assertRedirect();
    $this->actingAs($administrativo)->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'legajo', 'id' => $legajo->id]]]);
    expect(puntosDe($administrativo, 'reuna.cargado'))->toBe(2);

    $this->actingAs($administrativo)->delete(route('reuna.cargas.destroy', ['intervencion', $intervencion->id]))->assertRedirect();
    expect(puntosDe($administrativo))->toBe(1);

    $this->actingAs($administrativo)->post(route('reuna.cargas.store'), ['items' => [['tipo' => 'intervencion', 'id' => $intervencion->id]]]);
    expect(puntosDe($administrativo))->toBe(2);
});

test('la página de Puntaje lista los rechazos que esperan revisión', function () {
    $derivacion = derivacionDeReglas($this->coordinador, $this->profesional);
    $this->actingAs($this->profesional)->patch(route('derivaciones.rechazar', $derivacion), [
        'motivo_rechazo_codigo' => 'otro',
        'motivo_rechazo' => 'Explicación ficticia.',
    ]);

    $this->withoutVite()
        ->actingAs($this->coordinador)
        ->get(route('estadisticas.ranking'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('rechazosPendientes', 1)
            ->where('rechazosPendientes.0.id', $derivacion->id)
            ->where('rechazosPendientes.0.motivo', 'Otro: Explicación ficticia.')
            ->where('rechazosPendientes.0.urlValorar', route('derivaciones.valorar', $derivacion))
            ->has('reglas'));
});
