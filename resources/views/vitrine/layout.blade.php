@php
    $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $whats = $site['whatsapp'] ? preg_replace('/\D/', '', $site['whatsapp']) : null;
    if ($whats && strlen($whats) <= 11) { $whats = '55'.$whats; }
@endphp
<!DOCTYPE html>
<html lang="pt-BR" style="@foreach ($tema as $var => $valor){{ $var }}: {{ $valor }}; @endforeach">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($tituloPagina) ? $tituloPagina.' · '.$loja->nome : $loja->nome }}</title>
    <meta name="description" content="{{ $descricaoPagina ?? ($site['sobre'] ? \Illuminate\Support\Str::limit(strip_tags($site['sobre']), 155) : 'Loja online da '.$loja->nome) }}">
    <link rel="canonical" href="{{ $loja->urlSite().'/'.ltrim(request()->path(), '/') }}">
    <meta property="og:site_name" content="{{ $loja->nome }}">
    <meta property="og:title" content="{{ $tituloPagina ?? $loja->nome }}">
    <meta property="og:type" content="{{ isset($imagemPagina) ? 'product' : 'website' }}">
    <meta property="og:url" content="{{ $loja->urlSite().'/'.ltrim(request()->path(), '/') }}">
    <meta property="og:locale" content="pt_BR">
    @isset($descricaoPagina)<meta property="og:description" content="{{ $descricaoPagina }}">@endisset
    @if (isset($imagemPagina))<meta property="og:image" content="{{ url($imagemPagina) }}">
    @elseif ($loja->site_logo)<meta property="og:image" content="{{ url(\App\Site\Imagens::url($loja->site_logo, 600)) }}">@endif
    @if ($loja->site_logo)<link rel="icon" href="{{ \App\Site\Imagens::url($loja->site_logo, 600) }}">@endif
    @if ($previa)<meta name="robots" content="noindex">@endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="{{ $urlFontes }}">
    @vite(['resources/css/vitrine.css', 'resources/js/vitrine.ts'])
    @stack('head')
