<?php

use App\Models\AuditoriaEvento;
use App\Models\FirmaUsuario;
use App\Models\User;
use App\Services\FirmaUsuarioService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake(FirmaUsuarioService::DISCO);

    DB::table('roles')->insert(collect([
        1 => 'admin', 2 => 'operador', 3 => 'consulta', 4 => 'coordinador',
        5 => 'profesional', 6 => 'administrativo', 7 => 'oficios',
    ])->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre, 'descripcion' => $nombre, 'creado_en' => now()])->values()->all());

    $this->admin = User::factory()->create(['rol_id' => 1]);
    $this->profesional = User::factory()->create(['rol_id' => 5]);
});

/**
 * Firma de prueba: fondo blanco con un trazo oscuro en el medio.
 */
function imagenDeFirma(int $ancho = 1200, int $alto = 400, string $tipo = 'png'): UploadedFile
{
    $imagen = imagecreatetruecolor($ancho, $alto);
    imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 255, 255, 255));
    imagefilledrectangle($imagen, (int) ($ancho * 0.2), (int) ($alto * 0.45), (int) ($ancho * 0.8), (int) ($alto * 0.55), (int) imagecolorallocate($imagen, 20, 40, 80));
    $ruta = tempnam(sys_get_temp_dir(), 'firma');
    $tipo === 'png' ? imagepng($imagen, $ruta) : imagejpeg($imagen, $ruta, 95);

    return new UploadedFile($ruta, "firma.{$tipo}", $tipo === 'png' ? 'image/png' : 'image/jpeg', null, true);
}

/**
 * Dibujo de prueba como lo manda el lienzo: PNG transparente con un trazo, en data URL.
 */
function dibujoDeFirma(bool $vacio = false): string
{
    $imagen = imagecreatetruecolor(640, 160);
    imagealphablending($imagen, false);
    imagesavealpha($imagen, true);
    imagefill($imagen, 0, 0, (int) imagecolorallocatealpha($imagen, 0, 0, 0, 127));

    if (! $vacio) {
        imagefilledrectangle($imagen, 100, 70, 500, 90, (int) imagecolorallocatealpha($imagen, 44, 74, 94, 0));
    }

    ob_start();
    imagepng($imagen);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

function archivoDeFirma(FirmaUsuario $firma): string
{
    return Storage::disk(FirmaUsuarioService::DISCO)->get($firma->path);
}

test('una foto de la firma se guarda como PNG recortado y con fondo transparente', function () {
    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()])
        ->assertRedirect(route('profile.edit'));

    $firma = $this->profesional->firmas()->sole();
    expect($firma->path)->toStartWith('firmas/')->toEndWith('.png')
        ->and($firma->origen)->toBe(FirmaUsuario::ORIGEN_IMAGEN);
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($firma->path);

    $imagen = imagecreatefromstring(archivoDeFirma($firma));
    expect(imagesx($imagen))->toBeLessThan(600)->toBeGreaterThan(300)
        ->and(imagesy($imagen))->toBeLessThan(60);

    $alfa = fn (int $x, int $y): int => (imagecolorat($imagen, $x, $y) >> 24) & 0x7F;
    expect($alfa(0, 0))->toBe(127)
        ->and($alfa(intdiv(imagesx($imagen), 2), intdiv(imagesy($imagen), 2)))->toBe(0);

    expect(AuditoriaEvento::query()->where('evento', 'usuario.firma_agregada')->count())->toBe(1);
});

test('una firma en JPG también se acepta y se guarda en PNG', function () {
    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), ['firma' => imagenDeFirma(800, 300, 'jpg')])
        ->assertSessionHasNoErrors();

    expect(substr(archivoDeFirma($this->profesional->firmas()->sole()), 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

test('la firma dibujada con el mouse se guarda recortada', function () {
    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), ['dibujo' => dibujoDeFirma()])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $firma = $this->profesional->firmas()->sole();
    $imagen = imagecreatefromstring(archivoDeFirma($firma));

    expect($firma->origen)->toBe(FirmaUsuario::ORIGEN_DIBUJO)
        ->and(imagesx($imagen))->toBeGreaterThan(370)->toBeLessThan(400)
        ->and(imagesy($imagen))->toBeGreaterThan(20)->toBeLessThan(40);
});

