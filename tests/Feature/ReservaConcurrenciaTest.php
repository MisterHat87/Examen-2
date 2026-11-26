<?php

use App\Models\Cliente;
use App\Models\Salida;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

uses(TestCase::class);

test('dos procesos no pueden reservar simultaneamente el ultimo cupo', function (string $modo) {
    $archivo = tempnam(sys_get_temp_dir(), 'reservas-');
    $inicio = $archivo.'.inicio';
    $procesos = [];

    try {
        config(['database.connections.sqlite.database' => $archivo]);
        DB::purge('sqlite');
        expect(Artisan::call('migrate', ['--force' => true]))->toBe(0);
        DB::statement('PRAGMA journal_mode = '.$modo);

        $clientes = Cliente::factory()->count(2)->create();
        $salida = Salida::factory()->create(['cuposDisponibles' => 1]);

        $codigo = <<<'PHP'
        require $argv[1].'/vendor/autoload.php';
        $app = require $argv[1].'/bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $argv[2],
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.busy_timeout' => 5000,
        ]);
        Illuminate\Support\Facades\DB::purge('sqlite');
        Illuminate\Support\Facades\DB::listen(function ($query): void {
            if (str_starts_with($query->sql, 'update "salidas"')) {
                usleep(150000);
            }
        });
        file_put_contents($argv[5], 'listo');
        $limite = microtime(true) + 10;
        while (! is_file($argv[6])) {
            if (microtime(true) > $limite) {
                throw new RuntimeException('No se recibio la senal de inicio.');
            }
            usleep(10000);
        }
        try {
            $app->make(App\ServicioReservas::class)->reservar((int) $argv[3], [
                ['salida_id' => (int) $argv[4], 'cantidad_personas' => 1],
            ]);
            echo '201';
        } catch (Illuminate\Validation\ValidationException $exception) {
            echo '422';
        }
        PHP;

        foreach ($clientes as $indice => $cliente) {
            $proceso = new Process([
                PHP_BINARY, '-r', $codigo, base_path(), $archivo,
                (string) $cliente->id, (string) $salida->id, $archivo.'.listo'.$indice, $inicio,
            ], base_path(), ['APP_ENV' => 'testing']);
            $proceso->setTimeout(15);
            $proceso->start();
            $procesos[] = $proceso;
        }

        $limite = microtime(true) + 10;
        while (! is_file($archivo.'.listo0') || ! is_file($archivo.'.listo1')) {
            if (microtime(true) > $limite) {
                throw new RuntimeException('Los procesos no iniciaron: '.$procesos[0]->getOutput().$procesos[1]->getOutput());
            }
            usleep(10000);
        }
        touch($inicio);

        $resultados = [];
        foreach ($procesos as $proceso) {
            $proceso->wait();
            expect($proceso->isSuccessful())->toBeTrue($proceso->getErrorOutput().$proceso->getOutput());
            $resultados[] = trim($proceso->getOutput());
        }
        sort($resultados);

        expect($resultados)->toBe(['201', '422'])
            ->and($salida->fresh()->cuposDisponibles)->toBe(0);
        $this->assertDatabaseCount('reservas', 1);
        $this->assertDatabaseCount('items_reserva', 1);
    } finally {
        foreach ($procesos as $proceso) {
            if ($proceso->isRunning()) {
                $proceso->stop();
            }
        }
        DB::disconnect('sqlite');
        foreach ([$archivo, $archivo.'-wal', $archivo.'-shm', $archivo.'-journal', $archivo.'.listo0', $archivo.'.listo1', $inicio] as $temporal) {
            if (is_file($temporal)) {
                unlink($temporal);
            }
        }
    }
})->with(['DELETE', 'WAL']);
