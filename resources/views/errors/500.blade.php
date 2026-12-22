@extends('errors.layout')

@section('title', 'Error del servidor')
@section('code')5<span>0</span>0@endsection
@section('heading', 'Algo salió mal')
@section('message', 'No se pudo completar la operación. Si se repite, avisá al equipo de sistemas.')

@section('actions')
    <button type="button" class="error-button error-button--primary" onclick="window.location.reload()">Reintentar</button>
    <a href="{{ url('/') }}" class="error-button error-button--ghost">Ir al inicio</a>
@endsection
