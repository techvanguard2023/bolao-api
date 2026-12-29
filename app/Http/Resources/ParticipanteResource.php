<?php

namespace App\Http\Resources;

use App\Models\Participante;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Participante
 */
class ParticipanteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bolao_id' => $this->bolao_id,
            'nome' => $this->nome,
            'telefone' => $this->telefone,
            'quantidade_cotas' => $this->quantidade_cotas,
            'ativo' => $this->ativo,
        ];
    }
}
