<?php

use App\Models\Acta;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\User;
use App\Services\ActaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
        ['id' => 7, 'nombre' => 'administrativo', 'descripcion' => 'Carga administrativa', 'creado_en' => now()],
    ]);
    Storage::fake('local');

    $this->profesional = User::factory()->create(['rol_id' => 5, 'name' => 'Paula Díaz']);
    $this->administrativo = User::factory()->create(['rol_id' => 7, 'name' => 'Ana Ruiz']);
});

function firmaResponsableDePrueba(): string
{
    $imagen = imagecreatetruecolor(320, 80);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 255, 255, 255));
    imageline($imagen, 10, 60, 300, 20, imagecolorallocate($imagen, 44, 74, 94));
    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

test('a professional opening an acta comes preselected as its responsible', function () {
    $this->actingAs($this->profesional)
        ->get(route('actas.create', 'inicial'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profesionalPorDefecto', $this->profesional->id)
            ->where('profesionales.0.name', 'Paula Díaz')
            ->where('datos.operador', 'Paula Díaz'));

    $this->actingAs($this->profesional)
        ->post(route('actas.store', 'inicial'), [
            'profesional_id' => $this->profesional->id,
            'operador' => 'Otra persona',
            'compareciente_nombre' => 'Gómez, Marta',
            'firmas' => ['equipo' => ['nombre' => 'Otra persona', 'dibujo' => firmaResponsableDePrueba()]],
        ])
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->datos['operador'])->toBe('Paula Díaz')
        ->and($acta->firmas[0]['nombre'])->toBe('Paula Díaz');
});

test('an administrative user must choose the professional responsible for the acta', function () {
    $this->actingAs($this->administrativo)
        ->get(route('actas.create', 'inicial'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('profesionalPorDefecto', null)
            ->has('profesionales', 1));

    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'inicial'), ['compareciente_nombre' => 'Gómez, Marta'])
        ->assertSessionHasErrors(['profesional_id' => 'Elegí el profesional responsable del acta.']);

    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'inicial'), [
            'profesional_id' => $this->profesional->id,
            'compareciente_nombre' => 'Gómez, Marta',
            'firmas' => ['equipo' => ['nombre' => 'Otra persona', 'dibujo' => firmaResponsableDePrueba()]],
        ])
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->creado_por)->toBe($this->administrativo->id)
        ->and($acta->datos['operador'])->toBe('Paula Díaz')
        ->and($acta->firmas[0]['nombre'])->toBe('Paula Díaz');
});

test('only active, approved professionals can be chosen as responsible', function (string $caso) {
    $elegido = match ($caso) {
        'administrativo' => $this->administrativo,
        'inactivo' => User::factory()->create(['rol_id' => 5, 'activo' => false]),
        'pendiente' => User::factory()->create(['rol_id' => 5, 'estado_cuenta' => 'pendiente']),
        'inexistente' => null,
    };

    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'inicial'), [
            'profesional_id' => $elegido?->id ?? 999999,
            'compareciente_nombre' => 'Gómez, Marta',
        ])
        ->assertSessionHasErrors(['profesional_id' => 'El profesional elegido no es válido o está inactivo.']);

    expect(Acta::count())->toBe(0);
})->with(['administrativo', 'inactivo', 'pendiente', 'inexistente']);

test('the chosen professional is the professional of the intervention created in the legajo', function () {
    $legajo = crearLegajoDeActaResponsable($this->administrativo);

    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'telefonica'), [
            'profesional_id' => $this->profesional->id,
            'legajo_id' => $legajo->id,
            'relato' => 'Llamado de seguimiento.',
        ])
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();

    expect($acta->intervencion)->not->toBeNull()
        ->and($acta->intervencion->profesional_id)->toBe($this->profesional->id)
        ->and($acta->intervencion->creado_por)->toBe($this->administrativo->id)
        ->and(app(ActaService::class)->hoja($acta)['responsable_fijo'])->toBe('Paula Díaz');
});

test('AUH planillas do not take a responsible professional', function () {
    $this->actingAs($this->administrativo)
        ->post(route('actas.store', 'auh_nota_elevacion'), ['profesional_id' => $this->profesional->id])
        ->assertSessionHasErrors('profesional_id');
});

test('a draft can be downloaded before choosing the professional', function () {
    $this->actingAs($this->administrativo)
        ->postJson(route('actas.borrador', 'inicial'), ['compareciente_nombre' => 'Gómez, Marta'])
        ->assertOk();
});

test('correcting an acta keeps the person who loaded it as responsible', function () {
    $this->actingAs($this->profesional)
        ->post(route('actas.store', 'inicial'), ['profesional_id' => $this->profesional->id, 'compareciente_nombre' => 'Gómez, Marta'])
        ->assertSessionHasNoErrors();

    $acta = Acta::sole();
    $admin = User::factory()->create(['rol_id' => 1, 'name' => 'Admin General']);

    app(ActaService::class)->actualizar($acta, ['operador' => 'Admin General', 'relato' => 'Corregida.'], [], $admin);

    expect($acta->refresh()->datos['operador'])->toBe('Paula Díaz')
        ->and(app(ActaService::class)->hoja($acta)['responsable_fijo'])->toBe('Paula Díaz');
});

function crearLegajoDeActaResponsable(User $usuario): Legajo
{
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    $localidad = DB::table('localidades')->insertGetId(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
    $persona = Persona::create([
        'nombre' => 'Luz',
        'apellido' => 'Pérez',
        'dni' => '45111222',
        'fecha_nacimiento' => '2014-01-01',
        'genero' => 'F',
        'localidad_id' => $localidad,
        'activo' => true,
    ]);

    return Legajo::create([
        'persona_id' => $persona->id,
        'numero_legajo' => 'RESP-'.uniqid(),
        'fecha_apertura' => today(),
        'nivel_riesgo' => 'Bajo',
        'origen_derivacion' => 'Escuela',
        'estado' => 'Abierto',
        'creado_por' => $usuario->id,
    ]);
}
