@extends('vitrine.layout', ['tituloPagina' => $titulo])

@section('conteudo')
    <article class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="font-titulo text-4xl font-semibold">{{ $titulo }}</h1>
        <div class="texto-rico mt-6 leading-relaxed">{!! nl2br(e($texto)) !!}</div>
    </article>
@endsection
