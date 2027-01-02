<?php

namespace App\Providers;

use App\Models\Bolao;
use App\Models\Cota;
use App\Models\Jogo;
use App\Models\PagamentoPendente;
use App\Models\Participante;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        JsonResource::withoutWrapping();
        Model::preventLazyLoading(! $this->app->isProduction());

        $this->configurarIsolamentoPorUsuario();
        $this->configurarLimitesDeRequisicao();
    }

    /**
     * Registros de outro usuário respondem 404, como se não existissem.
     */
    private function configurarIsolamentoPorUsuario(): void
    {
        Route::bind('bolao', fn (string $id): Bolao => request()->user()->boloes()->findOrFail($id));
        Route::bind('participante', fn (string $id): Participante => Participante::whereRelation('bolao', 'user_id', request()->user()->id)->findOrFail($id));
        Route::bind('acesso', fn (string $token): Participante => Participante::where('ativo', true)->where('token_acesso', $token)->firstOrFail());
        Route::bind('cota', fn (string $id): Cota => Cota::whereRelation('bolao', 'user_id', request()->user()->id)->findOrFail($id));
        Route::bind('pagamento_pendente', fn (string $id): PagamentoPendente => PagamentoPendente::whereRelation('bolao', 'user_id', request()->user()->id)->findOrFail($id));
        Route::bind('jogo', fn (string $id): Jogo => Jogo::whereRelation('bolao', 'user_id', request()->user()->id)->findOrFail($id));
    }

    /**
     * O front chama a API pelo servidor do Next.js, então vários usuários compartilham o mesmo IP.
     */
    private function configurarLimitesDeRequisicao(): void
    {
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by(Str::lower((string) $request->string('email')).'|'.$request->ip()));

        RateLimiter::for('whatsapp', fn (Request $request): Limit => Limit::perMinute(90)->by($request->user()->id));

        RateLimiter::for('acesso', fn (Request $request): Limit => Limit::perMinute(60)->by('acesso|'.$request->path()));

        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
    }
}
