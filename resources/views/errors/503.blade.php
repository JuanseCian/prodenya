@extends('errors.layout')

@section('title', 'Sistema en mantenimiento')
@section('code')5<span>0</span>3@endsection
@section('heading', 'Sistema en mantenimiento')
@section('message', 'Volvé a intentar en unos minutos. Los datos no se ven afectados.')

@section('actions')
    <button type="button" class="error-button error-button--primary" onclick="window.location.reload()">Reintentar</button>
@endsection
