<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tour extends Model
{
    use HasFactory;

    protected $fillable = ['nombre', 'precioPorPersona', 'duracionHoras'];

    public function salidas(): HasMany
    {
        return $this->hasMany(Salida::class);
    }

    protected function casts(): array
    {
        return ['precioPorPersona' => 'decimal:2', 'duracionHoras' => 'integer'];
    }
}
