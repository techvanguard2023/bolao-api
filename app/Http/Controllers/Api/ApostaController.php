<?php

namespace App\Http\Controllers\Api;

use App\Enums\Modalidade;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class ApostaController extends Controller
{
    public function index(Modalidade $modalidade): JsonResponse
    {
        return response()->json($modalidade->apostas());
    }
}
