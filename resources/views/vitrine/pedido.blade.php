@extends('vitrine.layout', ['tituloPagina' => 'Pedido '.$pedido->numeroFormatado()])

@php
    $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $cores = ['aguardando_pagamento' => 'bg-[#fbefd9] text-[#7a4b06]', 'pago' => 'bg-[#e3efe5] text-[#22552f]', 'em_separacao' => 'bg-[#e3efe5] text-[#22552f]', 'enviado' => 'bg-[#e3ecf5] text-[#1f3a5f]', 'pronto_retirada' => 'bg-[#e3ecf5] text-[#1f3a5f]', 'entregue' => 'bg-[#e3efe5] text-[#22552f]', 'cancelado' => 'bg-[#f6e1dc] text-[#8a2a1b]', 'expirado' => 'bg-[#f6e1dc] text-[#8a2a1b]'];
@endphp

@push('head')<meta name="robots" content="noindex">@endpush

@section('conteudo')
    <div class="mx-auto max-w-3xl px-4 pt-8 md:px-6">
        <p class="text-suave text-sm">Pedido {{ $pedido->numeroFormatado() }} · {{ $pedido->created_at->format('d/m/Y H:i') }}</p>
        <h1 class="font-titulo mt-1 text-4xl font-semibold">
            @switch($pedido->situacao)
                @case('aguardando_pagamento') {{ $pedido->forma_pagamento === 'pix' ? 'Falta só pagar o Pix' : 'Pagamento em análise' }} @break
                @case('pago') Pedido confirmado! @break
                @case('em_separacao') Separando o seu pedido @break
                @case('enviado') Pedido a caminho @break
                @case('pronto_retirada') Pronto para retirar @break
                @case('entregue') Pedido entregue @break
                @case('expirado') O prazo do Pix acabou @break
                @case('cancelado') Pedido cancelado @break
                @default {{ $pedido->rotuloSituacao() }}
            @endswitch
        </h1>
        <span class="mt-3 inline-block rounded-full px-3 py-1 text-xs font-semibold {{ $cores[$pedido->situacao] ?? 'bg-superficie' }}">{{ $pedido->rotuloSituacao() }}</span>

        @if ($pedido->aguardandoPagamento() && $pedido->forma_pagamento === 'pix' && $pedido->pix_copia_cola)
            <section class="border-borda bg-superficie mt-6 flex flex-col items-center gap-4 rounded-xl border p-6 text-center"
                     x-data="pedidoPix(@js(['codigo' => $pedido->pix_copia_cola, 'urlSituacao' => route('vitrine.pedido.situacao', $pedido->token), 'expira' => $pedido->reserva_ate?->toIso8601String()]))">
                <p class="text-sm">Abra o app do banco, escolha <b>Pix › Pagar com QR code</b> ou use o <b>Copia e Cola</b>.</p>
                @if ($pedido->pix_qr_base64)
                    <img src="data:image/png;base64,{{ $pedido->pix_qr_base64 }}" alt="QR code do Pix" class="size-56">
                @else
                    <canvas x-ref="qr" class="size-56" aria-label="QR code do Pix"></canvas>
                @endif
                <p class="text-2xl font-semibold">{{ $dinheiro($pedido->total) }}</p>
                <button type="button" @click="copiar()" class="bg-primaria text-sobre-primaria h-11 rounded-md px-6 font-semibold">
                    <span x-text="copiado ? 'Código copiado!' : 'Copiar código Pix'"></span>
                </button>
                <p class="text-suave text-xs">As peças ficam guardadas por mais <b x-text="restante"></b>. Esta página atualiza sozinha quando o pagamento chegar.</p>
                @if ($simulada)
                    <form method="post" action="{{ route('vitrine.pedido.simular', $pedido->token) }}">
                        @csrf
                        <button class="text-link text-sm font-semibold underline">Simular pagamento (ambiente de teste)</button>
                    </form>
                @endif
            </section>
        @elseif ($pedido->aguardandoPagamento())
            <p class="text-suave mt-6">O Mercado Pago está analisando o pagamento com cartão. Avisamos por e-mail assim que for aprovado.</p>
        @elseif ($pedido->situacao === 'enviado')
            <p class="mt-6">Seu pedido foi enviado por {{ $pedido->frete_nome }}.
                @if ($pedido->rastreio) Código de rastreio: <a href="{{ $pedido->linkRastreio() }}" target="_blank" rel="noopener" class="text-link font-semibold underline">{{ $pedido->rastreio }}</a>.@endif</p>
        @elseif ($pedido->situacao === 'pronto_retirada')
            <p class="mt-6">Seu pedido está separado e pronto para retirar na loja{{ $retirada ? ': '.$retirada : '' }}.</p>
        @elseif ($pedido->situacao === 'em_separacao')
            <p class="mt-6">Estamos separando o seu pedido.</p>
        @elseif ($pedido->situacao === 'entregue')
            <p class="mt-6">Pedido entregue. Obrigado pela compra!</p>
        @elseif ($pedido->situacao === 'pago')
            <p class="mt-6">Recebemos o pagamento. {{ $pedido->entrega === 'retirada' ? 'Avisamos quando o pedido estiver separado para retirar.' : 'Avisamos por e-mail quando o pedido for enviado, com o código de rastreio.' }}</p>
        @elseif (in_array($pedido->situacao, ['expirado', 'cancelado']))
            <p class="text-suave mt-6">{{ $pedido->motivo_cancelamento }}. As peças voltaram para a loja. <a href="{{ route('vitrine.inicio') }}" class="text-link font-semibold underline">Fazer um pedido novo</a></p>
        @endif

        <section class="border-borda mt-8 flex flex-col gap-3 rounded-xl border p-5 text-sm">
            <h2 class="font-semibold">Itens</h2>
            @foreach ($pedido->itens as $item)
                <div class="flex justify-between gap-3"><span>{{ $item->quantidade }}× {{ $item->descricao }}</span><span>{{ $dinheiro($item->total) }}</span></div>
            @endforeach
            <div class="border-borda flex flex-col gap-1 border-t pt-3">
                <div class="flex justify-between"><span>Subtotal</span><span>{{ $dinheiro($pedido->subtotal) }}</span></div>
                <div class="flex justify-between"><span>{{ $pedido->frete_nome }}</span><span>{{ (float) $pedido->frete === 0.0 ? 'Grátis' : $dinheiro($pedido->frete) }}</span></div>
                <div class="flex justify-between text-base font-semibold"><span>Total</span><span>{{ $dinheiro($pedido->total) }}</span></div>
                @if ($pedido->forma_pagamento === 'cartao')<span class="text-suave">Cartão de crédito em {{ $pedido->parcelas }}x</span>@endif
            </div>
        </section>

        <section class="border-borda mt-4 rounded-xl border p-5 text-sm">
            <h2 class="mb-2 font-semibold">Entrega</h2>
            @if ($pedido->entrega === 'retirada')
                <p>Retirar na loja{{ $retirada ? ': '.$retirada : '' }}.</p>
            @else
                <p>{{ $pedido->logradouro }}, {{ $pedido->numero_endereco }}{{ $pedido->complemento ? ' – '.$pedido->complemento : '' }}<br>
                    {{ $pedido->bairro }} · {{ $pedido->cidade }}/{{ $pedido->uf }} · CEP {{ substr($pedido->cep, 0, 5) }}-{{ substr($pedido->cep, 5) }}</p>
                @if ($pedido->frete_prazo)<p class="text-suave mt-1">Prazo: até {{ $pedido->frete_prazo }} dias úteis depois do pagamento.</p>@endif
            @endif
        </section>
        <p class="text-suave mt-6 text-xs">Guarde o endereço desta página para acompanhar o pedido.</p>
    </div>
@endsection
