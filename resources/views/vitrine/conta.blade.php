@extends('vitrine.layout', ['tituloPagina' => 'Meus pedidos'])

@php
    $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

@push('head')<meta name="robots" content="noindex">@endpush

@section('conteudo')
    <div class="mx-auto max-w-2xl px-4 pt-10 md:px-6">
        <h1 class="font-titulo text-4xl font-semibold">Meus pedidos</h1>

        @if (! $email)
            @if (session('linkVencido'))
                <p class="mt-6 rounded-md bg-[#f6e7dc] px-4 py-3 text-sm text-[#8a3d1c]">
                    Este link venceu ou já não vale. Informe o e-mail abaixo e mandamos um novo.
                </p>
            @endif
            @if (session('linkEnviado'))
                <p class="mt-6 rounded-md bg-[#e3efe5] px-4 py-3 text-sm text-[#22552f]">
                    Se houver pedidos com esse e-mail, mandamos um link para vê-los. Confira a caixa de entrada (e o spam). O link vale por 30 minutos.
                </p>
            @endif
            <p class="text-suave mt-4">Informe o e-mail usado na compra. Mandamos um link para você ver os seus pedidos, sem precisar de senha.</p>
            <form method="post" action="{{ route('vitrine.conta.link') }}" class="mt-6 flex flex-col gap-3 sm:flex-row">
                @csrf
                <input type="email" name="email" required autocomplete="email" placeholder="seu@email.com" aria-label="E-mail"
                       class="border-borda bg-superficie flex-1 rounded-md border px-4 py-3 outline-none">
                <button class="bg-primaria text-sobre-primaria h-12 rounded-md px-6 font-semibold">Receber o link</button>
            </form>
            @error('email')<p class="mt-2 text-sm text-[#b4532a]">{{ $message }}</p>@enderror
        @else
            <div class="mt-2 flex items-center justify-between gap-3">
                <p class="text-suave text-sm">{{ $email }}</p>
                <form method="post" action="{{ route('vitrine.conta.sair') }}">@csrf<button class="text-link text-sm font-semibold underline">Sair</button></form>
            </div>
            @if ($pedidos->isEmpty())
                <p class="text-suave mt-8">Nenhum pedido com esse e-mail.</p>
            @else
                <ul class="divide-borda border-borda mt-6 divide-y border-y">
                    @foreach ($pedidos as $p)
                        <li>
                            <a href="{{ route('vitrine.pedido', $p->token) }}" class="flex items-center justify-between gap-4 py-4">
                                <span>
                                    <b>Pedido {{ $p->numeroFormatado() }}</b>
                                    <span class="text-suave block text-sm">{{ $p->created_at->format('d/m/Y') }} · {{ (int) $p->pecas }} {{ (int) $p->pecas === 1 ? 'peça' : 'peças' }}</span>
                                </span>
                                <span class="text-right">
                                    <span class="block font-semibold">{{ $dinheiro($p->total) }}</span>
                                    <span class="text-suave text-sm">{{ $p->rotuloSituacao() }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @endif
    </div>
@endsection
