<?php

namespace App\Http\Controllers\Api;

use App\Enums\Relatorio;
use App\Http\Controllers\Controller;
use App\Models\Bolao;
use App\Services\RelatorioPdf;
use Illuminate\Http\Response;

class RelatorioController extends Controller
{
    public function __invoke(Bolao $bolao, Relatorio $relatorio, RelatorioPdf $relatorioPdf): Response
    {
        return $relatorioPdf->gerar($bolao, $relatorio)->download($relatorioPdf->nomeDoArquivo($bolao, $relatorio));
    }
}
