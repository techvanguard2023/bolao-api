<?php

namespace App\Models;

use Database\Factories\ResultadoManualFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Resultado digitado pelo organizador enquanto a Caixa não publica o oficial. Vale só para o bolão dele.
 */
#[Table('resultados_manuais')]
#[Fillable(['concurso', 'dezenas', 'dezenas_segundo_sorteio'])]
class ResultadoManual extends Model
{
    /** @use HasFactory<ResultadoManualFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'concurso' => 'integer',
            'dezenas' => 'array',
            'dezenas_segundo_sorteio' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Bolao, $this>
     */
    public function bolao(): BelongsTo
    {
        return $this->belongsTo(Bolao::class);
    }
}
