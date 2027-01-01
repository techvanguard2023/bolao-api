@use('App\Services\RelatorioPdf')
<table>
    <thead>
        <tr><th>Jogo</th><th>Números</th><th>Pontos</th><th class="valor">Valor pago</th></tr>
    </thead>
    <tbody>
        @foreach ($jogos as $jogo)
            @php($conferencia = $jogo->conferencia())
            @php($acertos = array_merge(...array_column($conferencia ?? [], 'acertos')))
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td>
                    @if ($simples ?? false)
                        {{-- Sem bolas no histórico: cada uma pesa na memória, e são centenas por concurso. --}}
                        {!! collect(explode(', ', $jogo->numeros))->map(fn (string $numero): string => in_array($numero, $acertos, true) ? '<b class="marcado">'.e($numero).'</b>' : e($numero))->implode(' &nbsp;') !!}
                    @else
                        @foreach (explode(', ', $jogo->numeros) as $numero)<span @class(['bola', 'acerto' => in_array($numero, $acertos, true)])>{{ $numero }}</span>@endforeach
                    @endif
                </td>
                <td>
                    @if (! $jogo->ativo)
                        Inativo
                    @else
                        @forelse ($conferencia ?? [] as $sorteio)
                            <div>{{ count($conferencia) > 1 ? "{$loop->iteration}º sorteio: " : '' }}{{ $sorteio['pontos'] }}@if ($sorteio['premiado']), <strong>prêmio</strong>@endif</div>
                        @empty
                            -
                        @endforelse
                    @endif
                </td>
                <td class="valor">{{ $jogo->feito() ? RelatorioPdf::moeda($jogo->valor_pago) : 'Não feito' }}</td>
            </tr>
        @endforeach
        <tr class="total"><td colspan="3">Total</td><td class="valor">{{ RelatorioPdf::moeda($jogos->sum('valor_pago')) }}</td></tr>
    </tbody>
</table>
