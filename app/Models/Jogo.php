<?php

namespace App\Models;

use App\Enums\Modalidade;
use Database\Factories\JogoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('jogos')]
#[Fillable(['concurso', 'numeros', 'valor_pago', 'ativo'])]
class Jogo extends Model
{
    /** @use HasFactory<JogoFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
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
            'ativo' => 'boolean',
            'concurso' => 'integer',
            'valor_pago' => 'decimal:2',
        ];
    }

    /**
     * A aposta foi registrada na lotérica, e o valor pago sai do dinheiro do bolão.
     */
    public function feito(): bool
    {
        return $this->valor_pago !== null;
    }

    /**
     * Valor da aposta na Caixa, ou null quando a modalidade não usa dezenas simples.
     */
    public function valor(): ?float
    {
        return $this->bolao->modalidade->valorAposta($this->quantidadeNumeros());
    }

    public function quantidadeNumeros(): int
    {
        return count(Modalidade::separarNumeros($this->numeros));
    }

    /**
     * Pontos do jogo em cada sorteio do concurso (a Dupla Sena tem dois). Null enquanto não há resultado
     * ou quando a modalidade não usa dezenas simples.
     *
     * @return ?list<array{acertos: list<string>, pontos: int, premiado: bool}>
     */
    public function conferencia(): ?array
    {
        $modalidade = $this->bolao->modalidade;
        $resultado = $modalidade->volante() === null ? null : $this->bolao->resultadoDoConcurso($this->concurso);

        if ($resultado === null) {
            return null;
        }

        return array_map(function (array $dezenas) use ($modalidade): array {
            $sorteadas = array_map(intval(...), $dezenas);
            $acertos = array_values(array_filter(
                Modalidade::separarNumeros($this->numeros),
                fn (string $numero): bool => in_array((int) $numero, $sorteadas, true),
            ));

            return [
                'acertos' => $acertos,
                'pontos' => count($acertos),
                'premiado' => in_array(count($acertos), $modalidade->pontosPremiados(), true),
            ];
        }, array_values(array_filter([$resultado->dezenas, $resultado->dezenas_segundo_sorteio])));
    }

    /**
     * @return BelongsTo<Bolao, $this>
     */
    public function bolao(): BelongsTo
    {
        return $this->belongsTo(Bolao::class);
    }
}
