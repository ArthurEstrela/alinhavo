@extends('errors.layout')
@section('codigo', '403')
@section('titulo', 'Sem acesso a esta página')
@section('texto')
{{ $exception->getMessage() !== '' && $exception->getMessage() !== 'This action is unauthorized.' ? $exception->getMessage() : 'Seu usuário não tem permissão para abrir isto. Se precisar, peça a quem administra a loja.' }}
@endsection
@section('voltar', '1')
