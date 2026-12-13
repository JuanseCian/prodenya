<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    DB::table('roles')->insert([
        ['id' => 1, 'nombre' => 'admin', 'descripcion' => 'Acceso total', 'creado_en' => now()],
    ]);
});

test('authenticated pages outside the admin panel render the institutional header', function (string $routeName) {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route($routeName))
        ->assertOk()
        ->assertViewIs('layouts.frontend')
        ->assertSee('site-header', false)
        ->assertSee('Navegación principal', false);
})->with(['estadisticas', 'profile.edit']);

test('the admin panel keeps its own layout without the institutional header', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('admin.auditoria.index'))
        ->assertOk()
        ->assertViewIs('app')
        ->assertDontSee('site-header', false);
});

test('guests on the login screen do not get the institutional header', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('site-header', false);
});

test('the institutional footer shows official contact information', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Sistema de Promoción y Protección de los Derechos', false)
        ->assertSee('Alte. Brown y José Luis Lazarte')
        ->assertSee('prodenya.sn@gmail.com')
        ->assertSee('08:00 a 14:00')
        ->assertSee(route('legal.privacidad'), false);
});

test('institutional information routes are available', function () {
    foreach (['legal.contacto', 'legal.privacidad', 'legal.accesibilidad'] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }

    $this->get(route('legal.ubicacion'))
        ->assertRedirectContains('google.com/maps/search');
});

test('the sidebar shows the unread internal messages count next to Mensajes', function () {
    $admin = User::factory()->create(['rol_id' => 1]);
    $remitente = User::factory()->create(['rol_id' => 1]);
    $conversacionId = DB::table('conversaciones')->insertGetId([
        'tipo' => 'directa',
        'creado_por' => $remitente->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('conversacion_usuario')->insert([
        ['conversacion_id' => $conversacionId, 'usuario_id' => $admin->id, 'ultimo_leido_en' => null, 'created_at' => now(), 'updated_at' => now()],
        ['conversacion_id' => $conversacionId, 'usuario_id' => $remitente->id, 'ultimo_leido_en' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('mensajes')->insert(collect(range(1, 3))->map(fn (int $numero): array => [
        'conversacion_id' => $conversacionId,
        'usuario_id' => $remitente->id,
        'cuerpo' => "Mensaje {$numero}",
        'created_at' => now(),
        'updated_at' => now(),
    ])->all());

    expect($admin->mensajesSinLeer())->toBe(3);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('site-user-menu', false)
        ->assertSeeInOrder(['Mensajes', 'data-unread-messages >3</span>'], false)
        ->assertSee('Cerrar sesión');
});

test('the sidebar groups the modules by task and only shows administration to administrators', function () {
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    $profesional = User::factory()->create(['rol_id' => 5]);

    $this->actingAs($profesional)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Casos', 'Legajos', 'Actas', 'Tareas', 'Comunicación', 'Agenda', 'Mensajes', 'Análisis', 'Estadísticas'])
        ->assertSee(route('agenda.index'), false)
        ->assertSee(route('comunicacion.index'), false)
        ->assertDontSee('Correo institucional')
        ->assertDontSee('Panel administrativo');

    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Correo institucional', 'Administración', 'Panel administrativo', 'Auditoría']);
});

test('the mobile bottom bar shows the four main modules of each role and the rest go to the sheet', function () {
    DB::table('roles')->insert([
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
    $barra = fn (string $html): string => Str::between($html, 'class="site-mobile-bottom-nav"', '</nav>');
    $hoja = fn (string $html): string => Str::between($html, 'class="site-sheet-body"', 'class="site-sheet-account"');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 5]))->get(route('profile.edit'))->getContent();

    expect($barra($html))
        ->toContain(route('home').'"', route('legajos.index').'"', route('agenda.index').'"', route('comunicacion.index').'"', 'data-unread-messages', 'data-sheet-open')
        ->not->toContain(route('tareas.index').'"')
        ->and($hoja($html))->toContain(route('tareas.index').'"', route('actas.index').'"');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 2]))->get(route('profile.edit'))->getContent();

    expect($barra($html))
        ->toContain(route('comunicacion.index').'"', route('tareas.index').'"')
        ->not->toContain(route('agenda.index').'"');
});

test('statistics pages keep their own layout without the institutional header and sidebar', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('estadisticas'))
        ->assertOk()
        ->assertSee('class="site-shell has-own-layout"', false);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('class="site-shell"', false);
});

test('the institutional footer shows the agency and only shows the phone once it is configured', function () {
    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('Servicio Local de Promoción y Protección de Derechos')
        ->assertSee('https://www.sannicolas.gob.ar', false)
        ->assertDontSee('bi-telephone', false);

    config(['institucion.telefono' => '(0336) 442-0000']);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertSee('(0336) 442-0000')
        ->assertSee('href="tel:03364420000"', false);
});
