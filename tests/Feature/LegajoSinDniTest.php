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
    $this->admin = User::factory()->create(['rol_id' => 1]);
});

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function datosLegajoSinDni(array $extra = []): array
{
    $provincia = DB::table('provincias')->where('nombre', 'Buenos Aires')->value('id')
        ?? DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->where('nombre', 'San Nicolás')->value('id')
        ?? DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);

    return [
        'nombre' => 'Luz',
        'apellido' => 'García',
        'sin_dni' => true,
        'motivo_sin_dni' => 'en_tramite',
        'fecha_nacimiento' => '2026-10-01',
        'genero' => 'F',
        'provincia_id' => $provincia,
        'localidad_id' => $localidad,
        'abrir_legajo' => true,
        'legajo_problematica_id' => Problematica::firstOrCreate(['nombre' => 'Vulneración de derechos'])->id,
        'legajo_nivel_riesgo' => 'Alto',
        'legajo_origen_derivacion' => 'Hospital',
        ...$extra,
    ];
}

test('a legajo can be opened for a child without DNI, recording why', function () {
    $response = $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosLegajoSinDni())
        ->assertSessionHasNoErrors();

    $legajo = Legajo::sole();
    $response->assertRedirect(route('legajos.show', $legajo));

    expect($legajo->persona->dni)->toBeNull()
        ->and($legajo->persona->motivo_sin_dni)->toBe('en_tramite')
        ->and($legajo->numero_legajo)->toBe('GAR-LUZ-000');

    $this->actingAs($this->admin)
        ->get(route('legajos.show', $legajo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('legajo.persona.dni', null)
            ->where('legajo.persona.motivo_sin_dni', 'DNI en trámite'));
});

test('two children without DNI and the same initials get different legajo numbers', function () {
    $this->actingAs($this->admin)->post(route('legajos.store'), datosLegajoSinDni())->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('legajos.store'), datosLegajoSinDni(['motivo_sin_dni' => 'recien_nacido']))->assertSessionHasNoErrors();

    expect(Legajo::orderBy('id')->pluck('numero_legajo')->all())->toBe(['GAR-LUZ-000', 'GAR-LUZ-000-2']);
});

test('opening a legajo without DNI requires a valid reason', function (mixed $motivo, string $mensaje) {
    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosLegajoSinDni(['motivo_sin_dni' => $motivo]))
        ->assertInvalid(['motivo_sin_dni' => $mensaje]);

    expect(Legajo::count())->toBe(0);
})->with([
    'missing' => ['', 'Indicá por qué la persona no tiene DNI.'],
    'unknown' => ['porque si', 'Elegí uno de los motivos disponibles.'],
]);

test('the DNI is still required unless the person is marked as having none', function () {
    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosLegajoSinDni(['sin_dni' => false, 'motivo_sin_dni' => '']))
        ->assertInvalid(['dni' => 'Ingresá el DNI.']);

    $this->actingAs($this->admin)
        ->post(route('legajos.store'), datosLegajoSinDni(['dni' => '45111222']))
        ->assertInvalid(['dni' => 'Quitá el DNI o desmarcá «No tiene DNI o está en trámite».']);

    expect(Legajo::count())->toBe(0);
});

test('the missing DNI can be completed later when editing the legajo, without changing its number', function () {
    $this->actingAs($this->admin)->post(route('legajos.store'), datosLegajoSinDni());
    $legajo = Legajo::sole();

    $this->actingAs($this->admin)
        ->put(route('legajos.update', $legajo), [
            'nivel_riesgo' => 'Alto',
            'origen_derivacion' => 'Hospital',
            'dni' => '58.111.222',
        ])
        ->assertSessionHasNoErrors();

    expect($legajo->persona->fresh()->dni)->toBe('58111222')
        ->and($legajo->persona->fresh()->motivo_sin_dni)->toBeNull()
        ->and($legajo->fresh()->numero_legajo)->toBe('GAR-LUZ-000');
});

test('the DNI cannot be changed from the legajo once it is loaded, nor duplicate another person', function () {
    $datosAlta = datosLegajoSinDni();
    Persona::create(['nombre' => 'Ana', 'apellido' => 'Pérez', 'dni' => '58111222', 'fecha_nacimiento' => '2015-01-01', 'genero' => 'F', 'localidad_id' => $datosAlta['localidad_id'], 'activo' => true]);
    $this->actingAs($this->admin)->post(route('legajos.store'), $datosAlta);
    $legajo = Legajo::sole();
    $datos = ['nivel_riesgo' => 'Alto', 'origen_derivacion' => 'Hospital'];

    $this->actingAs($this->admin)
        ->put(route('legajos.update', $legajo), [...$datos, 'dni' => '58111222'])
        ->assertInvalid(['dni' => 'Ya existe otra persona registrada con ese DNI.']);

    $legajo->persona->update(['dni' => '59111222', 'motivo_sin_dni' => null]);

    $this->actingAs($this->admin)
        ->put(route('legajos.update', $legajo), [...$datos, 'dni' => '60111222'])
        ->assertInvalid(['dni' => 'El DNI de esta persona ya está cargado.']);

    expect($legajo->persona->fresh()->dni)->toBe('59111222');
});
