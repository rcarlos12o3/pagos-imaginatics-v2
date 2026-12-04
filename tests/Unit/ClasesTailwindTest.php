<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * El proyecto usa Tailwind 4: las utilidades de opacidad de Tailwind 2/3 ya no existen
 * y se ignoran sin aviso (p. ej. un fondo de modal que debía ser translúcido sale opaco).
 */
class ClasesTailwindTest extends TestCase
{
    private const OBSOLETAS = '/\b(bg|text|border|divide|ring|placeholder)-opacity-\d+\b|\bflex-grow\b|\boverflow-ellipsis\b/';

    public function test_las_vistas_no_usan_utilidades_eliminadas_en_tailwind_4(): void
    {
        $vistas = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../../resources/views'));
        $hallazgos = [];

        foreach ($vistas as $archivo) {
            // welcome.blade.php trae el CSS de Tailwind compilado en línea
            if (!$archivo->isFile() || $archivo->getFilename() === 'welcome.blade.php') {
                continue;
            }

            foreach (file($archivo->getPathname()) as $n => $linea) {
                if (preg_match_all(self::OBSOLETAS, $linea, $m)) {
                    $hallazgos[] = basename(dirname($archivo->getPathname())) . '/' . $archivo->getFilename() . ':' . ($n + 1) . ' → ' . implode(', ', $m[0]);
                }
            }
        }

        $this->assertSame([], $hallazgos, "Usar la sintaxis de Tailwind 4 (p. ej. bg-black/50, ring-black/5, grow):\n" . implode("\n", $hallazgos));
    }
}
