<?php

namespace App\Models;

use App\Enums\Modalidade;
use Database\Factories\ResultadoLoteriaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Table('resultados_loteria')]
#[Fillable(['modalidade', 'concurso', 'data_apuracao', 'dezenas', 'dezenas_segundo_sorteio', 'trevos', 'acumulado', 'ganhadores_principal', 'premio_principal', 'total_premios', 'valor_acumulado_proximo', 'data_proximo_concurso', 'numero_concurso_proximo'])]
class ResultadoLoteria extends Model
{
    /** @use HasFactory<ResultadoLoteriaFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'modalidade' => Modalidade::class,
            'concurso' => 'integer',
            'data_apuracao' => 'date',
            'dezenas' => 'array',
            'dezenas_segundo_sorteio' => 'array',
            'trevos' => 'array',
            'acumulado' => 'boolean',
            'ganhadores_principal' => 'integer',
            'premio_principal' => 'decimal:2',
            'total_premios' => 'decimal:2',
            'valor_acumulado_proximo' => 'decimal:2',
            'data_proximo_concurso' => 'date',
            'numero_concurso_proximo' => 'integer',
        ];
    }
}
