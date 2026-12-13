<?php

use App\Models\Legajo;
use App\Models\LegajoProblematicaCambio;
use App\Models\Problematica;
use App\Models\SubProblematica;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosNuevoLegajo(array $extra = []): array
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId([
        'nombre' => 'San Nicolás',
        'provincia_id' => $provincia,
        'codigo_postal' => 2900,
    ]);

    return [
        'nombre' => 'Mora',
        'apellido' => 'Problemática',
        'dni' => '42111222',
        'fecha_nacimiento' => '2012-03-04',
        'genero' => 'F',
        'provincia_id' => $provincia,
        'localidad_id' => $localidad,
        'abrir_legajo' => true,
        'legajo_nivel_riesgo' => 'Medio',
        'legajo_origen_derivacion' => 'Escuela',
        ...$extra,
    ];
}

test('choosing «Otros» requires saying which problem it is', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $otros = Problematica::create(['nombre' => 'Otros']);

    $this->actingAs($admin)
        ->post(route('legajos.store'), datosNuevoLegajo(['legajo_problematica_id' => $otros->id]))
        ->assertInvalid(['legajo_problematica_otros' => 'Contá brevemente cuál es la problemática «Otros».']);

    expect(Legajo::count())->toBe(0);
});

test('the «Otros» detail is stored with the legajo and shown in its view', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $otros = Problematica::create(['nombre' => 'Otros']);

    $response = $this->actingAs($admin)
        ->post(route('legajos.store'), datosNuevoLegajo([
            'legajo_problematica_id' => $otros->id,
            'legajo_problematica_otros' => 'Conflicto en la escuela',
        ]))
        ->assertSessionHasNoErrors();

    $legajo = Legajo::sole();
    $response->assertRedirect(route('legajos.show', $legajo));

    expect($legajo->problematicas()->sole()->pivot->detalle)->toBe('Conflicto en la escuela');

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.problematicas', ['Otros: Conflicto en la escuela'])
            ->where('legajo.problematica.detalle', 'Conflicto en la escuela'));
});

test('the detail is ignored when «Otros» is not chosen', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $salud = Problematica::create(['nombre' => 'Salud']);
    Problematica::create(['nombre' => 'Otros']);

    $this->actingAs($admin)
        ->post(route('legajos.store'), datosNuevoLegajo([
            'legajo_problematica_id' => $salud->id,
            'legajo_problematica_otros' => 'Texto que no corresponde',
        ]))
        ->assertSessionHasNoErrors();

    expect(Legajo::sole()->problematicas()->sole()->pivot->detalle)->toBeNull();
});

test('a legajo has a single problematica and its sub-problematica is required when it has any', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $abuso = Problematica::create(['nombre' => 'Abuso sexual']);
    $grooming = SubProblematica::create(['problematica_id' => $abuso->id, 'nombre' => 'Grooming o ciberacoso']);
    $salud = Problematica::create(['nombre' => 'Salud']);
    $deOtra = SubProblematica::create(['problematica_id' => $salud->id, 'nombre' => 'Discapacidad']);
    $datos = datosNuevoLegajo();

    $this->actingAs($admin)
        ->post(route('legajos.store'), [...$datos, 'legajo_problematica_id' => $abuso->id])
        ->assertInvalid(['legajo_sub_problematica_id' => 'Elegí la subproblemática.']);

    $this->actingAs($admin)
        ->post(route('legajos.store'), [
            ...$datos,
            'legajo_problematica_id' => $abuso->id,
            'legajo_sub_problematica_id' => $deOtra->id,
        ])
        ->assertInvalid(['legajo_sub_problematica_id' => 'La subproblemática no corresponde a la problemática elegida.']);

    $this->actingAs($admin)
        ->post(route('legajos.store'), [
            ...$datos,
            'legajo_problematica_id' => $abuso->id,
            'legajo_sub_problematica_id' => $grooming->id,
        ])
        ->assertSessionHasNoErrors();

    $vigente = Legajo::sole()->problematicas()->sole();

    expect($vigente->id)->toBe($abuso->id)
        ->and($vigente->pivot->sub_problematica_id)->toBe($grooming->id)
        ->and($vigente->etiquetaEnLegajo())->toBe('Abuso sexual: Grooming o ciberacoso');
});

