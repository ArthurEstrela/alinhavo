@extends('vitrine.layout', ['tituloPagina' => 'Finalizar compra'])

@php $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); @endphp

@push('head')
    @if ($mpPublicKey)<script src="https://sdk.mercadopago.com/js/v2"></script>@endif
    <meta name="robots" content="noindex">
@endpush

@section('conteudo')
    @php
        $campo = 'border-borda bg-superficie w-full rounded-md border px-3 py-2.5 text-sm outline-none focus:border-texto';
    @endphp
    <div class="mx-auto max-w-5xl px-4 pt-8 md:px-6"
         x-data="checkout(@js([
            'subtotal' => $subtotal,
            'urlFrete' => route('vitrine.checkout.frete'),
            'urlEnviar' => route('vitrine.checkout.store'),
            'chaveMp' => $mpPublicKey,
            'simulada' => $simulada,
            'parcelas' => $parcelasMaximas,
         ]))">
        <h1 class="font-titulo text-4xl font-semibold">Finalizar compra</h1>
        @foreach ($avisos as $aviso)
            <p class="mt-4 rounded-md bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">{{ $aviso }}</p>
        @endforeach
        @unless ($pagamentoPronto)
            <p class="mt-4 rounded-md bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">A loja ainda está configurando o pagamento on-line. Fale com a loja pelo WhatsApp para comprar.</p>
        @endunless
        @if ($simulada)
            <p class="mt-4 rounded-md bg-[#fbefd9] px-4 py-3 text-sm text-[#7a4b06]">Ambiente de teste: o pagamento e o frete são simulados. Nenhum valor é cobrado.</p>
        @endif

        <form @submit.prevent="(forma === 'pix' || {{ $simulada ? 'true' : 'false' }}) && enviar().catch(() => {})" class="mt-6 grid gap-8 md:grid-cols-[1fr_20rem]" novalidate>
            <div class="flex flex-col gap-8">
                {{-- 1. Dados --}}
                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">1. Seus dados</h2>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="sm:col-span-2 text-sm">Nome completo
                            <input x-model="nome" autocomplete="name" required class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('nome')"></span>
                        </label>
                        <label class="text-sm">CPF
                            <input x-model="cpf" @input="cpf = mascaraCpf(cpf)" inputmode="numeric" required class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('cpf')"></span>
                        </label>
                        <label class="text-sm">Celular (WhatsApp)
                            <input x-model="telefone" @input="telefone = mascaraTelefone(telefone)" inputmode="tel" autocomplete="tel" required class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('telefone')"></span>
                        </label>
                        <label class="sm:col-span-2 text-sm">E-mail
                            <input x-model="email" type="email" autocomplete="email" required class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('email')"></span>
                        </label>
                    </div>
                </section>

                {{-- 2. Entrega --}}
                <section class="flex flex-col gap-3">
                    <h2 class="text-lg font-semibold">2. Entrega</h2>
                    <label class="text-sm sm:max-w-48">CEP
                        <input x-model="cep" @input="cep = mascaraCep(cep); if (cep.length === 9) buscarCep()" inputmode="numeric" autocomplete="postal-code" class="{{ $campo }} mt-1">
                    </label>
                    <p x-show="calculando" class="text-suave text-sm">Calculando o frete…</p>
                    <p x-show="erroFrete" x-text="erroFrete" class="text-sm text-[#b4532a]"></p>
                    <div class="flex flex-col gap-2" x-show="opcoes.length">
                        <template x-for="o in opcoes" :key="o.servico">
                            <label class="border-borda flex cursor-pointer items-center gap-3 rounded-md border p-3 text-sm" :class="servico === o.servico && 'border-primaria ring-1 ring-primaria'">
                                <input type="radio" name="frete" :value="o.servico" x-model.number="servico" class="accent-[var(--cor-primaria)]">
                                <span class="flex-1">
                                    <b x-text="o.servico === 0 ? 'Retirar na loja' : o.empresa + ' ' + o.nome"></b>
                                    <span class="text-suave block text-xs" x-text="o.servico === 0 ? 'Avisamos quando estiver separado' : (o.prazo ? 'Até ' + o.prazo + ' dias úteis' : '')"></span>
                                </span>
                                <b x-text="o.preco === 0 ? 'Grátis' : reais(o.preco)"></b>
                            </label>
                        </template>
                    </div>
                    <span class="text-xs text-[#b4532a]" x-text="erroDe('frete_servico')"></span>

                    <div x-show="servico !== null && !retirada" x-cloak class="grid gap-3 sm:grid-cols-6">
                        <label class="text-sm sm:col-span-4">Rua
                            <input x-model="logradouro" autocomplete="address-line1" class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('logradouro')"></span>
                        </label>
                        <label class="text-sm sm:col-span-2">Número
                            <input x-model="numero_endereco" class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('numero_endereco')"></span>
                        </label>
                        <label class="text-sm sm:col-span-3">Complemento
                            <input x-model="complemento" autocomplete="address-line2" class="{{ $campo }} mt-1">
                        </label>
                        <label class="text-sm sm:col-span-3">Bairro
                            <input x-model="bairro" class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('bairro')"></span>
                        </label>
                        <label class="text-sm sm:col-span-4">Cidade
                            <input x-model="cidade" class="{{ $campo }} mt-1">
                            <span class="text-xs text-[#b4532a]" x-text="erroDe('cidade')"></span>
                        </label>
                        <label class="text-sm sm:col-span-2">Estado
                            <input x-model="uf" maxlength="2" @input="uf = uf.toUpperCase()" class="{{ $campo }} mt-1 uppercase">
                        </label>
                    </div>
                </section>

                {{-- 3. Pagamento --}}
                <section class="flex flex-col gap-3" x-show="pronto" x-cloak>
                    <h2 class="text-lg font-semibold">3. Pagamento</h2>
                    <div class="flex gap-2">
                        <button type="button" @click="forma = 'pix'" :class="forma === 'pix' ? 'border-primaria bg-primaria text-sobre-primaria' : 'border-borda'" class="flex-1 rounded-md border py-3 text-sm font-semibold">Pix</button>
                        <button type="button" @click="forma = 'cartao'" :class="forma === 'cartao' ? 'border-primaria bg-primaria text-sobre-primaria' : 'border-borda'" class="flex-1 rounded-md border py-3 text-sm font-semibold">Cartão de crédito</button>
                    </div>
                    <p x-show="forma === 'pix'" class="text-suave text-sm">O QR code aparece na próxima tela. As peças ficam guardadas por {{ $loja->reserva_pix_minutos }} minutos.</p>

                    @if ($simulada)
                        <div x-show="forma === 'cartao'" class="grid gap-3 sm:grid-cols-2">
                            <label class="text-sm">Número do cartão (teste)
                                <input x-model="cartaoSim.numero" inputmode="numeric" placeholder="4111 1111 1111 1111" class="{{ $campo }} mt-1">
                                <span class="text-suave text-xs">Termina em 0002: o banco recusa.</span>
                            </label>
                            <label class="text-sm">Parcelas
                                <select x-model.number="cartaoSim.parcelas" class="{{ $campo }} mt-1">
                                    @for ($p = 1; $p <= $parcelasMaximas; $p++)<option value="{{ $p }}">{{ $p }}x</option>@endfor
                                </select>
                            </label>
                        </div>
                    @else
                        <div x-show="forma === 'cartao'" id="cartao-brick"></div>
                    @endif
                </section>

                <p x-show="erro" x-text="erro" role="alert" class="rounded-md bg-[#f6e1dc] px-4 py-3 text-sm text-[#8a2a1b]"></p>
            </div>

            {{-- Resumo --}}
            <aside class="border-borda bg-superficie flex h-fit flex-col gap-3 rounded-xl border p-5 md:sticky md:top-24">
                <h2 class="font-semibold">Resumo</h2>
                <ul class="flex flex-col gap-2 text-sm">
                    @foreach ($linhas as $l)
                        <li class="flex justify-between gap-3">
                            <span>{{ $l['quantidade'] }}× {{ $l['variacao']->produto->nome }} <span class="text-suave">{{ $l['variacao']->descricao() }}</span></span>
                            <span class="whitespace-nowrap">{{ $dinheiro($l['total']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <div class="border-borda flex flex-col gap-1 border-t pt-3 text-sm">
                    <div class="flex justify-between"><span>Subtotal</span><span>{{ $dinheiro($subtotal) }}</span></div>
                    <div class="flex justify-between"><span>Frete</span><span x-text="freteEscolhido ? (freteEscolhido.preco === 0 ? 'Grátis' : reais(freteEscolhido.preco)) : '—'"></span></div>
                    <div class="mt-1 flex justify-between text-base font-semibold"><span>Total</span><span x-text="reais(total)"></span></div>
                </div>
                <button x-show="forma === 'pix' || {{ $simulada ? 'true' : 'false' }}" :disabled="!pronto || enviando || {{ $pagamentoPronto ? 'false' : 'true' }}"
                        class="bg-primaria text-sobre-primaria h-12 rounded-md font-semibold disabled:opacity-50">
                    <span x-text="enviando ? 'Enviando…' : (forma === 'pix' ? 'Gerar o Pix' : 'Pagar com cartão')"></span>
                </button>
                <p x-show="forma === 'cartao' && !{{ $simulada ? 'true' : 'false' }}" class="text-suave text-xs">Preencha o cartão ao lado e use o botão de pagar dele.</p>
                <p class="text-suave text-xs">Seus dados são usados só para este pedido e a nota. Pagamento processado pelo Mercado Pago.</p>
            </aside>
        </form>
    </div>
@endsection
