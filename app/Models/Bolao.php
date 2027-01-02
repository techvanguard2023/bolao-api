<?php

namespace App\Models;

use App\Enums\Modalidade;
use Database\Factories\BolaoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

#[Table('boloes')]
#[Fillable(['nome', 'modalidade', 'ativo', 'cota_base', 'concurso_atual', 'saldo_anterior', 'whatsapp_group_id', 'whatsapp_group_name'])]
class Bolao extends Model
{
    /** @use HasFactory<BolaoFactory> */
    use HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'ativo' => true,
        'saldo_anterior' => 0,
    ];

    /**
     * @var array<int, ?ResultadoLoteria>
     */
    private array $resultados = [];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'modalidade' => Modalidade::class,
            'ativo' => 'boolean',
            'cota_base' => 'decimal:2',
            'concurso_atual' => 'integer',
            'saldo_anterior' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<Participante, $this>
     */
    public function participantes(): HasMany
    {
        return $this->hasMany(Participante::class);
    }

    /**
     * @return HasMany<Cota, $this>
     */
    public function cotas(): HasMany
    {
        return $this->hasMany(Cota::class);
    }

    /**
     * @return HasMany<Jogo, $this>
     */
    public function jogos(): HasMany
    {
        return $this->hasMany(Jogo::class)->chaperone();
    }

    /**
     * @return HasMany<Cota, $this>
     */
    public function cotasDoConcursoAtual(): HasMany
    {
        return $this->cotas()->where('concurso', $this->concurso_atual);
    }

    /**
     * @return HasMany<Jogo, $this>
     */
    public function jogosDoConcursoAtual(): HasMany
    {
        return $this->jogos()->where('concurso', $this->concurso_atual);
    }

    /**
     * @return HasMany<ConcursoEncerrado, $this>
     */
    public function concursosEncerrados(): HasMany
    {
        return $this->hasMany(ConcursoEncerrado::class);
    }

    /**
     * @return HasMany<PagamentoPendente, $this>
     */
    public function pagamentosPendentes(): HasMany
    {
        return $this->hasMany(PagamentoPendente::class);
    }

    /**
     * @return HasMany<ResultadoManual, $this>
     */
    public function resultadosManuais(): HasMany
    {
        return $this->hasMany(ResultadoManual::class);
    }

    /**
     * @return HasMany<Votacao, $this>
     */
    public function votacoes(): HasMany
    {
        return $this->hasMany(Votacao::class)->chaperone();
    }

    public function votacaoAtual(): ?Votacao
    {
        return $this->votacoes()->firstWhere('concurso', $this->concurso_atual);
    }

    public function resultadoDoConcurso(?int $concurso): ?ResultadoLoteria
    {
        if ($concurso === null) {
            return null;
        }

        if (! array_key_exists($concurso, $this->resultados)) {
            $this->carregarResultados([$concurso]);
        }

        return $this->resultados[$concurso];
    }

    /**
     * Busca de uma vez os resultados que serão pedidos em resultadoDoConcurso(). Onde falta o oficial, usa o
     * que o organizador informou, como um ResultadoLoteria que não existe no banco.
     *
     * @param  list<int>  $concursos
     */
    public function carregarResultados(array $concursos): void
    {
        $encontrados = ResultadoLoteria::where('modalidade', $this->modalidade)->whereIn('concurso', $concursos)->get()->keyBy('concurso');
        $faltam = array_values(array_diff($concursos, $encontrados->keys()->all()));

        if ($faltam !== []) {
            foreach ($this->resultadosManuais()->whereIn('concurso', $faltam)->get() as $manual) {
                $encontrados->put($manual->concurso, new ResultadoLoteria([
                    'modalidade' => $this->modalidade,
                    'acumulado' => false,
                    ...$manual->only(['concurso', 'dezenas', 'dezenas_segundo_sorteio']),
                ]));
            }
        }

        foreach ($concursos as $concurso) {
            $this->resultados[$concurso] = $encontrados->get($concurso);
        }
    }

    /**
     * Concursos encerrados, do mais novo ao mais antigo, com os jogos e resultados já carregados.
     *
     * @return Collection<int, ConcursoEncerrado>
     */
    public function historico(): Collection
    {
        $this->load('jogos');
        $encerrados = $this->concursosEncerrados()->latest('id')->get();
        $encerrados->each->setRelation('bolao', $this);
        $this->carregarResultados($encerrados->pluck('concurso')->all());

        return $encerrados;
    }

    /**
     * Corrige o número do concurso em andamento, levando junto os jogos, os pagamentos e a votação dele.
     */
    public function definirConcurso(?int $concurso): void
    {
        DB::transaction(function () use ($concurso): void {
            $this->cotasDoConcursoAtual()->update(['concurso' => $concurso]);
            $this->jogosDoConcursoAtual()->update(['concurso' => $concurso]);
            $this->votacoes()->where('concurso', $this->concurso_atual)->update(['concurso' => $concurso]);
            $this->update(['concurso_atual' => $concurso]);
        });
    }
}
