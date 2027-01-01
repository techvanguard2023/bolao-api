<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} - {{ $bolao->nome }}</title>
    <style>
        @page { margin: 34px 0 54px; }
        @page :first { margin-top: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: helvetica, sans-serif; font-size: 10.5px; line-height: 1.35; color: #18211e; }
        .topo { background: {{ $bolao->modalidade->cor() }}; color: #fff; padding: 30px 40px 26px; }
        .topo h1 { margin: 0 0 6px; font-size: 25px; line-height: 1.1; }
        .topo p { margin: 0; font-size: 11.5px; }
        .conteudo { padding: 22px 40px 0; }
        .rodape { position: fixed; bottom: -32px; left: 40px; font-size: 9px; color: #59665f; }
        h2 { margin: 24px 0 8px; font-size: 15px; page-break-after: avoid; }
        h2:first-child { margin-top: 0; }
        h3 { margin: 16px 0 5px; font-size: 11.5px; page-break-after: avoid; }
        p { margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        th { padding: 6px 8px; text-align: left; font-size: 9px; color: #59665f; border-bottom: 1px solid #9aa6a0; }
        td { padding: 4px 8px; border-bottom: 1px solid #dfe5e2; vertical-align: middle; }
        tr { page-break-inside: avoid; }
        .valor { text-align: right; white-space: nowrap; }
        .suave { color: #59665f; }
        .falta { color: #a81c1c; font-weight: bold; }
        .total td { border-bottom: 0; border-top: 1px solid #9aa6a0; font-weight: bold; }
        .resumo { margin-bottom: 20px; }
        .resumo td { padding: 9px 12px; border: 0; background: #eef2f0; }
        .resumo strong { display: block; font-size: 15px; }
        .concurso { margin-bottom: 26px; }
        .concurso .titulo { padding: 8px 12px; background: {{ $bolao->modalidade->cor() }}; color: #fff; font-size: 14px; font-weight: bold; }
        .concurso .titulo span { font-size: 10px; font-weight: normal; }
        .bola { display: inline-block; min-width: 20px; height: 20px; margin: 1px 3px 1px 0; border-radius: 10px; background: #e6ebe8; text-align: center; vertical-align: middle; font-size: 9.5px; line-height: 19px; }
        .acerto { background: #ffcb29; font-weight: bold; }
        .marcado { background: #ffcb29; }
        .sorteada { background: {{ $bolao->modalidade->cor() }}; color: #fff; font-weight: bold; }
    </style>
</head>
<body>
    <div class="rodape">Gerado pelo Bolão Web em {{ $geradoEm }}</div>
    <div class="topo">
        <h1>{{ $titulo }}</h1>
        <p>{{ $bolao->nome }}, {{ $bolao->modalidade->nome() }}@yield('subtitulo')</p>
    </div>
    <div class="conteudo">
        @yield('conteudo')
    </div>
</body>
</html>
