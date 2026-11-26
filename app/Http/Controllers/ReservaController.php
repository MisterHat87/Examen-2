<?php

namespace App\Http\Controllers;

use App\ServicioReservas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReservaController extends Controller
{
    public function store(Request $request, ServicioReservas $servicio): JsonResponse
    {
        $datos = $request->validate([
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.salida_id' => ['required', 'integer', 'min:1'],
            'items.*.cantidad_personas' => ['required', 'numeric', 'integer', 'min:1'],
        ]);

        return response()->json($servicio->reservar((int) $datos['cliente_id'], $datos['items']), 201);
    }
}
