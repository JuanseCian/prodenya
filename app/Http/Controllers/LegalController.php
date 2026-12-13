<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class LegalController extends Controller
{
    public function terminos(): View
    {
        return view('legal.terminos');
    }

    public function contacto(): View
    {
        return view('legal.contacto');
    }

    public function privacidad(): View
    {
        return view('legal.privacidad');
    }

    public function accesibilidad(): View
    {
        return view('legal.accesibilidad');
    }

    public function ubicacion(): RedirectResponse
    {
        return redirect()->away('https://www.google.com/maps/search/?'.http_build_query([
            'api' => 1,
            'query' => 'Alte. Brown y José Luis Lazarte, San Nicolás de los Arroyos',
        ]));
    }
}
