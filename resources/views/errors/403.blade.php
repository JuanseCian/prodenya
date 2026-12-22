@extends('errors.layout')

@section('title', 'Acceso restringido')
@section('code')4<span>0</span>3@endsection
@section('heading', 'No tenés permiso para ver esta página')
@section('message', 'Si necesitás acceso, pedíselo a un administrador.')

@section('actions')
    @include('errors.partials.acciones')
@endsection
