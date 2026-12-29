<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Whatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class ConexaoWhatsappController extends Controller
{
    public function show(Request $request, Whatsapp $whatsapp): JsonResponse
    {
        return response()->json($whatsapp->conexao($request->user()->whatsapp_sessao));
    }

    public function conectar(Request $request, Whatsapp $whatsapp): JsonResponse
    {
        $usuario = $request->user();

        if ($usuario->whatsapp_sessao === null) {
            $usuario->forceFill(['whatsapp_sessao' => 'bolao-'.Str::lower((string) Str::ulid())])->save();
        }

        $whatsapp->conectar($usuario->whatsapp_sessao);

        return response()->json($whatsapp->conexao($usuario->whatsapp_sessao));
    }

    /**
     * Remove o aparelho conectado; os bolões continuam vinculados aos seus grupos.
     */
    public function desconectar(Request $request, Whatsapp $whatsapp): Response
    {
        $usuario = $request->user();

        if ($usuario->whatsapp_sessao !== null) {
            $whatsapp->desconectar($usuario->whatsapp_sessao);
            $usuario->forceFill(['whatsapp_sessao' => null])->save();
        }

        return response()->noContent();
    }
}
