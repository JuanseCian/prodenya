<?php

use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\TipoIntervencion;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $this->admin = User::factory()->create(['rol_id' => DB::table('roles')->where('nombre', 'admin')->value('id')]);
});

function legajoConIntervenciones(User $creador, int $cantidad, string $tipo = 'Entrevista'): Legajo
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires '.uniqid()]);
    $localidad = DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Teo',
        'apellido' => 'Ficticio',
        'dni' => (string) random_int(40000000, 49999999),
        'fecha_nacimiento' => '2013-05-01',
        'genero' => 'M',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);
    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'TEO-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => Legajo::ESTADO_ABIERTO,
        'creado_por' => $creador->id,
    ]);
    $tipoId = TipoIntervencion::firstOrCreate(['nombre' => $tipo], ['activo' => true])->id;

    for ($i = 0; $i < $cantidad; $i++) {
        Intervencion::create([
            'legajo_id' => $legajo->id,
            'tipo_intervencion_id' => $tipoId,
            'profesional_id' => $creador->id,
            'fecha_intervencion' => today()->subDays($i)->toDateString(),
            'detalle' => "Intervención ficticia {$i}.",
        ]);
    }

    return $legajo;
}

test('the legajo page sends the latest twenty interventions and the total', function () {
    $legajo = legajoConIntervenciones($this->admin, 30);

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->has('intervenciones', 20)
            ->where('intervencionesTotal', 30)
            ->where('tiposIntervencion', ['Entrevista'])
            ->where('intervenciones.0.fecha', today()->format('d/m/Y')));
});

test('"ver más" returns the next page of interventions', function () {
    $legajo = legajoConIntervenciones($this->admin, 30);

    $this->actingAs($this->admin)
        ->getJson(route('legajos.intervenciones.index', ['legajo' => $legajo, 'desde' => 20]))
        ->assertOk()
        ->assertJsonCount(10, 'items')
        ->assertJsonPath('hay_mas', false)
        ->assertJsonPath('items.0.fecha', today()->subDays(20)->format('d/m/Y'));
});

test('the interventions page can be filtered by type', function () {
    $legajo = legajoConIntervenciones($this->admin, 3);
    $otroTipo = TipoIntervencion::firstOrCreate(['nombre' => 'Visita domiciliaria'], ['activo' => true]);
    Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => $otroTipo->id,
        'profesional_id' => $this->admin->id,
        'fecha_intervencion' => today()->subYear()->toDateString(),
        'detalle' => 'Visita ficticia.',
    ]);

    $this->actingAs($this->admin)
        ->getJson(route('legajos.intervenciones.index', ['legajo' => $legajo, 'tipo' => 'Visita domiciliaria']))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.tipo', 'Visita domiciliaria');
});

test('the interventions page requires the interventions section', function () {
    $legajo = legajoConIntervenciones($this->admin, 2);
    $profesional = User::factory()->create([
        'rol_id' => DB::table('roles')->where('nombre', 'profesional')->value('id'),
        'secciones_legajo_visibles' => ['persona'],
    ]);

    $this->actingAs($profesional)
        ->getJson(route('legajos.intervenciones.index', $legajo))
        ->assertForbidden();
});

test('the legajo page does not run more queries when it has more interventions', function () {
    $pocas = legajoConIntervenciones($this->admin, 2);
    $muchas = legajoConIntervenciones($this->admin, 25);

    $contar = function (Legajo $legajo): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->admin)->get(route('legajos.show', $legajo))->assertOk();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $consultas;
    };

    $contar($pocas);

    expect($contar($muchas))->toBe($contar($pocas));
});
