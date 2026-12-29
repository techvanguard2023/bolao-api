<?php

namespace App\Models;

use Database\Factories\PagamentoPendenteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pagamento avisado no grupo do WhatsApp, que só vira cota quando o dono do bolão confirma.
 */
#[Table('pagamentos_pendentes')]
#[Fillable(['participante_id', 'valor', 'mensagem_id'])]
class PagamentoPendente extends Model
{
    /** @use HasFactory<PagamentoPendenteFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['valor' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Bolao, $this>
     */
    public function bolao(): BelongsTo
    {
        return $this->belongsTo(Bolao::class);
    }

    /**
     * @return BelongsTo<Participante, $this>
     */
    public function participante(): BelongsTo
    {
        return $this->belongsTo(Participante::class);
    }
}
