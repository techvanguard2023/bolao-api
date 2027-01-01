@extends('relatorios.base')

@section('subtitulo'){{ $bolao->concurso_atual ? ", concurso {$bolao->concurso_atual}" : '' }}@endsection

@section('conteudo')
    @include('relatorios.resultado', ['resultado' => $bolao->resultadoDoConcurso($bolao->concurso_atual)])

    @if ($jogos->isEmpty())
        <p>Nenhum jogo feito neste concurso ainda.</p>
    @else
        @include('relatorios.jogos-tabela')
    @endif

    @if ($porFazer > 0)
        <p class="suave" style="margin-top: 14px">{{ $porFazer === 1 ? '1 jogo ainda não foi apostado e não está nesta lista.' : "{$porFazer} jogos ainda não foram apostados e não estão nesta lista." }}</p>
    @endif
@endsection