</head>
<body class="flex min-h-svh flex-col">
    @if ($previa)
        <div class="bg-[#fbefd9] px-4 py-2 text-center text-xs font-medium text-[#7a4b06]">Pré-visualização: o site ainda não está publicado.</div>
    @endif
    @if ($site['faixa'])
        <div class="bg-primaria text-sobre-primaria px-4 py-2 text-center text-xs font-medium tracking-wide">{{ $site['faixa'] }}</div>
    @endif

    <header x-data="{ menu: false, busca: false }" class="border-borda bg-fundo/95 sticky top-0 z-30 border-b backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center gap-4 px-4 py-3 md:px-6">
            <button @click="menu = true" class="-ml-1 p-1 md:hidden" aria-label="Abrir menu">
                <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <a href="{{ route('vitrine.inicio') }}" class="flex shrink-0 items-center">
                @if ($loja->site_logo)
                    <img src="{{ \App\Site\Imagens::url($loja->site_logo, 600) }}" alt="{{ $loja->nome }}" class="h-10 w-auto max-w-44 object-contain md:h-12">
                @else
                    <span class="font-titulo text-2xl font-semibold md:text-3xl">{{ $loja->nome }}</span>
                @endif
            </a>

            <nav class="ml-4 hidden flex-1 items-center gap-6 text-sm md:flex">
                @foreach ($menu as $grupo)
                    <div class="group relative">
                        <a href="{{ route('vitrine.categoria', $grupo['slug']) }}" class="hover:text-link py-2 font-medium">{{ $grupo['nome'] }}</a>
                        @if (count($grupo['filhas']))
                            <div class="border-borda bg-superficie invisible absolute top-full left-0 z-40 min-w-48 rounded-lg border p-2 opacity-0 shadow-lg transition group-hover:visible group-hover:opacity-100">
                                @foreach ($grupo['filhas'] as $filha)
                                    <a href="{{ route('vitrine.categoria', $filha['slug']) }}" class="hover:bg-fundo block rounded px-3 py-2">{{ $filha['nome'] }}</a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </nav>

            <div class="ml-auto flex items-center gap-1">
                <form action="{{ route('vitrine.busca') }}" class="border-borda bg-superficie hidden items-center gap-2 rounded-full border px-3 py-1.5 lg:flex">
                    <svg class="text-suave size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input name="q" value="{{ $termo ?? '' }}" placeholder="Buscar" aria-label="Buscar produtos" class="w-40 bg-transparent text-sm outline-none">
                </form>
                <button @click="busca = !busca" class="p-2 lg:hidden" aria-label="Buscar">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </button>
                <a href="{{ route('vitrine.sacola') }}" class="relative p-2" aria-label="Sacola{{ $qtdSacola ? ', '.$qtdSacola.' itens' : '' }}">
                    <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24"><path d="M6 7h12l1 13H5L6 7Z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
                    @if ($qtdSacola)
                        <span class="bg-primaria text-sobre-primaria absolute -top-0.5 -right-0.5 flex size-5 items-center justify-center rounded-full text-[11px] font-bold">{{ $qtdSacola }}</span>
                    @endif
                </a>
            </div>
        </div>
        <form x-show="busca" x-cloak action="{{ route('vitrine.busca') }}" class="border-borda border-t px-4 py-3 lg:hidden">
            <input name="q" value="{{ $termo ?? '' }}" placeholder="O que você procura?" aria-label="Buscar produtos" class="border-borda bg-superficie w-full rounded-full border px-4 py-2 text-sm outline-none">
        </form>

        {{-- Menu no celular --}}
        <div x-show="menu" x-cloak class="fixed inset-0 z-50 md:hidden" @keydown.escape.window="menu = false">
            <div class="absolute inset-0 bg-black/40" @click="menu = false"></div>
            <div class="bg-fundo absolute inset-y-0 left-0 flex w-80 max-w-[85vw] flex-col gap-1 overflow-y-auto p-5">
                <button @click="menu = false" class="mb-3 self-end p-1" aria-label="Fechar menu">✕</button>
                @foreach ($menu as $grupo)
                    <a href="{{ route('vitrine.categoria', $grupo['slug']) }}" class="border-borda border-b py-3 font-semibold">{{ $grupo['nome'] }}</a>
                    @foreach ($grupo['filhas'] as $filha)
                        <a href="{{ route('vitrine.categoria', $filha['slug']) }}" class="text-suave py-2 pl-3 text-sm">{{ $filha['nome'] }}</a>
                    @endforeach
                @endforeach
            </div>
        </div>
    </header>

    <main class="flex-1">
        @yield('conteudo')
    </main>

    <footer class="border-borda bg-superficie mt-16 border-t">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 text-sm md:grid-cols-3 md:px-6">
            <div class="flex flex-col gap-2">
                <span class="font-titulo text-xl font-semibold">{{ $loja->nome }}</span>
                @if ($loja->municipio)<span class="text-suave">{{ $loja->municipio }}/{{ $loja->uf }}</span>@endif
            </div>
            <nav class="flex flex-col gap-2">
                <a href="{{ route('vitrine.conta') }}" class="hover:text-link">Meus pedidos</a>
                @if ($site['sobre'])<a href="{{ route('vitrine.pagina', 'sobre') }}" class="hover:text-link">Sobre a loja</a>@endif
                @if ($site['trocas'])<a href="{{ route('vitrine.pagina', 'trocas') }}" class="hover:text-link">Trocas e devoluções</a>@endif
            </nav>
            <div class="flex flex-col gap-2">
                @if ($whats)<a href="https://wa.me/{{ $whats }}" target="_blank" rel="noopener" class="hover:text-link">WhatsApp</a>@endif
                @if ($site['instagram'])<a href="https://instagram.com/{{ ltrim($site['instagram'], '@') }}" target="_blank" rel="noopener" class="hover:text-link">Instagram {{ '@'.ltrim($site['instagram'], '@') }}</a>@endif
                @if ($loja->cnpj)<span class="text-suave text-xs">{{ $loja->razao_social ?? $loja->nome }} · CNPJ {{ \App\Support\Documento::formatarCnpj($loja->cnpj) }}</span>@endif
            </div>
        </div>
        <p class="text-suave pb-6 text-center text-xs">Loja feita com <a href="{{ config('app.url') }}" class="underline">Alinhavo</a></p>
    </footer>

    @if ($whats)
        <a href="https://wa.me/{{ $whats }}" target="_blank" rel="noopener" aria-label="Falar pelo WhatsApp"
           class="fixed right-4 bottom-4 z-40 flex size-14 items-center justify-center rounded-full bg-[#25d366] text-white shadow-lg">
            <svg class="size-7" viewBox="0 0 24 24" fill="currentColor"><path d="M17.5 14.4c-.3-.1-1.8-.9-2-1-.3-.1-.5-.1-.7.1-.2.3-.8 1-.9 1.2-.2.2-.3.2-.6.1-.3-.1-1.3-.5-2.4-1.5-.9-.8-1.5-1.8-1.7-2.1-.2-.3 0-.5.1-.6l.4-.5c.1-.2.2-.3.3-.5.1-.2 0-.4 0-.5l-.9-2.2c-.2-.6-.5-.5-.7-.5h-.6c-.2 0-.5.1-.8.4-.3.3-1 1-1 2.5s1.1 2.9 1.2 3.1c.1.2 2.1 3.2 5.1 4.5.7.3 1.3.5 1.7.6.7.2 1.4.2 1.9.1.6-.1 1.8-.7 2-1.4.2-.7.2-1.3.2-1.4-.1-.1-.3-.2-.6-.3M12 21.8c-1.8 0-3.5-.5-5-1.4l-.4-.2-3.7 1 1-3.6-.2-.4c-1-1.6-1.5-3.4-1.5-5.2 0-5.4 4.4-9.8 9.8-9.8 2.6 0 5.1 1 6.9 2.9 1.9 1.9 2.9 4.3 2.9 6.9 0 5.4-4.4 9.8-9.8 9.8m8.4-18.2A11.8 11.8 0 0 0 12 0C5.5 0 .2 5.3.2 11.8c0 2.1.5 4.1 1.6 5.9L.1 24l6.4-1.7c1.7.9 3.7 1.4 5.6 1.4 6.5 0 11.8-5.3 11.8-11.8 0-3.2-1.2-6.1-3.5-8.3"/></svg>
        </a>
    @endif
</body>
</html>
