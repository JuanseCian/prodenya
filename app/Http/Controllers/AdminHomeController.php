<?php

namespace App\Http\Controllers;

use App\Models\Legajo;
use App\Models\MailMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminHomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $usuariosPendientes = User::where('estado_cuenta', User::ESTADO_PENDIENTE)->count();
        $mensajesNoLeidos = MailMessage::where('is_read', false)->count();

        $legajosRecientes = Legajo::query()
            ->with('persona')
            ->latest('creado_en')
            ->take(5)
            ->get(['id', 'persona_id', 'numero_legajo', 'estado', 'creado_en']);

        return view('backend.home.home', compact(
            'usuariosPendientes',
            'mensajesNoLeidos',
            'legajosRecientes',
        ));
    }
}
