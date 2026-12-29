<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CotaResource;
use App\Http\Resources\PagamentoPendenteResource;
use App\Models\Bolao;
use App\Models\Cota;
use App\Models\PagamentoPendente;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PagamentoPendenteController extends Controller
{
    public function index(Bolao $bolao): AnonymousResourceCollection
    {
        return PagamentoPendenteResource::collection($bolao->pagamentosPendentes()->with('participante')->oldest('id')->get());
    }

    /**
     * Transforma o aviso em pagamento do concurso atual.
     */
    public function confirmar(PagamentoPendente $pagamentoPendente): CotaResource
    {
        return new CotaResource(DB::transaction(function () use ($pagamentoPendente): Cota {
            $pagamento = PagamentoPendente::lockForUpdate()->findOrFail($pagamentoPendente->id);
            $pagamento->delete();

            return $pagamento->bolao->cotas()->create([
                'participante_id' => $pagamento->participante_id,
                'valor' => $pagamento->valor,
                'concurso' => $pagamento->bolao->concurso_atual,
                'data_pagamento' => $pagamento->created_at,
            ]);
        }));
    }

    public function recusar(PagamentoPendente $pagamentoPendente): Response
    {
        $pagamentoPendente->delete();

        return response()->noContent();
    }
}
