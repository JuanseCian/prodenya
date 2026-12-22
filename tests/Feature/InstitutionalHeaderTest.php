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
        ->assertSee('Alte. Brown y José Luis Lazarte')
        ->assertSee('mailto:prodenya.sn@gmail.com', false)
        ->assertSee('08:00 a 14:00')
        ->assertSee(route('legal.privacidad'), false)
        ->assertSeeInOrder([route('legal.terminos').'"', 'Términos y condiciones', 'Leyes 26.061 y 13.298'], false)
        ->assertDontSee('type="email"', false);
});

test('the terms page cites the national and provincial child protection laws with their official texts', function () {
    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Marco normativo')
        ->assertSee('Ley N.º 26.061')
        ->assertSee('Ley N.º 13.298')
        ->assertSee('https://normas.gba.gob.ar/ar-b/ley/2005/13298/3569', false)
        ->assertSee('https://www.argentina.gob.ar/normativa/nacional/ley-26061-110778/texto', false);
});

test('the terms page sends guests back to the login and signed-in users back home', function () {
    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Última actualización: 11 de diciembre de 2026')
        ->assertSee('href="'.route('login').'"', false)
        ->assertSee('Volver al inicio de sesión');

    $this->actingAs(User::factory()->create(['rol_id' => 1]))
        ->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Volver al inicio')
        ->assertDontSee('Volver al inicio de sesión');
});

test('each legal page shares the institutional design, marks itself in the navigation and shows its key content', function (string $routeName, array $contenido) {
    $response = $this->get(route($routeName))
        ->assertOk()
        ->assertSee('Última actualización: 11 de diciembre de 2026')
        ->assertSeeInOrder($contenido);

    expect($response->getContent())->toMatch('#href="'.preg_quote(route($routeName), '#').'"\s+aria-current="page"#');
})->with([
    'privacy' => ['legal.privacidad', ['Privacidad y tratamiento de datos', 'Ley 25.326', 'diez años después de que la persona cumpla 18 años', 'Agencia de Acceso a la Información Pública']],
    'accessibility' => ['legal.accesibilidad', ['Accesibilidad', 'WCAG', 'Limitaciones conocidas', 'Ley 26.653']],
    'contact' => ['legal.contacto', ['Contacto institucional', 'Alte. Brown y José Luis Lazarte', 'prodenya.sn@gmail.com', 'Línea 102']],
]);

test('the footer includes the institutional contact details', function () {
    $this->actingAs(User::factory()->create(['rol_id' => 1]))
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['aria-label="Contacto institucional"', 'Alte. Brown y José Luis Lazarte', 'Lunes a viernes de 08:00 a 14:00', 'prodenya.sn@gmail.com'], false);
});

test('institutional information routes are available', function () {
    foreach (['legal.contacto', 'legal.privacidad', 'legal.accesibilidad'] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }

    $this->get(route('legal.ubicacion'))
        ->assertRedirectContains('google.com/maps/search');
});

test('the user menu shows the unread internal messages count next to Mensajes and the total on the avatar', function () {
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
        ->assertSeeInOrder(['data-unread-total', '>3</span>', 'Notificaciones', 'Mensajes', 'data-unread-messages >3</span>', 'Cerrar sesión'], false);
});

test('the sidebar groups the modules by task and only shows administration to administrators', function () {
    DB::table('roles')->insert(['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()]);
    $profesional = User::factory()->create(['rol_id' => 5]);
    $sidebar = fn (string $html): string => Str::betweenFirst($html, 'class="site-sidebar-nav"', '</nav>');

    $html = $this->actingAs($profesional)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Casos', 'Legajos', 'Actas', 'Tareas', 'Análisis', 'Estadísticas'])
        ->assertDontSee('Correo institucional')
        ->assertDontSee('Panel administrativo')
        ->getContent();

    expect($sidebar($html))->not->toContain(route('agenda.index').'"')
        ->not->toContain(route('comunicacion.index').'"');

    $admin = User::factory()->create(['rol_id' => 1]);

    $this->actingAs($admin)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Correo institucional', 'Administración', 'Panel administrativo', 'Auditoría']);
});

test('the mobile bottom bar shows the four main modules of each role and the side menu repeats every option', function () {
    DB::table('roles')->insert([
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
    $barra = fn (string $html): string => Str::between($html, 'class="site-mobile-bottom-nav"', '</nav>');
    $hoja = fn (string $html): string => Str::between($html, 'class="site-sheet-body"', 'site-sheet-account"');
    $cuentaHoja = fn (string $html): string => Str::between($html, 'site-sheet-account"', 'class="site-sheet-foot"');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 5]))->get(route('profile.edit'))->getContent();

    expect($barra($html))
        ->toContain(route('home').'"', route('legajos.index').'"', route('tareas.index').'"', route('actas.index').'"', 'data-sheet-open')
        ->not->toContain(route('agenda.index').'"')
        ->not->toContain(route('comunicacion.index').'"')
        ->and($hoja($html))->toContain(route('home').'"', route('legajos.index').'"', route('tareas.index').'"', route('actas.index').'"', route('estadisticas').'"')
        ->not->toContain(route('agenda.index').'"')
        ->not->toContain(route('comunicacion.index').'"')
        ->and($cuentaHoja($html))->toContain(route('comunicacion.index').'"', route('agenda.index').'"', route('profile.edit').'"')
        ->and($html)->toContain('action="'.route('logout').'" class="site-sheet-foot"');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 2]))->get(route('profile.edit'))->getContent();

    expect($barra($html))
        ->toContain(route('tareas.index').'"', route('actas.index').'"')
        ->not->toContain(route('comunicacion.index').'"')
        ->and($cuentaHoja($html))->toContain(route('comunicacion.index').'"')
        ->not->toContain(route('agenda.index').'"');
});

test('the user menu holds notifications, messages and agenda according to the role', function () {
    DB::table('roles')->insert([
        ['id' => 2, 'nombre' => 'operador', 'descripcion' => 'Carga', 'creado_en' => now()],
        ['id' => 5, 'nombre' => 'profesional', 'descripcion' => 'Intervenciones', 'creado_en' => now()],
    ]);
    $menu = fn (string $html): string => Str::betweenFirst($html, 'class="site-user-menu"', '</details>');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 5]))->get(route('profile.edit'))->getContent();

    expect($menu($html))
        ->toContain('data-avisos-toggle', 'data-avisos-panel', route('notificaciones.index'), route('comunicacion.index').'"', route('agenda.index').'"');

    $html = $this->actingAs(User::factory()->create(['rol_id' => 2]))->get(route('profile.edit'))->getContent();

    expect($menu($html))
        ->toContain('data-avisos-toggle', route('comunicacion.index').'"')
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
