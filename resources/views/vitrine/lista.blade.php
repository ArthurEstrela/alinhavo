@extends('vitrine.layout', ['tituloPagina' => $titulo])

@section('conteudo')
    @php
        $marcado = fn ($tipo, $valor) => in_array($valor, $filtros[$tipo] ?? [], true);
        $temFiltro = $filtros['tamanho'] || $filtros['cor'] || $filtros['min'] !== null || $filtros['max'] !== null;
    @endphp
    <div class="mx-auto max-w-6xl px-4 pt-8 md:px-6" x-data="{ filtros: false }">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="font-titulo text-4xl font-semibold md:text-5xl">{{ $titulo }}</h1>
                <p class="text-suave mt-1 text-sm">{{ $produtos->total() }} {{ $produtos->total() === 1 ? 'produto' : 'produtos' }}</p>
            </div>
            <div class="flex items-center gap-2">
                <button @click="filtros = !filtros" class="border-borda rounded-full border px-4 py-2 text-sm font-medium md:hidden">Filtrar{{ $temFiltro ? ' •' : '' }}</button>
                <form>
                    @foreach (request()->except('ordem', 'page') as $chave => $valor)
                        @foreach ((array) $valor as $v)<input type="hidden" name="{{ is_array($valor) ? $chave.'[]' : $chave }}" value="{{ $v }}">@endforeach
                    @endforeach
                    <select name="ordem" onchange="this.form.submit()" aria-label="Ordenar" class="border-borda bg-superficie rounded-full border px-3 py-2 text-sm">
                        <option value="">Mais recentes</option>
                        <option value="menor-preco" @selected($filtros['ordem'] === 'menor-preco')>Menor preço</option>
                        <option value="maior-preco" @selected($filtros['ordem'] === 'maior-preco')>Maior preço</option>
                    </select>
                </form>
            </div>
        </div>

        <div class="mt-8 grid gap-8 md:grid-cols-[13rem_1fr]">
            <form :class="filtros ? 'block' : 'hidden'" class="md:block" aria-label="Filtros">
                @if ($termo)<input type="hidden" name="q" value="{{ $termo }}">@endif
                @if ($filtros['ordem'])<input type="hidden" name="ordem" value="{{ $filtros['ordem'] }}">@endif
                <div class="flex flex-col gap-6 text-sm">
                    @if ($opcoes['tamanhos'])
                        <fieldset>
                            <legend class="mb-2 font-semibold">Tamanho</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($opcoes['tamanhos'] as $t)
                                    <label class="cursor-pointer">
                                        <input type="checkbox" name="tamanho[]" value="{{ $t }}" class="peer sr-only" @checked($marcado('tamanho', $t)) onchange="this.form.submit()">
                                        <span class="border-borda peer-checked:bg-primaria peer-checked:text-sobre-primaria peer-checked:border-primaria peer-focus-visible:ring-primaria inline-flex min-w-10 justify-center rounded-md border px-2.5 py-1.5 peer-focus-visible:ring-2">{{ $t }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    @if ($opcoes['cores'])
                        <fieldset>
                            <legend class="mb-2 font-semibold">Cor</legend>
                            <div class="flex flex-col gap-1.5">
                                @foreach ($opcoes['cores'] as $cor)
                                    <label class="flex cursor-pointer items-center gap-2">
                                        <input type="checkbox" name="cor[]" value="{{ $cor }}" class="accent-[var(--cor-primaria)]" @checked($marcado('cor', $cor)) onchange="this.form.submit()"> {{ $cor }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <fieldset>
                        <legend class="mb-2 font-semibold">Preço</legend>
                        <div class="flex items-center gap-2">
                            <input name="min" inputmode="numeric" value="{{ $filtros['min'] }}" placeholder="de" aria-label="Preço mínimo" class="border-borda bg-superficie w-full rounded-md border px-2 py-1.5">
                            <input name="max" inputmode="numeric" value="{{ $filtros['max'] }}" placeholder="até" aria-label="Preço máximo" class="border-borda bg-superficie w-full rounded-md border px-2 py-1.5">
                        </div>
                        <button class="bg-primaria text-sobre-primaria mt-2 w-full rounded-md py-1.5 font-medium">Aplicar</button>
                    </fieldset>
                    @if ($temFiltro)
                        <a href="{{ url()->current() }}{{ $termo ? '?q='.urlencode($termo) : '' }}" class="text-link font-semibold">Limpar filtros</a>
                    @endif
                </div>
            </form>

            <div>
                @if ($cartoes->isEmpty())
                    <p class="text-suave py-10">Nenhum produto encontrado{{ $temFiltro ? ' com esses filtros' : '' }}.</p>
                @else
                    <div class="grid grid-cols-2 gap-x-4 gap-y-8 lg:grid-cols-3">
                        @foreach ($cartoes as $c) @include('vitrine.partes.cartao') @endforeach
                    </div>
                @endif

                @if ($produtos->hasPages())
                    <nav class="mt-10 flex items-center justify-center gap-3 text-sm" aria-label="Páginas">
                        @if ($produtos->previousPageUrl())<a href="{{ $produtos->previousPageUrl() }}" class="border-borda rounded-full border px-4 py-2">← Anterior</a>@endif
                        <span class="text-suave">Página {{ $produtos->currentPage() }} de {{ $produtos->lastPage() }}</span>
                        @if ($produtos->nextPageUrl())<a href="{{ $produtos->nextPageUrl() }}" class="border-borda rounded-full border px-4 py-2">Próxima →</a>@endif
                    </nav>
                @endif
            </div>
        </div>
    </div>
@endsection
