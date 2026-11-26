<?php

use App\Models\Cliente;
use App\Models\ItemReserva;
use App\Models\Reserva;
use App\Models\Salida;
use App\Models\Tour;
use App\ServicioReservas;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->cliente = Cliente::factory()->create();
    $this->primera = Salida::factory()->create([
        'tour_id' => Tour::factory()->create(['precioPorPersona' => '10.10'])->id,
        'cuposDisponibles' => 5,
    ]);
    $this->segunda = Salida::factory()->create([
        'tour_id' => Tour::factory()->create(['precioPorPersona' => '20.25'])->id,
        'cuposDisponibles' => 4,
    ]);
    $this->datos = [
        'cliente_id' => $this->cliente->id,
        'items' => [
            ['salida_id' => $this->primera->id, 'cantidad_personas' => 2],
            ['salida_id' => $this->segunda->id, 'cantidad_personas' => 3],
        ],
    ];
});

test('registra dos salidas, descuenta cupos y conserva los precios originales', function () {
    $respuesta = $this->postJson('/reservas', $this->datos);

    $respuesta->assertCreated()
        ->assertJsonPath('cliente_id', $this->cliente->id)
        ->assertJsonPath('total', '80.95')
        ->assertJsonCount(2, 'items');

    $this->assertDatabaseCount('reservas', 1);
    $this->assertDatabaseCount('items_reserva', 2);

    $reserva = Reserva::sole();
    expect($reserva->cliente_id)->toBe($this->cliente->id)
        ->and($reserva->id)->toBe($respuesta->json('id'))
        ->and($reserva->total)->toBe('80.95');

    $this->assertDatabaseHas('items_reserva', [
        'reserva_id' => $reserva->id,
        'salida_id' => $this->primera->id,
        'cantidadPersonas' => 2,
        'precioUnitario' => '10.10',
    ]);
    $this->assertDatabaseHas('items_reserva', [
        'reserva_id' => $reserva->id,
        'salida_id' => $this->segunda->id,
        'cantidadPersonas' => 3,
        'precioUnitario' => '20.25',
    ]);

    expect($this->primera->fresh()->cuposDisponibles)->toBe(3)
        ->and($this->segunda->fresh()->cuposDisponibles)->toBe(1);

    Tour::whereKey($this->primera->tour_id)->update(['precioPorPersona' => '999.00']);
    $item = ItemReserva::where('salida_id', $this->primera->id)->sole();
    expect($item->precioUnitario)->toBe('10.10')
        ->and($item->cantidadPersonas)->toBe(2)
        ->and(Reserva::sole()->total)->toBe('80.95');
})->group('inciso-e');

test('revierte todo si la segunda salida no tiene cupos', function () {
    $this->segunda->cuposDisponibles = 1;
    $this->segunda->save();

    $this->postJson('/reservas', $this->datos)->assertUnprocessable()->assertJsonValidationErrors('items');

    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('items_reserva', 0);
    expect($this->primera->fresh()->cuposDisponibles)->toBe(5)
        ->and($this->segunda->fresh()->cuposDisponibles)->toBe(1);
})->group('inciso-e');

test('revierte los descuentos si una salida no existe', function () {
    $this->datos['items'][1]['salida_id'] = 999999;

    $this->postJson('/reservas', $this->datos)->assertUnprocessable()->assertJsonValidationErrors('items');

    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('items_reserva', 0);
    expect($this->primera->fresh()->cuposDisponibles)->toBe(5);
});

test('agrupa las salidas duplicadas en un solo item', function () {
    $this->datos['items'] = [
        ['salida_id' => $this->primera->id, 'cantidad_personas' => 2],
        ['salida_id' => $this->primera->id, 'cantidad_personas' => 3],
    ];

    $this->postJson('/reservas', $this->datos)->assertCreated()
        ->assertJsonPath('total', '50.50')
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.cantidadPersonas', 5);

    expect($this->primera->fresh()->cuposDisponibles)->toBe(0);
    $this->assertDatabaseCount('items_reserva', 1);
});

test('rechaza duplicados cuando su suma supera los cupos', function () {
    $this->datos['items'] = [
        ['salida_id' => $this->primera->id, 'cantidad_personas' => 3],
        ['salida_id' => $this->primera->id, 'cantidad_personas' => 3],
    ];

    $this->postJson('/reservas', $this->datos)->assertUnprocessable();

    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('items_reserva', 0);
    expect($this->primera->fresh()->cuposDisponibles)->toBe(5);
});

test('rechaza cantidades que no son enteros positivos', function ($cantidad) {
    $this->datos['items'][0]['cantidad_personas'] = $cantidad;

    $this->postJson('/reservas', $this->datos)->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.cantidad_personas');

    $this->assertDatabaseCount('reservas', 0);
    expect($this->primera->fresh()->cuposDisponibles)->toBe(5);
})->with([0, -1, 1.5, 'texto', null, true]);

test('acepta cantidades enteras enviadas como texto desde un formulario', function () {
    $this->datos['items'][0]['cantidad_personas'] = '2';

    $this->postJson('/reservas', $this->datos)->assertCreated()->assertJsonPath('total', '80.95');
});

test('valida cliente e items requeridos', function (array $datos, string $campo) {
    $this->postJson('/reservas', $datos)->assertUnprocessable()->assertJsonValidationErrors($campo);

    $this->assertDatabaseCount('reservas', 0);
})->with([
    'sin datos' => [[], 'cliente_id'],
    'cliente inexistente' => [['cliente_id' => 999999, 'items' => [['salida_id' => 1, 'cantidad_personas' => 1]]], 'cliente_id'],
    'items vacios' => [['cliente_id' => 1, 'items' => []], 'items'],
    'sin salida' => [['cliente_id' => 1, 'items' => [['cantidad_personas' => 1]]], 'items.0.salida_id'],
]);

test('el servicio tambien rechaza cantidades invalidas cuando se llama directamente', function () {
    expect(fn () => app(ServicioReservas::class)->reservar($this->cliente->id, [
        ['salida_id' => $this->primera->id, 'cantidad_personas' => 0],
    ]))->toThrow(ValidationException::class);

    $this->assertDatabaseCount('reservas', 0);
});

test('revierte la reserva y los items si ocurre un error al guardar el segundo item', function () {
    $segundaId = $this->segunda->id;
    ItemReserva::creating(function (ItemReserva $item) use ($segundaId): void {
        if ($item->salida_id === $segundaId) {
            throw new RuntimeException('Error al guardar el segundo item.');
        }
    });

    try {
        expect(fn () => app(ServicioReservas::class)->reservar($this->cliente->id, $this->datos['items']))
            ->toThrow(RuntimeException::class, 'Error al guardar el segundo item.');
    } finally {
        ItemReserva::flushEventListeners();
    }

    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('items_reserva', 0);
    expect($this->primera->fresh()->cuposDisponibles)->toBe(5)
        ->and($this->segunda->fresh()->cuposDisponibles)->toBe(4);
});
