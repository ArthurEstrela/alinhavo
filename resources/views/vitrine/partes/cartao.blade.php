@php $dinheiro = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); @endphp
<a href="{{ route('vitrine.produto', $c['slug']) }}" class="group flex flex-col gap-2">
    <div class="bg-superficie relative aspect-[3/4] overflow-hidden rounded-lg">
        @if ($c['foto'])
            <img src="{{ $c['foto'] }}" alt="{{ $c['nome'] }}" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-[1.03] {{ $c['segundaFoto'] ? 'group-hover:opacity-0' : '' }}">
            @if ($c['segundaFoto'])
                <img src="{{ $c['segundaFoto'] }}" alt="" loading="lazy" class="absolute inset-0 size-full object-cover opacity-0 transition duration-500 group-hover:opacity-100">
            @endif
        @else
            <div class="text-suave flex size-full items-center justify-center p-4 text-center text-sm">{{ $c['nome'] }}</div>
        @endif
        @if ($c['esgotado'])
            <span class="bg-fundo/90 absolute top-2 left-2 rounded-full px-2.5 py-1 text-xs font-semibold">Esgotado</span>
        @endif
    </div>
    <div class="flex flex-col gap-0.5 px-0.5">
        <span class="line-clamp-2 text-sm leading-snug">{{ $c['nome'] }}</span>
        <span class="font-semibold">{{ $dinheiro($c['preco']) }}</span>
        @if ($c['cores'] > 1)<span class="text-suave text-xs">{{ $c['cores'] }} cores</span>@endif
    </div>
</a>
