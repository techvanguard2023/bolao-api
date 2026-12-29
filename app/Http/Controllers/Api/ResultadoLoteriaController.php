<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Resources\ResultadoLoteriaResource;
use App\Models\ResultadoLoteria;
use App\Services\LoteriaCaixa;
use Illuminate\Http\JsonResponse;

class ResultadoLoteriaController extends Controller
{
    public function show(Modalidade $modalidade): ResultadoLoteriaResource
    {
        return new ResultadoLoteriaResource(
            ResultadoLoteria::where('modalidade', $modalidade)->latest('concurso')->firstOrFail()
        );
    }

    public function atualizar(Modalidade $modalidade, LoteriaCaixa $loteriaCaixa): JsonResponse
    {
        return (new ResultadoLoteriaResource($loteriaCaixa->atualizar($modalidade)))->response()->setStatusCode(200);
    }
}
