@extends('vitrine.layout', ['tituloPagina' => 'Sacola'])

@php $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); @endphp

@section('conteudo')
    <div class="mx-auto max-w-4xl px-4 pt-8 md:px-6">
        <h1 class="font-titulo text-4xl font-semibold">Sacola</h1>

        @foreach ($avisos as $aviso)
            <p class="mt-4 rounded-md bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">{{ $aviso }}</p>
        @endforeach
        @if ($errors->has('sacola'))
            <p class="mt-4 rounded-md bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">{{ $errors->first('sacola') }}</p>
        @endif
        @if (session('adicionado'))
            <p class="mt-4 rounded-md bg-[#e3efe5] px-4 py-3 text-sm text-[#22552f]">Adicionado à sacola.</p>
        @endif

        @if ($linhas->isEmpty())
            <div class="py-16 text-center">
                <p class="text-suave">Sua sacola está vazia.</p>
                <a href="{{ route('vitrine.inicio') }}" class="bg-primaria text-sobre-primaria mt-6 inline-flex h-11 items-center rounded-md px-6 font-semibold">Ver produtos</a>
            </div>
        @else
            <div class="mt-6 grid gap-8 md:grid-cols-[1fr_18rem]">
                <ul class="divide-borda border-borda divide-y border-y">
                    @foreach ($linhas as $l)
                        @php $v = $l['variacao']; $foto = $v->produto->fotos->firstWhere('cor', $v->valor2) ?? $v->produto->fotos->first(); @endphp
                        <li class="flex gap-4 py-4">
                            <a href="{{ route('vitrine.produto', $v->produto->slug) }}" class="bg-superficie aspect-[3/4] w-20 shrink-0 overflow-hidden rounded-md">
                                @if ($foto)<img src="{{ $foto->url(400) }}" alt="" class="size-full object-cover">@endif
                            </a>
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <a href="{{ route('vitrine.produto', $v->produto->slug) }}" class="font-medium">{{ $v->produto->nome }}</a>
                                <span class="text-suave text-sm">{{ $v->descricao() }}</span>
                                <div class="mt-auto flex flex-wrap items-center gap-3">
                                    <form method="post" action="{{ route('vitrine.sacola.alterar', $v->id) }}">
                                        @csrf @method('patch')
                                        <select name="quantidade" onchange="this.form.submit()" aria-label="Quantidade" class="border-borda bg-superficie rounded-md border px-2 py-1 text-sm">
                                            @for ($q = 1; $q <= max($l['quantidade'], min(10, $l['disponivel'])); $q++)
                                                <option value="{{ $q }}" @selected($q === $l['quantidade'])>{{ $q }}</option>
                                            @endfor
                                        </select>
                                    </form>
                                    <form method="post" action="{{ route('vitrine.sacola.remover', $v->id) }}">
                                        @csrf @method('delete')
                                        <button class="text-suave text-sm underline">Remover</button>
                                    </form>
                                </div>
                            </div>
                            <span class="font-semibold whitespace-nowrap">{{ $dinheiro($l['total']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <aside class="border-borda bg-superficie flex h-fit flex-col gap-3 rounded-xl border p-5">
                    <div class="flex justify-between"><span>Subtotal</span><span class="font-semibold">{{ $dinheiro($subtotal) }}</span></div>
                    <p class="text-suave text-xs">O frete é calculado na próxima etapa, pelo CEP.</p>
                    <a href="{{ route('vitrine.checkout') }}" class="bg-primaria text-sobre-primaria flex h-12 items-center justify-center rounded-md font-semibold">Finalizar compra</a>
                    <a href="{{ route('vitrine.inicio') }}" class="text-link text-center text-sm font-semibold">Continuar comprando</a>
                </aside>
            </div>
        @endif
    </div>
@endsection
