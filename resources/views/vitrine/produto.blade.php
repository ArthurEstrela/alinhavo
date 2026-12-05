@extends('vitrine.layout', [
    'tituloPagina' => $produto->nome,
    'descricaoPagina' => $descricaoCurta,
    'imagemPagina' => $fotos[0]['grande'] ?? null,
])

@php
    $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $parcelas = max(1, (int) $loja->parcelas_maximas);
    $preco = (float) $produto->preco_venda;
@endphp

@push('head')
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $produto->nome,
        'description' => $descricaoCurta,
        'image' => collect($fotos)->pluck('grande')->map(fn ($u) => url($u))->all(),
        'sku' => (string) $produto->codigo,
        'offers' => [
            '@type' => 'Offer',
            'priceCurrency' => 'BRL',
            'price' => number_format($preco, 2, '.', ''),
            'availability' => $variacoes->sum('disponivel') > 0 ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'url' => url()->current(),
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('conteudo')
    <div class="mx-auto max-w-6xl px-4 pt-6 md:px-6"
         x-data="produto(@js($variacoes), @js($fotos), @js($cores))">
        <nav class="text-suave mb-4 text-xs" aria-label="Caminho">
            <a href="{{ route('vitrine.inicio') }}" class="hover:underline">Início</a>
            @if ($produto->categoria) / <a href="{{ route('vitrine.categoria', $produto->categoria->slug) }}" class="hover:underline">{{ trim(\Illuminate\Support\Str::afterLast($produto->categoria->nome, '›')) }}</a>@endif
        </nav>

        <div class="grid gap-8 md:grid-cols-[1.15fr_1fr] md:gap-12">
            {{-- Fotos --}}
            <div class="flex flex-col gap-3">
                <div class="bg-superficie aspect-[3/4] overflow-hidden rounded-xl">
                    @if (count($fotos))
                        <template x-for="(foto, i) in fotos" :key="foto.id">
                            <img x-show="i === fotoAtual" :src="foto.grande" :alt="@js($produto->nome)" class="size-full object-cover">
                        </template>
                        <noscript><img src="{{ $fotos[0]['grande'] }}" alt="{{ $produto->nome }}" class="size-full object-cover"></noscript>
                    @else
                        <div class="text-suave flex size-full items-center justify-center">Sem foto</div>
                    @endif
                </div>
                <div class="rolagem-sem-barra flex gap-2 overflow-x-auto" x-show="fotos.length > 1">
                    <template x-for="(foto, i) in fotos" :key="foto.id">
                        <button @click="fotoAtual = i" :class="i === fotoAtual ? 'ring-2 ring-primaria' : 'opacity-70'" class="aspect-[3/4] w-16 shrink-0 overflow-hidden rounded-md" :aria-label="'Foto ' + (i + 1)">
                            <img :src="foto.miniatura" alt="" class="size-full object-cover">
                        </button>
                    </template>
                </div>
            </div>

            {{-- Escolha --}}
            <div class="flex flex-col gap-6 md:sticky md:top-24 md:self-start">
                <div>
                    <h1 class="font-titulo text-3xl leading-tight font-semibold md:text-4xl">{{ $produto->nome }}</h1>
                    <p class="mt-3 text-2xl font-semibold">{{ $dinheiro($preco) }}</p>
                    @if ($parcelas > 1)
                        <p class="text-suave text-sm">ou {{ $parcelas }}x de {{ $dinheiro($preco / $parcelas) }} sem juros</p>
                    @endif
                </div>

                @if (count($cores))
                    <fieldset>
                        <legend class="mb-2 text-sm font-semibold">{{ $rotuloCor }}: <span class="text-suave font-normal" x-text="cor ?? 'escolha'"></span></legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($cores as $c)
                                <button type="button" @click="escolherCor(@js($c))"
                                        :class="cor === @js($c) ? 'border-primaria bg-primaria text-sobre-primaria' : (temCor(@js($c)) ? 'border-borda' : 'border-borda text-suave line-through')"
                                        class="rounded-full border px-4 py-2 text-sm">{{ $c }}</button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if (count($tamanhos))
                    <fieldset>
                        <legend class="mb-2 text-sm font-semibold">{{ $rotuloTamanho }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($tamanhos as $t)
                                <button type="button" @click="temTamanho(@js($t)) && (tamanho = @js($t))" :disabled="!temTamanho(@js($t))"
                                        :class="tamanho === @js($t) ? 'border-primaria bg-primaria text-sobre-primaria' : (temTamanho(@js($t)) ? 'border-borda hover:border-texto' : 'border-borda text-suave line-through cursor-not-allowed')"
                                        class="min-w-12 rounded-md border px-3 py-2.5 text-sm font-medium">{{ $t }}</button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <p x-show="ultimas !== null" x-cloak class="text-sm font-semibold text-[#b4532a]">
                    <span x-text="ultimas === 1 ? 'Última peça!' : 'Últimas ' + ultimas + ' peças!'"></span>
                </p>

                @if ($errors->has('sacola'))
                    <p class="text-sm font-semibold text-[#b4532a]">{{ $errors->first('sacola') }}</p>
                @endif
                @if ($variacoes->sum('disponivel') > 0)
                    <form method="post" action="{{ route('vitrine.sacola.adicionar') }}" class="flex flex-col gap-2">
                        @csrf
                        <input type="hidden" name="variacao_id" :value="escolhida ? escolhida.id : ''">
                        <button :disabled="!pronta" class="bg-primaria text-sobre-primaria h-12 rounded-md font-semibold transition disabled:opacity-50">
                            <span x-text="pronta ? 'Adicionar à sacola' : (@js(count($cores) > 0) && !cor ? 'Escolha a ' + @js(mb_strtolower($rotuloCor)) : 'Escolha o ' + @js(mb_strtolower($rotuloTamanho)))">Adicionar à sacola</span>
                        </button>
                    </form>
                @else
                    <p class="border-borda rounded-md border py-3 text-center font-semibold">Esgotado</p>
                @endif

                @if ($produto->descricao)
                    <div class="border-borda border-t pt-6">
                        <h2 class="mb-2 text-sm font-semibold">Descrição</h2>
                        <div class="text-suave texto-rico text-sm leading-relaxed">{!! nl2br(e($produto->descricao)) !!}</div>
                    </div>
                @endif
                @if ($site['trocas'])
                    <a href="{{ route('vitrine.pagina', 'trocas') }}" class="text-link text-sm font-semibold">Trocas e devoluções →</a>
                @endif
            </div>
        </div>

        @if ($relacionados->isNotEmpty())
            <section class="pt-16">
                <h2 class="font-titulo mb-6 text-3xl font-semibold">Você também pode gostar</h2>
                <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-4">
                    @foreach ($relacionados as $c) @include('vitrine.partes.cartao') @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
