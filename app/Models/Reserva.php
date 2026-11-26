<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reserva extends Model
{
    protected $fillable = ['cliente_id', 'fecha', 'total'];

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function salidas(): BelongsToMany
    {
        return $this->belongsToMany(Salida::class, 'items_reserva')
            ->withPivot('cantidadPersonas', 'precioUnitario')
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ItemReserva::class);
    }

    protected function casts(): array
    {
        return ['fecha' => 'datetime', 'total' => 'decimal:2'];
    }
}
