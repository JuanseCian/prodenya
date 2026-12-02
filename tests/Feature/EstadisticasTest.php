<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga y edición', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);
});

function crearPersonaConLegajo(User $usuario): array
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $persona = Persona::create([
        'nombre' => 'Ana',
        'apellido' => 'Prueba',
        'dni' => '30111222',
        'fecha_nacimiento' => '2010-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);
    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-222',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);

    return [$persona, $legajo];
}

test('closing and reopening a legajo updates its closure date', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);

    $this->actingAs($usuario)->patch(route('legajos.cerrar', $legajo), [
        'motivo_cierre' => 'Finalizó el acompañamiento por cumplimiento de objetivos.',
    ]);

    expect($legajo->fresh()->fecha_cierre?->toDateString())->toBe(today()->toDateString());
    expect($legajo->fresh()->motivo_cierre)->toBe('Finalizó el acompañamiento por cumplimiento de objetivos.')
        ->and($legajo->fresh()->cerrado_por)->toBe($usuario->id);

    $this->actingAs($usuario)->patch(route('legajos.reabrir', $legajo));

    expect($legajo->fresh()->fecha_cierre)->toBeNull()
        ->and($legajo->fresh()->motivo_cierre)->toBeNull()
        ->and($legajo->fresh()->cerrado_por)->toBeNull();
});

test('closing a legajo requires a reason', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [, $legajo] = crearPersonaConLegajo($usuario);

    $this->actingAs($usuario)
        ->patch(route('legajos.cerrar', $legajo), [])
        ->assertSessionHasErrors([
            'motivo_cierre' => 'Indicá el motivo por el que se cierra el legajo.',
        ]);

    expect($legajo->fresh()->estado)->toBe('Abierto')
        ->and($legajo->fresh()->fecha_cierre)->toBeNull();
});

test('statistics are role protected and expose the redesigned data contract', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);
    crearPersonaConLegajo($consulta);

    $this->actingAs($consulta)
        ->get(route('estadisticas', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('estadisticas/index')
            ->has('kpis.personasAltas')
            ->has('kpis.aperturas')
            ->has('kpis.cierres')
            ->has('kpis.enSeguimiento')
            ->has('kpis.casosRiesgoCritico')
            ->has('kpis.casosSinAsignar')
            ->where('kpis.tareas', 0)
            ->where('kpis.agenda', 0)
            ->has('intervencionesPorTipo')
            ->where('mapaBarrios.disponible', false)
            ->has('mapaBarrios.zonas'));

    $this->actingAs($consulta)
        ->get(route('estadisticas.legajos', ['preset' => 'hoy']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('estadisticas/legajos')
            ->where('kpis.aperturas', 1)
            ->where('legajosPorEstado.abiertos', 1));

    $this->actingAs($consulta)
        ->get(route('estadisticas.exportar', ['preset' => 'hoy']))
        ->assertDownload('estadisticas-'.today()->toDateString().'.csv');

    $sinRol = User::factory()->create(['rol_id' => null]);

    $this->actingAs($sinRol)->get(route('estadisticas'))->assertForbidden();
});

test('legajo statistics separate period flow from current caseload', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $legajoAntiguo] = crearPersonaConLegajo($usuario);
    $legajoAntiguo->update([
        'fecha_apertura' => today()->subYears(2),
        'nivel_riesgo' => 'Critico',
    ]);
    Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-333',
        'fecha_apertura' => today()->subYear(),
        'fecha_cierre' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Cerrado',
        'creado_por' => $usuario->id,
    ]);

    $this->actingAs($usuario)
        ->get(route('estadisticas.legajos', ['preset' => 'mes_actual']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('kpis.aperturas', 0)
            ->where('kpis.cierres', 1)
            ->where('kpis.enSeguimiento', 1)
            ->where('kpis.casosRiesgoCritico', 1)
            ->where('legajosPorEstado.abiertos', 1)
            ->where('legajosPorEstado.cerrados', 1));
});

test('selecting a problematica keeps the problematicas ranking unchanged', function () {
    $usuario = User::factory()->create(['rol_id' => 1]);
    [$persona, $legajo] = crearPersonaConLegajo($usuario);
    $otroLegajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'PRA-ANA-444',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Prueba',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
    $violencia = Problematica::create(['nombre' => 'Violencia']);
    $consumo = Problematica::create(['nombre' => 'Consumo']);
    $legajo->problematicas()->attach([$violencia->id, $consumo->id]);
    $otroLegajo->problematicas()->attach($violencia->id);

    $this->actingAs($usuario)
        ->get(route('estadisticas.problematicas', ['preset' => 'mes_actual', 'problematica' => $consumo->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('problematicaSeleccionada.id', $consumo->id)
            ->where('problematicas', fn ($ranking) => collect($ranking)->firstWhere('id', $violencia->id)['total'] === 2));
});

test('a legajo has an independent statistics page', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);
    [, $legajo] = crearPersonaConLegajo($consulta);

    $this->actingAs($consulta)
        ->get(route('legajos.estadisticas', $legajo))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('legajos/estadisticas')
            ->where('legajo.numero_legajo', 'PRA-ANA-222')
            ->has('estadisticas.actividad')
            ->has('estadisticas.circuito'));
});
