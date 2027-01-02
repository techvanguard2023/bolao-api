<?php

namespace App\Models;

use Database\Factories\VotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('votos')]
#[Fillable(['participante_id', 'numeros'])]
class Voto extends Model
{
    /** @use HasFactory<VotoFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['numeros' => 'array'];
    }

    /**
     * @return BelongsTo<Votacao, $this>
     */
    public function votacao(): BelongsTo
    {
        return $this->belongsTo(Votacao::class);
    }

    /**
     * @return BelongsTo<Participante, $this>
     */
    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }
}
