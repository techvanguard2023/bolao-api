<?php

namespace App\Http\Resources;

use App\Models\Cota;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Cota
 */
class CotaResource extends JsonResource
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
            'participante_id' => $this->participante_id,
            'valor' => (float) $this->valor,
            'concurso' => $this->concurso,
            'data_pagamento' => $this->data_pagamento,
        ];
    }
}
