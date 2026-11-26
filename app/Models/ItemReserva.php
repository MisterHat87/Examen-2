<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemReserva extends Model
{
    protected $table = 'items_reserva';

    protected $fillable = ['reserva_id', 'salida_id', 'cantidadPersonas', 'precioUnitario'];

    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class);
    }

    public function salida(): BelongsTo
    {
        return $this->belongsTo(Salida::class);
    }

    protected function casts(): array
    {
        return ['cantidadPersonas' => 'integer', 'precioUnitario' => 'decimal:2'];
    }
}
