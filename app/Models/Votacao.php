<?php

namespace App\Models;

use Database\Factories\VotacaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Escolha dos números de um concurso pelos participantes. Cada pessoa tem um voto, sem contar as cotas.
 */
#[Table('votacoes')]
#[Fillable(['concurso', 'quantidade_numeros', 'encerra_em', 'avisar_grupo', 'abertura_avisada_em', 'lembrete_em', 'erro_do_aviso'])]
class Votacao extends Model
{
    /** @use HasFactory<VotacaoFactory> */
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
            'quantidade_numeros' => 'integer',
            'encerra_em' => 'datetime',
            'avisar_grupo' => 'boolean',
            'abertura_avisada_em' => 'datetime',
            'lembrete_em' => 'datetime',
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
     * @return HasMany<Voto, $this>
     */
    public function votos(): HasMany
    {
        return $this->hasMany(Voto::class);
    }

    /**
     * Depois do sorteio ninguém vota, mesmo que o prazo ainda não tenha vencido.
     */
    public function aberta(): bool
    {
        return $this->encerra_em->isFuture() && $this->bolao->resultadoDoConcurso($this->concurso) === null;
    }

    /**
     * @return Collection<int, string> Nomes dos participantes ativos sem voto, pelo id.
     */
    public function faltamVotar(): Collection
    {
        return $this->bolao->participantes()->where('ativo', true)
            ->whereNotIn('id', $this->votos()->select('participante_id'))
            ->orderBy('id')->pluck('nome', 'id');
    }

    /**
     * Votos por número, do mais votado ao menos votado. O voto de quem foi desativado não conta.
     *
     * @return Collection<int, array{numero: string, votos: int}>
     */
    public function contagem(): Collection
    {
        return $this->votos()->whereRelation('participante', 'ativo', true)->pluck('numeros')
            ->flatten()
            ->countBy()
            ->map(fn (int $votos, int|string $numero): array => ['numero' => (string) $numero, 'votos' => $votos])
            ->sortBy([['votos', 'desc'], ['numero', 'asc']])
            ->values();
    }
}
