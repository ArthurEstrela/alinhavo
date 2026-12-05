@extends('vitrine.layout')

@section('conteudo')
    @if ($banners->isNotEmpty())
        <section x-data="{ atual: 0, total: {{ $banners->count() }} }" x-init="if (total > 1) setInterval(() => { atual = (atual + 1) % total; $refs.trilho.scrollTo({ left: $refs.trilho.clientWidth * atual, behavior: 'smooth' }) }, 6000)" class="relative">
            <div x-ref="trilho" class="rolagem-sem-barra flex snap-x snap-mandatory overflow-x-auto"
                 @scroll.debounce.100ms="atual = Math.round($el.scrollLeft / $el.clientWidth)">
                @foreach ($banners as $banner)
                    @php $tag = $banner->link ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if ($banner->link) href="{{ $banner->link }}" @endif class="relative w-full shrink-0 snap-start">
                        <picture>
                            <source media="(max-width: 640px)" srcset="{{ $banner->url(800) }}">
                            <img src="{{ $banner->url(1600) }}" alt="{{ $banner->titulo ?? $loja->nome }}" class="aspect-[4/5] w-full object-cover sm:aspect-[21/8]" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                        </picture>
                        @if ($banner->titulo || $banner->subtitulo)
                            <div class="absolute inset-0 flex items-end bg-gradient-to-t from-black/55 via-black/10 to-transparent">
                                <div class="mx-auto w-full max-w-6xl px-4 pb-10 text-white md:px-6 md:pb-14">
                                    @if ($banner->titulo)<h2 class="font-titulo text-4xl font-semibold md:text-6xl">{{ $banner->titulo }}</h2>@endif
                                    @if ($banner->subtitulo)<p class="mt-2 max-w-xl text-base md:text-lg">{{ $banner->subtitulo }}</p>@endif
                                </div>
                            </div>
                        @endif
                    </{{ $tag }}>
                @endforeach
            </div>
            @if ($banners->count() > 1)
                <div class="absolute bottom-4 left-1/2 flex -translate-x-1/2 gap-2">
                    @foreach ($banners as $banner)
                        <button @click="atual = {{ $loop->index }}; $refs.trilho.scrollTo({ left: $refs.trilho.clientWidth * {{ $loop->index }}, behavior: 'smooth' })"
                                :class="atual === {{ $loop->index }} ? 'bg-white w-6' : 'bg-white/60 w-2'" class="h-2 rounded-full transition-all" aria-label="Banner {{ $loop->iteration }}"></button>
                    @endforeach
                </div>
            @endif
        </section>
    @else
        <section class="bg-primaria text-sobre-primaria">
            <div class="mx-auto max-w-6xl px-4 py-16 md:px-6 md:py-24">
                <h1 class="font-titulo text-5xl font-semibold md:text-7xl">{{ $loja->nome }}</h1>
                @if ($site['sobre'])<p class="mt-4 max-w-xl text-lg opacity-90">{{ \Illuminate\Support\Str::limit(strip_tags($site['sobre']), 180) }}</p>@endif
            </div>
        </section>
    @endif

    @if ($menu->isNotEmpty())
        <nav class="rolagem-sem-barra mx-auto flex max-w-6xl gap-2 overflow-x-auto px-4 pt-8 md:px-6" aria-label="Categorias">
            @foreach ($menu as $grupo)
                <a href="{{ route('vitrine.categoria', $grupo['slug']) }}" class="border-borda hover:border-texto shrink-0 rounded-full border px-4 py-2 text-sm font-medium">{{ $grupo['nome'] }}</a>
            @endforeach
        </nav>
    @endif

    @if ($destaques->isNotEmpty())
        <section class="mx-auto max-w-6xl px-4 pt-12 md:px-6">
            <h2 class="font-titulo mb-6 text-3xl font-semibold md:text-4xl">Destaques</h2>
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-4">
                @foreach ($destaques as $c) @include('vitrine.partes.cartao') @endforeach
            </div>
        </section>
    @endif

    <section class="mx-auto max-w-6xl px-4 pt-12 md:px-6">
        <div class="mb-6 flex items-end justify-between gap-4">
            <h2 class="font-titulo text-3xl font-semibold md:text-4xl">Novidades</h2>
            <a href="{{ route('vitrine.busca') }}" class="text-link text-sm font-semibold">Ver tudo →</a>
        </div>
        @if ($novidades->isEmpty())
            <p class="text-suave">Em breve, novidades por aqui.</p>
        @else
            <div class="grid grid-cols-2 gap-x-4 gap-y-8 md:grid-cols-4">
                @foreach ($novidades as $c) @include('vitrine.partes.cartao') @endforeach
            </div>
        @endif
    </section>
@endsection
