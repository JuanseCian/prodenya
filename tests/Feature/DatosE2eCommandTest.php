<?php

use App\Models\Intervencion;
use App\Models\Legajo;
use App\Models\Persona;
use App\Models\TipoIntervencion;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesSeeder::class);
    $provincia = DB::table('provincias')->insertGetId(['nombre' => 'Buenos Aires']);
    DB::table('localidades')->insert(['nombre' => 'San Nicolás', 'provincia_id' => $provincia, 'codigo_postal' => 2900]);
});

test('it creates fictitious E2E users and a legajo, and removes only them', function () {
    $real = User::factory()->create(['email' => 'equipo@example.org']);

    Artisan::call('qa:datos-e2e');
    $datos = json_decode(trim(Artisan::output()), true);

    expect($datos['usuarios'])->toHaveKeys(['admin', 'profesional', 'profesional2', 'administrativo'])
        ->and(User::query()->where('email', 'like', '%@e2e.prodenya.test')->count())->toBe(4);

    $legajo = Legajo::findOrFail($datos['legajo']['id']);
    expect($legajo->persona->dni)->toStartWith('99');

    // Algo cargado durante la prueba, que cuelga del legajo y de un usuario E2E.
    Intervencion::create([
        'legajo_id' => $legajo->id,
        'tipo_intervencion_id' => TipoIntervencion::create(['nombre' => 'Entrevista', 'activo' => true])->id,
        'profesional_id' => $datos['usuarios']['profesional']['id'],
        'fecha_intervencion' => today()->toDateString(),
        'detalle' => 'Intervención E2E.',
    ]);

    $this->artisan('qa:datos-e2e', ['--limpiar' => true])->assertSuccessful();

    expect(User::query()->where('email', 'like', '%@e2e.prodenya.test')->count())->toBe(0)
        ->and(Persona::query()->where('dni', 'like', '99%')->count())->toBe(0)
        ->and(Legajo::query()->count())->toBe(0)
        ->and(Intervencion::query()->count())->toBe(0)
        ->and($real->fresh())->not->toBeNull();
});

test('it refuses to run outside a local environment', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('qa:datos-e2e')->assertFailed();

    expect(User::query()->where('email', 'like', '%@e2e.prodenya.test')->count())->toBe(0);
});
