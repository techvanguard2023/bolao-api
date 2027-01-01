@extends('relatorios.base')

@section('subtitulo'){{ $bolao->concurso_atual ? ", concurso {$bolao->concurso_atual}" : '' }}@endsection

@section('conteudo')
    @if ($participantes->isEmpty())
        <p>Nenhum participante ainda.</p>
    @else
        <table>
            <thead>
                <tr><th style="width: 30px"></th><th>Nome</th><th class="valor">Cotas</th><th class="valor">Pagamento</th></tr>
            </thead>
            <tbody>
                @foreach ($participantes as $pessoa)
                    <tr>
                        <td class="suave">{{ $loop->iteration }}</td>
                        <td>{{ $pessoa['nome'] }}</td>
                        <td class="valor">{{ $pessoa['cotas'] }}</td>
                        <td class="valor">@include('relatorios.situacao')</td>
                    </tr>
                @endforeach
                <tr class="total"><td></td><td>Total de cotas ativas</td><td class="valor">{{ $participantes->where('ativo', true)->sum('cotas') }}</td><td></td></tr>
            </tbody>
        </table>
    @endif
@endsection
