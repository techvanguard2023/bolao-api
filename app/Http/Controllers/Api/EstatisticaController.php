<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use App\Http\Requests\EstatisticaRequest;
use App\Services\EstatisticasLoteria;
use Illuminate\Http\JsonResponse;

class EstatisticaController extends Controller
{
    public function show(EstatisticaRequest $request, Modalidade $modalidade, EstatisticasLoteria $estatisticas): JsonResponse
    {
        $resultado = $estatisticas->calcular($modalidade, $request->has('ultimos') ? $request->integer('ultimos') : null);

        abort_if($resultado === null, 404);

        return response()->json($resultado);
    }
}