test('una firma dibujada vacía o mal armada no se guarda', function (string $dibujo, string $mensaje) {
    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), ['dibujo' => $dibujo])
        ->assertSessionHasErrors(['firma' => $mensaje]);

    expect($this->profesional->firmas()->count())->toBe(0)
        ->and(Storage::disk(FirmaUsuarioService::DISCO)->allFiles())->toBeEmpty();
})->with([
    'vacía' => fn () => [dibujoDeFirma(vacio: true), 'La firma está vacía.'],
    'base64 roto' => fn () => ['data:image/png;base64,%%%', 'No se pudo leer la firma dibujada.'],
    'no es una imagen' => fn () => ['data:image/png;base64,'.base64_encode('<?php echo 1;'), 'No se pudo leer la imagen de la firma.'],
]);

test('cada usuario puede tener hasta 2 firmas', function () {
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()]);
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['dibujo' => dibujoDeFirma()]);

    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), ['firma' => imagenDeFirma(900, 300)])
        ->assertSessionHasErrors(['firma' => 'Ya hay 2 firmas guardadas. Quitá una para agregar otra.']);

    expect($this->profesional->firmas()->count())->toBe(2)
        ->and(Storage::disk(FirmaUsuarioService::DISCO)->files(FirmaUsuarioService::CARPETA))->toHaveCount(2);
});

test('la firma solo acepta imágenes PNG o JPG de hasta 2 MB, o un dibujo', function (array $datos) {
    $this->actingAs($this->profesional)
        ->post(route('profile.firmas.store'), $datos)
        ->assertSessionHasErrors();

    expect($this->profesional->firmas()->count())->toBe(0);
})->with([
    'nada' => fn () => [[]],
    'pdf' => fn () => [['firma' => UploadedFile::fake()->create('firma.pdf', 10, 'application/pdf')]],
    'texto disfrazado de png' => fn () => [['firma' => UploadedFile::fake()->createWithContent('firma.png', '<?php echo 1;')]],
    'muy pesada' => fn () => [['firma' => UploadedFile::fake()->image('firma.png', 800, 300)->size(3000)]],
    'muy chica' => fn () => [['firma' => UploadedFile::fake()->image('firma.png', 10, 10)]],
    'dibujo que no es png' => fn () => [['dibujo' => 'data:image/svg+xml;base64,PHN2Zz4=']],
    'foto y dibujo juntos' => fn () => [['firma' => imagenDeFirma(), 'dibujo' => dibujoDeFirma()]],
]);

test('cada usuario ve solo sus propias firmas y sin caché compartida', function () {
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()]);
    $firma = $this->profesional->firmas()->sole();

    $this->actingAs($this->profesional)
        ->get(route('firma.propia', $firma))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderContains('Cache-Control', 'no-store');

    $this->actingAs($this->admin)->get(route('firma.propia', $firma))->assertNotFound();
    auth()->logout();
    $this->get(route('firma.propia', $firma))->assertRedirect();
});

test('quitar una firma borra su archivo y queda auditado; la ajena no se puede quitar', function () {
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()]);
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['dibujo' => dibujoDeFirma()]);
    [$primera, $segunda] = $this->profesional->firmas()->get()->all();

    $this->actingAs($this->admin)->delete(route('profile.firmas.destroy', $primera))->assertNotFound();
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($primera->path);

    $this->actingAs($this->profesional)->delete(route('profile.firmas.destroy', $primera))->assertRedirect(route('profile.edit'));

    Storage::disk(FirmaUsuarioService::DISCO)->assertMissing($primera->path);
    Storage::disk(FirmaUsuarioService::DISCO)->assertExists($segunda->path);
    expect($this->profesional->firmas()->pluck('id')->all())->toBe([$segunda->id])
        ->and(AuditoriaEvento::query()->where('evento', 'usuario.firma_eliminada')->exists())->toBeTrue();
});

