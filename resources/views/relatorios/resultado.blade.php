@if ($resultado)
    @foreach (array_filter([$resultado->dezenas, $resultado->dezenas_segundo_sorteio]) as $dezenas)
        <p>{{ $resultado->dezenas_segundo_sorteio ? "{$loop->iteration}º sorteio: " : 'Números sorteados: ' }}@foreach ($dezenas as $dezena)<span class="bola sorteada">{{ $dezena }}</span>@endforeach</p>
    @endforeach
    @unless ($resultado->exists)
        <p class="suave">Resultado informado pelo organizador, ainda sem o oficial da Caixa.</p>
    @endunless
    @if ($resumo = App\Services\RelatorioPdf::resumoDaConferencia($jogos))
        <p><strong>{{ $resumo }}</strong></p>
    @endif
@else
    <p class="suave">Resultado ainda não disponível.</p>
@endif
