<?php

namespace App\Console\Commands;

use App\Support\Texto;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repara textos dañados por codificación en todas las tablas de la aplicación:
 * entidades HTML ("A &amp; J") y UTF-8 leído como CP850 ("AN├ôNIMA", "pr├│ximo").
 *
 * Sin --aplicar solo muestra lo que cambiaría. No toca las fechas de actualización.
 */
class RepararTextos extends Command
{
    protected $signature = 'datos:reparar-textos
                            {--aplicar : Guardar los cambios (sin esta opción solo se muestran)}
                            {--tabla=* : Limitar a estas tablas}';

    protected $description = 'Repara nombres y mensajes con caracteres mal codificados (├ô, ┬┤, &amp;...)';

    /** Tablas del framework o sin datos de negocio */
    private const EXCLUIDAS = [
        'migrations', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs',
        'sessions', 'sesiones', 'password_reset_tokens', 'users', 'usuarios',
    ];

    public function handle(): int
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->error('Este comando solo funciona con MySQL.');
            return self::FAILURE;
        }

        $columnas = collect(DB::select("
            SELECT c.TABLE_NAME AS tabla, c.COLUMN_NAME AS columna, c.DATA_TYPE AS tipo
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE()
              AND t.TABLE_TYPE = 'BASE TABLE'
              AND c.DATA_TYPE IN ('char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json')
              AND c.TABLE_NAME IN (SELECT TABLE_NAME FROM information_schema.COLUMNS
                                   WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'id')
        "))
            ->reject(fn ($c) => in_array($c->tabla, self::EXCLUIDAS, true))
            ->when($this->option('tabla'), fn ($c, $tablas) => $c->whereIn('tabla', $tablas))
            ->groupBy('tabla');

        $aplicar = (bool) $this->option('aplicar');
        $totalCambios = 0;
        $perdidos = [];

        foreach ($columnas as $tabla => $cols) {
            $cambiosTabla = 0;

            DB::table($tabla)->select(array_merge(['id'], $cols->pluck('columna')->all()))
                ->orderBy('id')
                ->chunk(500, function ($filas) use ($tabla, $cols, $aplicar, &$cambiosTabla, &$perdidos) {
                    foreach ($filas as $fila) {
                        $nuevos = [];

                        foreach ($cols as $col) {
                            $valor = $fila->{$col->columna};
                            if ($valor === null || $valor === '') {
                                continue;
                            }

                            $reparado = $col->tipo === 'json' ? $this->repararJson($valor) : Texto::reparar($valor);

                            if ($reparado !== $valor) {
                                $nuevos[$col->columna] = $reparado;
                                if ($cambiosTabla < 15) {
                                    $this->line("  <fg=gray>{$tabla}#{$fila->id}.{$col->columna}:</> "
                                        . $this->resumen($valor) . ' <fg=green>→</> ' . $this->resumen($reparado));
                                }
                            }

                            if (str_contains($reparado, Texto::PERDIDO)) {
                                $perdidos[] = "{$tabla}#{$fila->id}.{$col->columna}: " . $this->resumen($reparado);
                            }
                        }

                        if ($nuevos) {
                            $cambiosTabla++;
                            if ($aplicar) {
                                DB::table($tabla)->where('id', $fila->id)->update($nuevos);
                            }
                        }
                    }
                });

            if ($cambiosTabla > 0) {
                $this->info("{$tabla}: {$cambiosTabla} filas " . ($aplicar ? 'reparadas' : 'por reparar'));
                $this->newLine();
            }
            $totalCambios += $cambiosTabla;
        }

        if ($perdidos) {
            $this->warn('Textos con caracteres perdidos (�): corregir a mano.');
            foreach (array_unique($perdidos) as $p) {
                $this->line("  {$p}");
            }
            $this->newLine();
        }

        if ($totalCambios === 0) {
            $this->info('No hay textos que reparar.');
        } elseif (!$aplicar) {
            $this->comment("Total: {$totalCambios} filas. Ejecute con --aplicar para guardar los cambios.");
        } else {
            $this->info("Listo: {$totalCambios} filas reparadas.");
        }

        return self::SUCCESS;
    }

    /** Repara cada texto dentro del JSON sin alterar su estructura */
    private function repararJson(string $json): string
    {
        $datos = json_decode($json, true);
        if (!is_array($datos)) {
            return $json;
        }

        $cambio = false;
        array_walk_recursive($datos, function (&$v) use (&$cambio) {
            if (is_string($v)) {
                $r = Texto::reparar($v);
                if ($r !== $v) {
                    $v = $r;
                    $cambio = true;
                }
            }
        });

        return $cambio ? json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $json;
    }

    private function resumen(string $texto): string
    {
        $texto = preg_replace('/\s+/u', ' ', $texto);
        return mb_strlen($texto) > 70 ? mb_substr($texto, 0, 70) . '…' : $texto;
    }
}
