<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);
});

function crearLegajoConProblematicas(array $nombresProblematicas, User $creador): Legajo
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);
    $persona = Persona::create([
        'nombre' => 'Juan',
        'apellido' => 'Causa',
        'dni' => '45032239',
        'fecha_nacimiento' => '2008-01-01',
        'genero' => 'M',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    $legajo = Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'CAU-JUA-239',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Institución',
        'creado_por' => $creador->id,
    ]);

    $legajo->problematicas()->sync(
        collect($nombresProblematicas)
            ->map(fn (string $nombre) => Problematica::create(['nombre' => $nombre])->id)
            ->all(),
    );

    return $legajo;
}

test('the Entramados section stays hidden when the legajo is not tagged with juvenile criminal responsibility', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas(['Salud'], $admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.tiene_penal_juvenil', false)
            ->where('causasPenales', []));
});

test('it flags the legajo and degrades gracefully when Entramados cannot be reached', function () {
    config(['database.connections.entramados.database' => 'entramados_inexistente_para_tests']);

    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConProblematicas([Problematica::NOMBRE_PENAL_JUVENIL], $admin);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.tiene_penal_juvenil', true)
            ->where('causasPenales', []));
});
