<?php

use App\Models\Legajo;
use App\Models\Persona;
use App\Models\Problematica;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 3, 'nombre' => 'consulta', 'descripcion' => 'Solo lectura', 'creado_en' => now()],
    ]);

    $this->problematica = Problematica::create(['nombre' => 'Vulneración de derechos']);

    $this->buenosAires = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $this->santaFe = DB::table('provincias')->insertGetId(['nombre' => 'Santa Fe']);
    $this->sanNicolas = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás de los Arroyos',
        'provincia_id' => $this->buenosAires,
        'codigo_postal' => 2900,
    ]);
    $this->ramallo = DB::table('localidades')->insertGetId([
        'nombre' => 'Ramallo',
        'provincia_id' => $this->buenosAires,
        'codigo_postal' => 2915,
    ]);
    $this->rosario = DB::table('localidades')->insertGetId([
        'nombre' => 'Rosario',
        'provincia_id' => $this->santaFe,
        'codigo_postal' => 2000,
    ]);
    $this->barrioCentro = DB::table('barrios')->insertGetId(['nombre' => 'Centro', 'localidad_id' => $this->sanNicolas]);
    $this->barrioRamallo = DB::table('barrios')->insertGetId(['nombre' => 'Villa General Savio', 'localidad_id' => $this->ramallo]);
});

/**
 * @param  array<string, int|null>  $ubicacion
 * @return array<string, mixed>
 */
function datosEdicionConUbicacion(Problematica $problematica, array $ubicacion): array
{
    return [
        'nivel_riesgo' => 'Medio',
        'origen_derivacion' => 'Institución',
        'problematicas' => [$problematica->id],
        ...$ubicacion,
    ];
}

function crearLegajoConUbicacion(User $creador, int $localidadId, ?int $barrioId = null): Legajo
{
    $persona = Persona::create([
        'nombre' => 'Ana',
        'apellido' => 'Ubicada',
        'dni' => '30111333',
        'fecha_nacimiento' => '2010-01-01',
        'genero' => 'F',
        'localidad_id' => $localidadId,
        'barrio_id' => $barrioId,
        'direccion_calle' => 'Mitre',
        'direccion_numero' => '120',
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'UBI-ANA-333',
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Institución',
        'estado' => 'Abierto',
        'creado_por' => $creador->id,
    ]);
}

test('the legajo detail shows the persona province, city, neighbourhood and address', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConUbicacion($admin, $this->sanNicolas, $this->barrioCentro);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('legajo.persona.ubicacion.provincia', 'Buenos Aires')
            ->where('legajo.persona.ubicacion.localidad', 'San Nicolás de los Arroyos')
            ->where('legajo.persona.ubicacion.barrio', 'Centro')
            ->where('legajo.persona.ubicacion.direccion_calle', 'Mitre')
            ->where('legajo.persona.ubicacion.direccion_numero', '120')
            ->has('provincias', 2));
});

test('editing the legajo also updates the persona location and address', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConUbicacion($admin, $this->sanNicolas, $this->barrioCentro);

    $this->actingAs($admin)
        ->put(route('legajos.update', $legajo), datosEdicionConUbicacion($this->problematica, [
            'provincia_id' => $this->buenosAires,
            'localidad_id' => $this->ramallo,
            'barrio_id' => $this->barrioRamallo,
            'direccion_calle' => 'Belgrano',
            'direccion_numero' => '455',
            'direccion_piso_depto' => '2 B',
        ]))
        ->assertRedirect(route('legajos.show', $legajo));

    expect($legajo->persona->refresh())
        ->localidad_id->toBe($this->ramallo)
        ->barrio_id->toBe($this->barrioRamallo)
        ->direccion_calle->toBe('Belgrano')
        ->direccion_numero->toBe('455')
        ->direccion_piso_depto->toBe('2 B');
});

test('the location must be consistent between province, city and neighbourhood', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $legajo = crearLegajoConUbicacion($admin, $this->sanNicolas, $this->barrioCentro);

    $this->actingAs($admin)
        ->put(route('legajos.update', $legajo), datosEdicionConUbicacion($this->problematica, [
            'provincia_id' => $this->buenosAires,
            'localidad_id' => $this->rosario,
            'barrio_id' => $this->barrioCentro,
        ]))
        ->assertSessionHasErrors(['localidad_id', 'barrio_id']);

    expect($legajo->persona->refresh()->localidad_id)->toBe($this->sanNicolas);
});

test('read only users see the location but cannot edit it', function () {
    $consulta = User::factory()->create(['rol_id' => 3]);
    $legajo = crearLegajoConUbicacion($consulta, $this->sanNicolas);

    $this->actingAs($consulta)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn ($page) => $page
            ->where('legajo.persona.ubicacion.localidad', 'San Nicolás de los Arroyos')
            ->where('puedeEditarLegajo', false)
            ->where('provincias', []));

    $this->actingAs($consulta)
        ->put(route('legajos.update', $legajo), datosEdicionConUbicacion($this->problematica, [
            'provincia_id' => $this->buenosAires,
            'localidad_id' => $this->ramallo,
        ]))
        ->assertForbidden();

    expect($legajo->persona->refresh()->localidad_id)->toBe($this->sanNicolas);
});
