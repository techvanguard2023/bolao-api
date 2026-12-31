<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreParticipanteRequest;
use App\Http\Requests\UpdateParticipanteRequest;
use App\Http\Resources\ParticipanteResource;
use App\Models\Bolao;
use App\Models\Participante;
use App\Services\DivisaoDeCotas;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ParticipanteController extends Controller
{
    public function index(Bolao $bolao): AnonymousResourceCollection
    {
        return ParticipanteResource::collection($bolao->participantes()->orderBy('id')->get());
    }

    public function store(StoreParticipanteRequest $request, Bolao $bolao, DivisaoDeCotas $divisao): ParticipanteResource
    {
        return new ParticipanteResource($divisao->aoMudarCotas($bolao, fn (): Participante => $bolao->participantes()->create($request->validated())));
    }

    public function update(UpdateParticipanteRequest $request, Participante $participante, DivisaoDeCotas $divisao): ParticipanteResource
    {
        $divisao->aoMudarCotas($participante->bolao, fn (): bool => $participante->update($request->validated()));

        return new ParticipanteResource($participante);
    }

    public function destroy(Participante $participante): Response
    {
        $participante->delete();

        return response()->noContent();
    }

    /**
     * @return array{total_pago: float, cota_base: float, quantidade_cotas: int, valor_devido: float, falta: float}
     */
    public function saldo(Participante $participante): array
    {
        $bolao = $participante->bolao;
        $totalPago = $participante->totalPagoNoConcursoAtual($bolao);
        $valorDevido = $participante->valorDevido($bolao);

        return [
            'total_pago' => $totalPago,
            'cota_base' => (float) $bolao->cota_base,
            'quantidade_cotas' => $participante->quantidade_cotas,
            'valor_devido' => $valorDevido,
            'falta' => max(0.0, round($valorDevido - $totalPago, 2)),
        ];
    }
}
