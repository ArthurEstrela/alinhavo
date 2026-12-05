<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · Alinhavo</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600|cormorant-garamond:500,600" rel="stylesheet">
    <style>
        *{box-sizing:border-box}
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f6f4f0;color:#1c1b19;font-family:Inter,ui-sans-serif,system-ui,sans-serif}
        main{max-width:440px;text-align:center}
        .marca{width:48px;height:48px;margin:0 auto 28px}
        .codigo{font-size:12px;font-weight:600;letter-spacing:.18em;text-transform:uppercase;color:#a0844a}
        h1{font-family:'Cormorant Garamond',ui-serif,Georgia,serif;font-weight:600;font-size:36px;line-height:1.1;margin:10px 0 12px}
        p{margin:0;color:#6b665d;line-height:1.55}
        .ponto{display:block;margin:26px auto;width:120px;border-top:2px dashed #d8cdb5}
        a{display:inline-flex;align-items:center;height:44px;padding:0 22px;border-radius:8px;background:#1c1b19;color:#f6f4f0;font-weight:600;font-size:14px;text-decoration:none}
        a:focus-visible{outline:2px solid #c6a15b;outline-offset:2px}
        .secundario{background:transparent;color:#1c1b19;border:1px solid #d8d2c6;margin-left:8px}
    </style>
</head>
<body>
<main>
    <svg class="marca" viewBox="0 0 64 64" aria-hidden="true"><rect width="64" height="64" rx="14" fill="#1C1B19"/><path d="M18 51 32 14l14 37" fill="none" stroke="#C6A15B" stroke-width="6.5" stroke-linecap="round" stroke-linejoin="round"/><path d="M11 39h42" stroke="#F3EAD7" stroke-width="4" stroke-dasharray="5 12.5 7 12.5 5" stroke-linecap="round"/></svg>
    <div class="codigo">Erro @yield('codigo')</div>
    <h1>@yield('titulo')</h1>
    <p>@yield('texto')</p>
    <span class="ponto"></span>
    <div>
        <a href="/">Ir para o início</a>
        @hasSection('voltar')<a class="secundario" href="javascript:history.back()">Voltar</a>@endif
    </div>
</main>
</body>
</html>
