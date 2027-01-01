@use('App\Services\RelatorioPdf')
@extends('relatorios.base')

@section('conteudo')
    @forelse ($concursos as $concurso)
        @php($jogos = $bolao->jogos->where('concurso', $concurso->concurso)->values())
        <div class="concurso">
            <div class="titulo">Concurso {{ $concurso->concurso }} <span>encerrado em {{ RelatorioPdf::data($concurso->created_at) }}</span></div>
            <table class="resumo">
                <tr>
                    <td>Cota<strong>{{ RelatorioPdf::moeda($concurso->cota_base) }}</strong></td>
                    <td>Saldo anterior<strong>{{ RelatorioPdf::moeda($concurso->saldo_anterior) }}</strong></td>
                    <td>Arrecadado<strong>{{ RelatorioPdf::moeda($concurso->total_arrecadado) }}</strong></td>
                    @if ($concurso->total_gasto !== null)
                        @php($saldo = round($concurso->saldo_anterior + $concurso->total_arrecadado - $concurso->total_gasto, 2))
                        <td>Gasto com jogos<strong>{{ RelatorioPdf::moeda($concurso->total_gasto) }}</strong></td>
                        <td>{{ $saldo < 0 ? 'Faltou' : 'Sobrou' }}<strong>{{ RelatorioPdf::moeda(abs($saldo)) }}</strong></td>
                    @endif
                </tr>
            </table>

            @include('relatorios.resultado', ['resultado' => $bolao->resultadoDoConcurso($concurso->concurso)])

            <h3>Jogos</h3>
            @if ($jogos->isEmpty())
                <p class="suave">Nenhum jogo neste concurso.</p>
            @else
                @include('relatorios.jogos-tabela', ['simples' => true])
            @endif

            @if ($concurso->participantes !== [])
                <h3>Participantes</h3>
                {{-- Duas pessoas por linha: uma tabela completa por concurso deixa o PDF longo e lento. --}}
                <table>
                    @foreach (array_chunk($concurso->participantes, 2) as $dupla)
                        <tr>
                            @foreach ($dupla as $pessoa)
                                <td style="width: 50%">{{ $pessoa['nome'] }}{{ $pessoa['quantidade_cotas'] > 1 ? " ({$pessoa['quantidade_cotas']} cotas)" : '' }}: pagou {{ RelatorioPdf::moeda($pessoa['total_pago']) }}{{ $pessoa['total_pago'] < $pessoa['valor_devido'] ? ' de '.RelatorioPdf::moeda($pessoa['valor_devido']) : '' }}</td>
                            @endforeach
                            @if (count($dupla) === 1)
                                <td></td>
                            @endif
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    @empty
        <p>Nenhum concurso encerrado ainda.</p>
    @endforelse
@endsection
