<?php

namespace App\Console\Commands;

use App\Services\Aliados\EntregadorAvisos;
use Illuminate\Console\Command;

/** Entrega los avisos pendientes y los reintentos que ya tocan */
class EntregarAvisosAliados extends Command
{
    protected $signature = 'aliados:entregar';

    protected $description = 'Entrega a las apps aliadas los avisos pendientes y reintenta los que fallaron';

    public function handle(EntregadorAvisos $entregador): int
    {
        $r = $entregador->entregarPendientes(200);

        if (array_sum($r) > 0) {
            $this->info("Entregados: {$r['entregados']}, por reintentar: {$r['reintentar']}, fallidos: {$r['fallidos']}.");
        }

        return self::SUCCESS;
    }
}
