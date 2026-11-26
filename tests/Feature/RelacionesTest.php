<?php

use App\Models\Cliente;
use App\Models\Guia;
use App\Models\ItemEnReserva;
use App\Models\ItemReserva;
use App\Models\Salida;
use App\Models\Tour;
use App\ServicioReservas;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('cliente y reserva se relacionan y cada item representa una salida reservada', function () {
    $cliente = Cliente::factory()->create();
    $salidas = Salida::factory()->count(2)->create();
    $reserva = app(ServicioReservas::class)->reservar($cliente->id, [
        ['salida_id' => $salidas[0]->id, 'cantidad_personas' => 2],
        ['salida_id' => $salidas[1]->id, 'cantidad_personas' => 1],
    ]);

    expect($reserva->cliente->is($cliente))->toBeTrue()
        ->and($cliente->reservas->sole()->is($reserva))->toBeTrue()
        ->and($reserva->salidas)->toHaveCount(2)
        ->and($reserva->salidas[0]->pivot->cantidadPersonas)->toBe(2)
        ->and($reserva->fecha)->not->toBeNull();

    $item = $reserva->items->first();
    expect($item->reserva->is($reserva))->toBeTrue()
        ->and($item->salida->is($salidas[0]))->toBeTrue()
        ->and(ItemEnReserva::find($item->id)->getTable())->toBe('items_reserva');
});

test('una salida puede no tener guia y un guia puede atender varias salidas', function () {
    $sinGuia = Salida::factory()->create();
    $guia = Guia::factory()->create();
    $salidas = Salida::factory()->count(2)->create(['guia_id' => $guia->id]);

    expect($sinGuia->guia)->toBeNull()
        ->and($salidas[0]->guia->is($guia))->toBeTrue()
        ->and($salidas[1]->guia->is($guia))->toBeTrue();

    $guia->delete();

    expect($salidas[0]->fresh()->guia_id)->toBeNull()
        ->and($salidas[1]->fresh()->guia_id)->toBeNull();
    $this->assertDatabaseCount('salidas', 3);
});

test('las salidas pertenecen al tour y se eliminan con el por composicion', function () {
    $tour = Tour::factory()->create();
    $salidas = Salida::factory()->count(2)->create(['tour_id' => $tour->id]);
    $otraSalida = Salida::factory()->create();

    expect($tour->salidas)->toHaveCount(2)
        ->and($salidas[0]->tour->is($tour))->toBeTrue()
        ->and($salidas[0]->fecha)->not->toBeNull();

    $tour->delete();

    $this->assertDatabaseCount('salidas', 1);
    $this->assertDatabaseHas('salidas', ['id' => $otraSalida->id]);
});

test('el correo de cada cliente es unico', function () {
    Cliente::factory()->create(['correo' => 'cliente@example.com']);

    expect(fn () => Cliente::factory()->create(['correo' => 'cliente@example.com']))
        ->toThrow(QueryException::class);

    $this->assertDatabaseCount('clientes', 1);
});

test('los items no pueden quedar huerfanos al eliminar su reserva', function () {
    $cliente = Cliente::factory()->create();
    $salida = Salida::factory()->create();
    $reserva = app(ServicioReservas::class)->reservar($cliente->id, [
        ['salida_id' => $salida->id, 'cantidad_personas' => 1],
    ]);

    $reserva->delete();

    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('items_reserva', 0);
    $this->assertDatabaseHas('salidas', ['id' => $salida->id]);
    expect(ItemReserva::count())->toBe(0);
});

test('una salida necesita tour y una reserva necesita cliente', function () {
    $cliente = Cliente::factory()->create();
    $salida = Salida::factory()->create();
    $reserva = app(ServicioReservas::class)->reservar($cliente->id, [
        ['salida_id' => $salida->id, 'cantidad_personas' => 1],
    ]);

    expect(fn () => $salida->update(['tour_id' => null]))->toThrow(QueryException::class);
    expect(fn () => $reserva->update(['cliente_id' => null]))->toThrow(QueryException::class);

    expect($salida->fresh()->tour_id)->not->toBeNull()
        ->and($reserva->fresh()->cliente_id)->toBe($cliente->id);
});
