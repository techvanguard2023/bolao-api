<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCotaRequest;
use App\Http\Requests\UpdateCotaRequest;
use App\Http\Resources\CotaResource;
use App\Models\Bolao;
use App\Models\Cota;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class CotaController extends Controller
{
    public function index(Bolao $bolao): AnonymousResourceCollection
    {
        return CotaResource::collection($bolao->cotasDoConcursoAtual()->latest('id')->get());
    }

    public function store(StoreCotaRequest $request, Bolao $bolao): CotaResource
    {
        $dados = $request->validated();

        if (isset($dados['data_pagamento'])) {
            $dados['data_pagamento'] = Carbon::parse($dados['data_pagamento'])->utc();
        }

        return new CotaResource($bolao->cotas()->create([...$dados, 'concurso' => $bolao->concurso_atual]));
    }

    public function update(UpdateCotaRequest $request, Cota $cota): CotaResource
    {
        $this->impedirMudancaNoHistorico($cota);
        $cota->update($request->validated());

        return new CotaResource($cota);
    }

    public function destroy(Cota $cota): Response
    {
        $this->impedirMudancaNoHistorico($cota);
        $cota->delete();

        return response()->noContent();
    }

    private function impedirMudancaNoHistorico(Cota $cota): void
    {
        abort_if($cota->concurso !== $cota->bolao->concurso_atual, 409, 'Este pagamento é de um concurso já encerrado.');
    }
}
