<?php

namespace App\Http\Controllers;

use App\Http\Requests\FirmaUsuarioRequest;
use App\Models\AuditoriaEvento;
use App\Models\FirmaUsuario;
use App\Models\User;
use App\Services\FirmaUsuarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firmas electrónicas guardadas (hasta 2 por usuario). Cada usuario sube y usa solo las suyas;
 * el administrador puede verlas, cargarlas o quitarlas desde la administración de usuarios.
 */
class FirmaUsuarioController extends Controller
{
    public function __construct(private readonly FirmaUsuarioService $firmas) {}

    /**
     * Una firma del usuario que inició sesión, para usarla en actas, intervenciones y planillas.
     */
    public function propia(Request $request, FirmaUsuario $firma): StreamedResponse
    {
        abort_unless($firma->user_id === $request->user()->getKey(), 404);

        return $this->firmas->respuesta($firma);
    }

    public function agregarPropia(FirmaUsuarioRequest $request): RedirectResponse
    {
        $firma = $this->firmas->agregar($request->user(), $request->file('firma'), $request->string('dibujo')->value() ?: null);
        AuditoriaEvento::registrar('usuario.firma_agregada', $request->user(), null, ['origen' => $firma->origen]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Firma guardada.']);

        return to_route('profile.edit');
    }

    public function borrarPropia(Request $request, FirmaUsuario $firma): RedirectResponse
    {
        abort_unless($firma->user_id === $request->user()->getKey(), 404);

        $this->firmas->borrar($firma);
        AuditoriaEvento::registrar('usuario.firma_eliminada', $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Firma eliminada.']);

        return to_route('profile.edit');
    }

    public function mostrar(User $user, FirmaUsuario $firma): StreamedResponse
    {
        return $this->firmas->respuesta($firma);
    }

    public function agregar(FirmaUsuarioRequest $request, User $user): RedirectResponse
    {
        $firma = $this->firmas->agregar($user, $request->file('firma'), $request->string('dibujo')->value() ?: null);
        AuditoriaEvento::registrar('usuario.firma_agregada', $user, null, ['origen' => $firma->origen, 'por_administracion' => true]);

        return back()->with('success', 'Se guardó la firma electrónica del usuario.');
    }

    public function borrar(User $user, FirmaUsuario $firma): RedirectResponse
    {
        $this->firmas->borrar($firma);
        AuditoriaEvento::registrar('usuario.firma_eliminada', $user, null, ['por_administracion' => true]);

        return back()->with('success', 'Se quitó la firma electrónica del usuario.');
    }
}
