<?php

namespace App\Models;

use Database\Factories\ParticipanteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Table('participantes')]
#[Fillable(['nome', 'telefone', 'quantidade_cotas', 'ativo'])]
class Participante extends Model
{
    /** @use HasFactory<ParticipanteFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'quantidade_cotas' => 1,
        'ativo' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantidade_cotas' => 'integer',
            'ativo' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Bolao, $this>
     */
    public function bolao(): BelongsTo
    {
        return $this->belongsTo(Bolao::class);
    }

    /**
     * @return HasMany<Cota, $this>
     */
    public function cotas(): HasMany
    {
        return $this->hasMany(Cota::class);
    }

    /**
     * Quanto o participante deve pagar por concurso, conforme as cotas dele.
     */
    public function valorDevido(Bolao $bolao): float
    {
        return round((float) $bolao->cota_base * $this->quantidade_cotas, 2);
    }

    /**
     * Cria o segredo do link pessoal. O anterior, se houver, deixa de valer.
     */
    public function trocarTokenDeAcesso(): string
    {
        $token = Str::random(40);
        $this->forceFill(['token_acesso' => $token])->save();

        return $token;
    }

    public function totalPagoNoConcursoAtual(Bolao $bolao): float
    {
        return (float) $this->cotas()->where('concurso', $bolao->concurso_atual)->sum('valor');
    }
}
