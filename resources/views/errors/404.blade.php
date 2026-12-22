
@extends('errors.layout')

@section('title', 'Página no encontrada')

@section('code')
    4<span>0</span>4
@endsection

@section('heading', 'Página no encontrada')

@section('message', 'La dirección no existe o la página se movió.')

@section('actions')
    @include('errors.partials.acciones')
@endsection
