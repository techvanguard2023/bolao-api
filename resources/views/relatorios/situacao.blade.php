@if ($pessoa['falta'] > 0)
    <span class="falta">Falta {{ App\Services\RelatorioPdf::moeda($pessoa['falta']) }}</span>
@elseif ($pessoa['ativo'])
    Quitado
@else
    <span class="suave">Inativo</span>
@endif