test('el perfil y las páginas listan las firmas sin exponer la ruta del archivo', function () {
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()]);
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['dibujo' => dibujoDeFirma()]);
    [$primera, $segunda] = $this->profesional->firmas()->get()->all();

    $this->actingAs($this->profesional->refresh())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.firmas', [
                ['id' => $primera->id, 'url' => route('firma.propia', $primera)],
                ['id' => $segunda->id, 'url' => route('firma.propia', $segunda)],
            ])
            ->missing('auth.user.firma_path')
            ->missing('auth.user.firmas')
            ->has('firmas', 2)
            ->where('firmas.0.origen', 'imagen')
            ->where('firmas.1.origen', 'dibujo')
            ->missing('firmas.0.path')
            ->where('firmasMaximo', 2));
});

test('el administrador puede ver, cargar y quitar las firmas de otro usuario', function () {
    $this->actingAs($this->admin)
        ->from(route('admin.usuarios.index', ['usuario' => $this->profesional->id]))
        ->post(route('admin.usuarios.firmas.store', $this->profesional), ['firma' => imagenDeFirma()])
        ->assertRedirect(route('admin.usuarios.index', ['usuario' => $this->profesional->id]));

    $firma = $this->profesional->firmas()->sole();
    $parametros = ['user' => $this->profesional, 'firma' => $firma];

    $this->actingAs($this->admin)->get(route('admin.usuarios.firmas.show', $parametros))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($this->admin)
        ->get(route('admin.usuarios.index', ['usuario' => $this->profesional->id]))
        ->assertOk()
        ->assertSee('Firmas electrónicas')
        ->assertSee(route('admin.usuarios.firmas.show', $parametros), false);

    $this->actingAs($this->admin)
        ->get(route('admin.usuarios.firmas.show', ['user' => $this->admin, 'firma' => $firma]))
        ->assertNotFound();

    $this->actingAs($this->admin)->delete(route('admin.usuarios.firmas.destroy', $parametros))->assertRedirect();
    Storage::disk(FirmaUsuarioService::DISCO)->assertMissing($firma->path);
    expect($this->profesional->firmas()->count())->toBe(0);
});

test('solo el administrador gestiona firmas ajenas', function (int $rol) {
    $usuario = User::factory()->create(['rol_id' => $rol]);
    $this->actingAs($this->profesional)->post(route('profile.firmas.store'), ['firma' => imagenDeFirma()]);
    $parametros = ['user' => $this->profesional, 'firma' => $this->profesional->firmas()->sole()];

    $this->actingAs($usuario)->get(route('admin.usuarios.firmas.show', $parametros))->assertForbidden();
    $this->actingAs($usuario)->post(route('admin.usuarios.firmas.store', $this->profesional), ['firma' => imagenDeFirma()])->assertForbidden();
    $this->actingAs($usuario)->delete(route('admin.usuarios.firmas.destroy', $parametros))->assertForbidden();

    expect($this->profesional->firmas()->count())->toBe(1);
})->with(['coordinador' => 4, 'profesional' => 5, 'administrativo' => 6]);

test('la migración pasa la firma única anterior a la tabla de firmas, una sola vez', function () {
    DB::table('users')->where('id', $this->profesional->id)->update([
        'firma_path' => 'firmas/anterior.png',
        'firma_actualizada_en' => now()->subDay(),
    ]);
    $migracion = require database_path('migrations/2026_12_27_105307_create_firmas_usuario_table.php');

    $migracion->up();
    $migracion->up();

    $firma = $this->profesional->firmas()->sole();
    expect($firma->path)->toBe('firmas/anterior.png')
        ->and($firma->origen)->toBe(FirmaUsuario::ORIGEN_IMAGEN);
});