test('changing the problematica keeps the previous one in the legajo history with its date and reason', function () {
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Lic. Paula Díaz']);
    $salud = Problematica::create(['nombre' => 'Salud']);
    $mental = SubProblematica::create(['problematica_id' => $salud->id, 'nombre' => 'Mental']);
    $abrigo = Problematica::create(['nombre' => 'Medidas de abrigo']);
    $institucion = SubProblematica::create(['problematica_id' => $abrigo->id, 'nombre' => 'Med. de abrigo en institución']);

    $this->actingAs($admin)->post(route('legajos.store'), datosNuevoLegajo([
        'legajo_problematica_id' => $salud->id,
        'legajo_sub_problematica_id' => $mental->id,
    ]))->assertSessionHasNoErrors();
    $legajo = Legajo::sole();

    $this->actingAs($admin)
        ->post(route('legajos.problematica.cambiar', $legajo), [
            'problematica_id' => $abrigo->id,
            'sub_problematica_id' => $institucion->id,
            'fecha_cambio' => today()->toDateString(),
        ])
        ->assertInvalid(['motivo' => 'Contá el motivo del cambio de problemática.']);

    $this->actingAs($admin)
        ->post(route('legajos.problematica.cambiar', $legajo), [
            'problematica_id' => $salud->id,
            'sub_problematica_id' => $mental->id,
            'fecha_cambio' => today()->toDateString(),
            'motivo' => 'Sin cambios reales.',
        ])
        ->assertInvalid(['problematica_id' => 'Elegí una problemática o subproblemática distinta de la actual.']);

    $this->actingAs($admin)
        ->post(route('legajos.problematica.cambiar', $legajo), [
            'problematica_id' => $abrigo->id,
            'sub_problematica_id' => $institucion->id,
            'fecha_cambio' => today()->toDateString(),
            'motivo' => 'Se dispuso una medida de abrigo en institución.',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('legajos.show', $legajo));

    expect($legajo->problematicas()->count())->toBe(1)
        ->and($legajo->problematicas()->sole()->id)->toBe($abrigo->id)
        ->and(LegajoProblematicaCambio::sole()->only(['problematica_anterior_id', 'sub_problematica_anterior_id', 'problematica_nueva_id', 'sub_problematica_nueva_id', 'registrado_por']))
        ->toBe([
            'problematica_anterior_id' => $salud->id,
            'sub_problematica_anterior_id' => $mental->id,
            'problematica_nueva_id' => $abrigo->id,
            'sub_problematica_nueva_id' => $institucion->id,
            'registrado_por' => $admin->id,
        ]);

    $this->actingAs($admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.problematica.nombre', 'Medidas de abrigo')
            ->where('legajo.problematica.sub_problematica', 'Med. de abrigo en institución')
            ->where('legajo.historial_problematica.0.anterior', 'Salud: Mental')
            ->where('legajo.historial_problematica.0.nueva', 'Medidas de abrigo: Med. de abrigo en institución')
            ->where('legajo.historial_problematica.0.motivo', 'Se dispuso una medida de abrigo en institución.')
            ->where('legajo.historial_problematica.0.registrado_por', 'Lic. Paula Díaz')
            ->has('problematicasDisponibles.0.sub_problematicas'));
});

test('only admin and administrativo can change the problematica of a legajo', function () {
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    $admin = User::factory()->create(['rol_id' => 1]);
    $profesional = User::factory()->create(['rol_id' => 5]);
    $salud = Problematica::create(['nombre' => 'Salud']);
    $identidad = Problematica::create(['nombre' => 'Identidad']);

    $this->actingAs($admin)->post(route('legajos.store'), datosNuevoLegajo(['legajo_problematica_id' => $salud->id]));
    $legajo = Legajo::sole();

    $this->actingAs($profesional)
        ->post(route('legajos.problematica.cambiar', $legajo), [
            'problematica_id' => $identidad->id,
            'fecha_cambio' => today()->toDateString(),
            'motivo' => 'Intento sin permiso.',
        ])
        ->assertForbidden();

    expect($legajo->problematicas()->sole()->id)->toBe($salud->id)
        ->and(LegajoProblematicaCambio::count())->toBe(0);
});

test('the new legajo form receives the «Otros» id', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $otros = Problematica::create(['nombre' => 'Otros']);

    $this->actingAs($admin)
        ->get(route('legajos.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('personas/create')
            ->where('problematicaOtrosId', $otros->id));
});
