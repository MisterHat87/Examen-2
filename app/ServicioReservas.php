<?php

namespace App;

use App\Models\ItemReserva;
use App\Models\Reserva;
use App\Models\Salida;
use App\Models\Tour;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ServicioReservas
{
    /**
     * @param  array<int, array{salida_id: int|string, cantidad_personas: int|string}>  $items
     */
    public function reservar(int $clienteId, array $items): Reserva
    {
        Validator::make(['cliente_id' => $clienteId, 'items' => $items], [
            'cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.salida_id' => ['required', 'integer', 'min:1'],
            'items.*.cantidad_personas' => ['required', 'numeric', 'integer', 'min:1'],
        ])->validate();

        $cantidades = [];
        foreach ($items as $item) {
            $salidaId = (int) $item['salida_id'];
            $cantidad = (int) $item['cantidad_personas'];
            $acumulada = $cantidades[$salidaId] ?? 0;

            if ($cantidad > PHP_INT_MAX - $acumulada) {
                throw ValidationException::withMessages(['items' => 'La cantidad solicitada es demasiado grande.']);
            }

            $cantidades[$salidaId] = $acumulada + $cantidad;
        }

        ksort($cantidades);

        return DB::transaction(function () use ($clienteId, $cantidades): Reserva {
            $detalles = [];
            $totalCentavos = 0;

            foreach ($cantidades as $salidaId => $cantidad) {
                // La condición y el descuento se ejecutan juntos, sin leer cupos previamente.
                $actualizadas = DB::table('salidas')
                    ->where('id', $salidaId)
                    ->where('cuposDisponibles', '>=', $cantidad)
                    ->decrement('cuposDisponibles', $cantidad);

                if ($actualizadas !== 1) {
                    throw ValidationException::withMessages([
                        'items' => "La salida {$salidaId} no existe o no tiene cupos suficientes.",
                    ]);
                }

                $salida = Salida::findOrFail($salidaId);
                $tour = Tour::find($salida->tour_id);

                if ($tour === null) {
                    throw ValidationException::withMessages(['items' => "La salida {$salidaId} no tiene un tour válido."]);
                }

                $precioCentavos = (int) str_replace('.', '', $tour->precioPorPersona);

                if ($precioCentavos < 0 || ($precioCentavos > 0 && $cantidad > intdiv(999999999999 - $totalCentavos, $precioCentavos))) {
                    throw ValidationException::withMessages(['items' => 'El total de la reserva está fuera del rango permitido.']);
                }

                $totalCentavos += $precioCentavos * $cantidad;
                $detalles[] = [
                    'salida_id' => $salidaId,
                    'cantidadPersonas' => $cantidad,
                    'precioUnitario' => $tour->precioPorPersona,
                ];
            }

            $reserva = new Reserva;
            $reserva->cliente_id = $clienteId;
            $reserva->fecha = now();
            $reserva->total = intdiv($totalCentavos, 100).'.'.str_pad((string) ($totalCentavos % 100), 2, '0', STR_PAD_LEFT);
            $reserva->save();

            foreach ($detalles as $detalle) {
                $item = new ItemReserva;
                $item->reserva_id = $reserva->id;
                $item->salida_id = $detalle['salida_id'];
                $item->cantidadPersonas = $detalle['cantidadPersonas'];
                $item->precioUnitario = $detalle['precioUnitario'];
                $item->save();
            }

            return $reserva->load('items');
        }, 5);
    }
}
