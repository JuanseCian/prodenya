@extends('errors.layout')

@section('title', 'Sesión vencida')
@section('code')4<span>1</span>9@endsection
@section('heading', 'Tu sesión venció')
@section('message', 'Por seguridad, la página expiró. Recargala o ingresá de nuevo.')

@section('actions')
    <button type="button" class="error-button error-button--primary" onclick="window.location.reload()">Recargar página</button>
    <a href="{{ Route::has('login') ? route('login') : url('/') }}" class="error-button error-button--ghost">Ingresar de nuevo</a>
@endsection
