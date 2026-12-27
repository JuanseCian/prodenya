<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\PuntajeMovimiento;
use App\Models\Tarea;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga y edición', 'creado_en' => now()],
        ['id' => 4, 'nombre' => 'coordinador', 'descripcion' => 'Supervisión', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);

    $this->admin = User::factory()->create(['rol_id' => 1]);
    $this->ana = User::factory()->create(['rol_id' => 5, 'name' => 'Ana Primero', 'profesion' => 'Trabajadora social']);
    $this->bruno = User::factory()->create(['rol_id' => 2, 'name' => 'Bruno Segundo']);
});

function movimientoDe(User $usuario, int $puntos, string $evento, string $clave, mixed $cuando = null, ?object $origen = null): PuntajeMovimiento
{
    $movimiento = PuntajeMovimiento::create([
        'usuario_id' => $usuario->id,
        'puntos' => $puntos,
        'evento' => $evento,
        'clave' => $clave,
        'descripcion' => 'Movimiento de prueba.',
        'origen_type' => $origen?->getMorphClass(),
        'origen_id' => $origen?->getKey(),
    ]);
    $movimiento->forceFill(['creado_en' => $cuando ?? now()])->save();

    return $movimiento;
}

function legajoDeIntegrante(User $usuario): Legajo
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create(['nombre' => 'Luz', 'apellido' => 'Pérez', 'dni' => '45111222', 'fecha_nacimiento' => '2014-01-01', 'genero' => 'F', 'localidad_id' => $localidad, 'activo' => true]);

    return Legajo::create(['persona_id' => $persona->id, 'numero_legajo' => 'INT-222', 'fecha_apertura' => today(), 'nivel_riesgo' => 'Bajo', 'origen_derivacion' => 'Escuela', 'estado' => 'Abierto', 'creado_por' => $usuario->id]);
}

test('each ranking row links to the analysis of that member', function () {
    movimientoDe($this->ana, 5, 'tarea.completada', 'tarea:1:completada');

    $this->actingAs($this->admin)
        ->get(route('estadisticas.ranking'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('ranking.0.nombre', 'Ana Primero')
            ->where('ranking.0.url', route('estadisticas.ranking.integrante', [
                'usuario' => $this->ana,
                'periodo' => 'mes',
                'fecha' => now()->startOfMonth()->toDateString(),
            ])));
});

test('the member analysis breaks down the points of the period by concept and recent movements', function () {
    $legajo = legajoDeIntegrante($this->admin);
    $tarea = Tarea::create(['titulo' => 'Visita', 'tipo' => 'seguimiento', 'prioridad' => 'normal', 'estado' => 'completada', 'asignado_a' => $this->ana->id, 'creado_por' => $this->ana->id, 'legajo_id' => $legajo->id]);

    movimientoDe($this->ana, 3, 'intervencion.registrada', 'intervencion:1:registrada', now()->subMonthNoOverflow()->startOfMonth()->addDays(2));
    movimientoDe($this->ana, 3, 'intervencion.registrada', 'intervencion:2:registrada');
    movimientoDe($this->ana, 3, 'tarea.completada', "tarea:{$tarea->id}:completada", now(), $tarea);
    movimientoDe($this->ana, -3, 'tarea.reabierta', "tarea:{$tarea->id}:reabierta", now()->addMinute(), $tarea);
    movimientoDe($this->ana, 2, 'acta.registrada', 'acta:1:registrada');
    movimientoDe($this->bruno, 4, 'acta.registrada', 'acta:2:registrada');

    $this->actingAs($this->admin)
        ->get(route('estadisticas.ranking.integrante', $this->ana))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('estadisticas/puntaje-integrante')
            ->where('integrante.nombre', 'Ana Primero')
            ->where('integrante.profesion', 'Trabajadora social')
            ->where('integrante.posicion', 1)
            ->where('integrante.participantes', 2)
            ->where('periodo.periodo', 'mes')
            ->where('resumen.total', 5)
            ->where('resumen.sumados', 8)
            ->where('resumen.restados', -3)
            ->where('resumen.anterior', 3)
            ->where('resumen.movimientos', 4)
            ->where('resumen.historico', 8)
            // Equipo en el mes: 5 + 4 = 9 puntos entre 2 integrantes.
            ->where('resumen.promedioEquipo', 5)
            ->where('conceptos', [
                ['evento' => 'intervencion.registrada', 'concepto' => 'Intervenciones registradas', 'cantidad' => 1, 'puntos' => 3],
                ['evento' => 'acta.registrada', 'concepto' => 'Actas registradas', 'cantidad' => 1, 'puntos' => 2],
                ['evento' => 'tarea.completada', 'concepto' => 'Tareas completadas', 'cantidad' => 1, 'puntos' => 3],
                ['evento' => 'tarea.reabierta', 'concepto' => 'Tareas reabiertas', 'cantidad' => 1, 'puntos' => -3],
            ])
            ->has('evolucion.intervalos', 12)
            ->where('evolucion.puntos.11', 5)
            ->where('evolucion.puntos.10', 3)
            ->has('ultimos', 4)
            ->where('ultimos.0.concepto', 'Tareas reabiertas')
            ->where('ultimos.0.puntos', -3)
            ->where('ultimos.0.legajo', ['numero' => 'INT-222', 'url' => route('legajos.show', $legajo)])
            ->has('reglas'));
});

test('the member analysis can show a previous period', function () {
    movimientoDe($this->ana, 3, 'intervencion.registrada', 'intervencion:1:registrada', now()->subMonthNoOverflow()->startOfMonth()->addDays(2));
    movimientoDe($this->ana, 2, 'acta.registrada', 'acta:1:registrada');

    $mesAnterior = now()->subMonthNoOverflow()->startOfMonth()->toDateString();

    $this->actingAs($this->admin)
        ->get(route('estadisticas.ranking.integrante', ['usuario' => $this->ana, 'periodo' => 'mes', 'fecha' => $mesAnterior]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('periodo.fecha', $mesAnterior)
            ->where('periodo.siguiente', now()->startOfMonth()->toDateString())
            ->where('resumen.total', 3)
            ->where('resumen.historico', 5)
            ->has('ultimos', 1));

    $this->actingAs($this->admin)
        ->get(route('estadisticas.ranking', ['periodo' => 'anio']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('periodo.periodo', 'anio')
            ->where('periodo.siguiente', null)
            ->where('ranking.0.puntos', now()->month === 1 ? 2 : 5));
});

test('a coordinator can open the analysis and other roles cannot', function (int $rolId, int $estado) {
    $usuario = User::factory()->create(['rol_id' => $rolId]);

    $this->actingAs($usuario)
        ->get(route('estadisticas.ranking.integrante', $this->ana))
        ->assertStatus($estado);
})->with([
    'coordinador' => [4, 200],
    'profesional' => [5, 403],
    'operador' => [2, 403],
]);

test('only members of the ranking have an analysis page', function () {
    $inactivo = User::factory()->create(['rol_id' => 5, 'activo' => false]);

    $this->actingAs($this->admin)->get(route('estadisticas.ranking.integrante', $this->admin))->assertNotFound();
    $this->actingAs($this->admin)->get(route('estadisticas.ranking.integrante', $inactivo))->assertNotFound();
    $this->actingAs($this->admin)->get(route('estadisticas.ranking.integrante', 999999))->assertNotFound();
});
