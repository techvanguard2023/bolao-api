@use('App\Services\RelatorioPdf')
@extends('relatorios.base')

@section('subtitulo'){{ $bolao->concurso_atual ? ", concurso {$bolao->concurso_atual}" : '' }}, cota de {{ RelatorioPdf::moeda($bolao->cota_base) }}@endsection

@section('conteudo')
    <table class="resumo">
        <tr>
            <td>Cotas<strong>{{ $participantes->where('ativo', true)->sum('cotas') }}</strong></td>
            <td>Arrecadado<strong>{{ RelatorioPdf::moeda($arrecadado) }}</strong></td>
            <td>Falta receber<strong>{{ RelatorioPdf::moeda($participantes->sum('falta')) }}</strong></td>
        </tr>
    </table>

    <h2>Quem já pagou</h2>
    @if ($participantes->isEmpty())
        <p>Nenhum participante ainda.</p>
    @else
        <table>
            <thead>
                <tr><th>Participante</th><th class="valor">Cotas</th><th class="valor">A pagar</th><th class="valor">Pago</th><th class="valor">Situação</th></tr>
            </thead>
            <tbody>
                @foreach ($participantes as $pessoa)
                    <tr>
                        <td>{{ $pessoa['nome'] }}</td>
                        <td class="valor">{{ $pessoa['cotas'] }}</td>
                        <td class="valor">{{ RelatorioPdf::moeda($pessoa['devido']) }}</td>
                        <td class="valor">{{ RelatorioPdf::moeda($pessoa['pago']) }}</td>
                        <td class="valor">@include('relatorios.situacao')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Pagamentos recebidos</h2>
    @if ($pagamentos->isEmpty())
        <p>Nenhum pagamento registrado ainda.</p>
    @else
        <table>
            <thead>
                <tr><th>Data</th><th>Participante</th><th class="valor">Valor</th></tr>
            </thead>
            <tbody>
                @foreach ($pagamentos as $pagamento)
                    <tr>
                        <td>{{ RelatorioPdf::data($pagamento->data_pagamento) }}</td>
                        <td>{{ $pagamento->participante?->nome ?? 'Participante removido' }}</td>
                        <td class="valor">{{ RelatorioPdf::moeda($pagamento->valor) }}</td>
                    </tr>
                @endforeach
                <tr class="total"><td colspan="2">Total</td><td class="valor">{{ RelatorioPdf::moeda($arrecadado) }}</td></tr>
            </tbody>
        </table>
    @endif
@endsection
