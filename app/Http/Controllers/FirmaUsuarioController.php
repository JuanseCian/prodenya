<?php

namespace App\Http\Controllers;

use App\Http\Requests\FirmaUsuarioRequest;
use App\Models\AuditoriaEvento;
use App\Models\User;
use App\Services\FirmaUsuarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Firma electrónica guardada. Cada usuario sube y usa solo la suya;
 * el administrador puede verla, cargarla o quitarla desde la administración de usuarios.
 */
class FirmaUsuarioController extends Controller
{
    public function __construct(private readonly FirmaUsuarioService $firmas) {}

    /**
     * La firma del usuario que inició sesión, para usarla en actas, intervenciones y planillas.
     */
    public function propia(Request $request): StreamedResponse
    {
        return $this->firmas->respuesta($request->user());
    }

    public function actualizarPropia(FirmaUsuarioRequest $request): RedirectResponse
    {
        $this->firmas->guardar($request->user(), $request->file('firma'));
        AuditoriaEvento::registrar('usuario.firma_actualizada', $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Firma guardada.']);

        return to_route('profile.edit');
    }

    public function borrarPropia(Request $request): RedirectResponse
    {
        $this->firmas->borrar($request->user());
        AuditoriaEvento::registrar('usuario.firma_eliminada', $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Firma eliminada.']);

        return to_route('profile.edit');
    }

    public function mostrar(User $user): StreamedResponse
    {
        return $this->firmas->respuesta($user);
    }

    public function actualizar(FirmaUsuarioRequest $request, User $user): RedirectResponse
    {
        $this->firmas->guardar($user, $request->file('firma'));
        AuditoriaEvento::registrar('usuario.firma_actualizada', $user, null, ['por_administracion' => true]);

        return back()->with('success', 'Se guardó la firma electrónica del usuario.');
    }

    public function borrar(User $user): RedirectResponse
    {
        $this->firmas->borrar($user);
        AuditoriaEvento::registrar('usuario.firma_eliminada', $user, null, ['por_administracion' => true]);

        return back()->with('success', 'Se quitó la firma electrónica del usuario.');
    }
}
