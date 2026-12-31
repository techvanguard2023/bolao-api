<?php

namespace App\Models;

use Database\Factories\ConcursoEncerradoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Retrato de quem devia e quem pagou no momento em que o concurso foi encerrado.
 */
#[Table('concursos_encerrados')]
#[Fillable(['concurso', 'cota_base', 'total_arrecadado', 'saldo_anterior', 'total_gasto', 'participantes'])]
class ConcursoEncerrado extends Model
{
    /** @use HasFactory<ConcursoEncerradoFactory> */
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
            'cota_base' => 'decimal:2',
            'total_arrecadado' => 'decimal:2',
            'saldo_anterior' => 'decimal:2',
            'total_gasto' => 'decimal:2',
            'participantes' => 'array',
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
