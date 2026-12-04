<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReportesService
{
    public function generar(
        int $storeId,
        string $tipo,
        ?string $fechaInicio,
        ?string $fechaFin,
        string $agrupacion,
        bool $incluirCompras,
        bool $incluirEgresos,
    ): array {
        $ventas = in_array($tipo, ['ventas', 'general'], true)
            ? $this->datosVentas($storeId, $fechaInicio, $fechaFin, $agrupacion)
            : null;
        $inventario = in_array($tipo, ['inventario', 'general'], true)
            ? $this->datosInventario($storeId)
            : null;
        $compras = $incluirCompras && in_array($tipo, ['compras', 'general'], true)
            ? $this->datosCompras($storeId, $fechaInicio, $fechaFin, $agrupacion)
            : null;
        $egresos = $incluirEgresos && in_array($tipo, ['egresos', 'general'], true)
            ? $this->datosEgresos($storeId, $fechaInicio, $fechaFin, $agrupacion)
            : null;
        $clientes = in_array($tipo, ['clientes', 'general'], true)
            ? $this->datosClientes($storeId, $fechaInicio, $fechaFin, $agrupacion)
            : null;

        if ($tipo === 'general') {
            $resumen = [
                $this->indicador('Ventas totales', $ventas['total'], true),
                $this->indicador('Transacciones', $ventas['cantidad']),
            ];
            $secciones = $ventas['secciones'];

            if ($compras) {
                $resumen[] = $this->indicador('Compras de inventario', $compras['total'], true);
                $secciones = array_merge($secciones, $compras['secciones']);
            }
            if ($egresos) {
                $resumen[] = $this->indicador('Gastos operativos', $egresos['gastos'], true);
                $resumen[] = $this->indicador('Egresos totales', $egresos['total'], true);
                $secciones = array_merge($secciones, $egresos['secciones']);
            }
            if ($inventario) {
                $resumen[] = $this->indicador('Productos activos', $inventario['cantidad']);
                $resumen[] = $this->indicador('Valor del inventario', $inventario['valor'], true);
                $secciones = array_merge($secciones, $inventario['secciones']);
            }
            if ($clientes) {
                $resumen[] = $this->indicador('Clientes activos', $clientes['activos']);
                $resumen[] = $this->indicador('Clientes nuevos en el periodo', $clientes['nuevos']);
                $secciones = array_merge($secciones, $clientes['secciones']);
            }

            return [
                'titulo' => 'Reporte general',
                'resumen' => $resumen,
                'secciones' => $secciones,
            ];
        }

        $datos = match ($tipo) {
            'ventas' => $ventas,
            'inventario' => $inventario,
            'compras' => $compras,
            'egresos' => $egresos,
            'clientes' => $clientes,
        };

        return [
            'titulo' => $datos['titulo'],
            'resumen' => $datos['resumen'],
            'secciones' => $datos['secciones'],
        ];
    }

    private function datosVentas(int $storeId, ?string $fechaInicio, ?string $fechaFin, string $agrupacion): array
    {
        $consulta = DB::table('ventas as v')
            ->leftJoin('clientes as c', 'v.id_cliente', '=', 'c.id_cliente')
            ->leftJoin('usuarios as u', 'v.id_usuario', '=', 'u.id_usuario')
            ->where('v.id_tienda', $storeId)
            ->where(function ($query) {
                $query->whereNull('v.notas')
                    ->orWhere(function ($query) {
                        $query->where('v.notas', 'not like', 'CANCELADA:%')
                            ->where('v.notas', 'not like', 'DEVOLUCION:%');
                    });
            });
        $this->filtrarFechas($consulta, 'v.fecha', $fechaInicio, $fechaFin);

        $ventas = $consulta
            ->orderByDesc('v.fecha')
            ->orderByDesc('v.id_venta')
            ->get([
                'v.folio',
                'v.fecha',
                'c.nombre as cliente',
                'u.nombre as empleado',
                'v.subtotal',
                'v.descuento',
                'v.total',
            ])
            ->map(fn ($venta) => [
                'folio' => $venta->folio,
                'fecha' => $venta->fecha,
                'cliente' => $venta->cliente ?? 'Público general',
                'empleado' => $venta->empleado ?? '—',
                'subtotal' => (float) $venta->subtotal,
                'descuento' => (float) $venta->descuento,
                'total' => (float) $venta->total,
            ]);

        $total = (float) $ventas->sum('total');

        return [
            'titulo' => 'Reporte de ventas',
            'total' => $total,
            'cantidad' => $ventas->count(),
            'resumen' => [
                $this->indicador('Ventas totales', $total, true),
                $this->indicador('Transacciones', $ventas->count()),
                $this->indicador('Ticket promedio', $ventas->isEmpty() ? 0 : $total / $ventas->count(), true),
            ],
            'secciones' => [
                $this->seccionAgrupada('Ventas por '.$this->nombreAgrupacion($agrupacion), $ventas->all(), $agrupacion),
                $this->seccion('Detalle de ventas', ['Folio', 'Fecha', 'Cliente', 'Registró', 'Subtotal', 'Descuento (%)', 'Total'], $ventas->map(fn ($venta) => array_values($venta))->all()),
            ],
        ];
    }

    private function datosInventario(int $storeId): array
    {
        $productos = DB::table('productos as p')
            ->join('catalogo_productos as c', 'p.id_catalogo', '=', 'c.id_catalogo')
            ->leftJoin('unidades as u', 'p.id_unidad', '=', 'u.id_unidad')
            ->where('p.id_tienda', $storeId)
            ->where('p.activo', 1)
            ->orderBy('c.nombre')
            ->get([
                'c.nombre',
                'p.presentacion',
                'u.codigo as unidad',
                'p.stock_actual',
                'p.stock_minimo',
                'p.precio_venta',
            ])
            ->map(fn ($producto) => [
                'nombre' => $producto->nombre,
                'presentacion' => $producto->presentacion ?? '—',
                'unidad' => $producto->unidad ?? '—',
                'stock' => (float) $producto->stock_actual,
                'minimo' => (float) $producto->stock_minimo,
                'precio' => (float) $producto->precio_venta,
                'valor' => (float) $producto->stock_actual * (float) $producto->precio_venta,
            ]);
        $cantidad = $productos->sum('stock');
        $valor = $productos->sum('valor');

        return [
            'titulo' => 'Reporte de inventario',
            'cantidad' => $productos->count(),
            'valor' => $valor,
            'resumen' => [
                $this->indicador('Productos activos', $productos->count()),
                $this->indicador('Unidades en existencia', $cantidad),
                $this->indicador('Valor del inventario', $valor, true),
            ],
            'secciones' => [
                $this->seccion('Existencias actuales', ['Producto', 'Presentación', 'Unidad', 'Existencia', 'Mínimo', 'Precio de venta', 'Valor de existencia'], $productos->map(fn ($producto) => array_values($producto))->all()),
            ],
        ];
    }

    private function datosCompras(int $storeId, ?string $fechaInicio, ?string $fechaFin, string $agrupacion): array
    {
        $consulta = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'c.id_proveedor', '=', 'p.id_proveedor')
            ->where('c.id_tienda', $storeId);
        $this->filtrarFechas($consulta, 'c.fecha', $fechaInicio, $fechaFin);

        $compras = $consulta
            ->orderByDesc('c.fecha')
            ->orderByDesc('c.id_compra')
            ->get(['c.folio', 'c.fecha', 'p.nombre as proveedor', 'c.total'])
            ->map(fn ($compra) => [
                'folio' => $compra->folio ?? '—',
                'fecha' => $compra->fecha,
                'proveedor' => $compra->proveedor ?? '—',
                'total' => (float) $compra->total,
            ]);
        $total = (float) $compras->sum('total');

        return [
            'titulo' => 'Reporte de compras',
            'total' => $total,
            'resumen' => [
                $this->indicador('Compras registradas', $compras->count()),
                $this->indicador('Total de compras', $total, true),
            ],
            'secciones' => [
                $this->seccionAgrupada('Compras por '.$this->nombreAgrupacion($agrupacion), $compras->all(), $agrupacion),
                $this->seccion('Detalle de compras', ['Folio', 'Fecha', 'Proveedor', 'Total'], $compras->map(fn ($compra) => array_values($compra))->all()),
            ],
        ];
    }

    private function datosEgresos(int $storeId, ?string $fechaInicio, ?string $fechaFin, string $agrupacion): array
    {
        $consultaCompras = DB::table('compras as c')
            ->leftJoin('proveedores as p', 'c.id_proveedor', '=', 'p.id_proveedor')
            ->where('c.id_tienda', $storeId);
        $this->filtrarFechas($consultaCompras, 'c.fecha', $fechaInicio, $fechaFin);
        $compras = $consultaCompras->get([
            'c.folio',
            'c.fecha',
            'c.total',
            'p.nombre as proveedor',
        ])->map(fn ($compra) => [
            'fecha' => $compra->fecha,
            'tipo' => 'Compra de inventario',
            'concepto' => $compra->proveedor ?? 'Compra '.($compra->folio ?? ''),
            'categoria' => $compra->folio ?? '—',
            'monto' => (float) $compra->total,
        ]);

        $consultaGastos = DB::table('gastos')
            ->where('id_tienda', $storeId);
        $this->filtrarFechas($consultaGastos, 'fecha', $fechaInicio, $fechaFin);
        $gastos = $consultaGastos->get(['fecha', 'concepto', 'categoria', 'monto'])
            ->map(fn ($gasto) => [
                'fecha' => $gasto->fecha,
                'tipo' => 'Gasto operativo',
                'concepto' => $gasto->concepto,
                'categoria' => $this->nombreCategoria((string) $gasto->categoria),
                'monto' => (float) $gasto->monto,
            ]);

        $movimientos = $compras->concat($gastos)->sortByDesc('fecha')->values();
        $totalCompras = (float) $compras->sum('monto');
        $totalGastos = (float) $gastos->sum('monto');
        $total = $totalCompras + $totalGastos;

        return [
            'titulo' => 'Reporte de egresos',
            'gastos' => $totalGastos,
            'total' => $total,
            'resumen' => [
                $this->indicador('Total de egresos', $total, true),
                $this->indicador('Compras de inventario', $totalCompras, true),
                $this->indicador('Gastos operativos', $totalGastos, true),
            ],
            'secciones' => [
                $this->seccionAgrupada('Egresos por '.$this->nombreAgrupacion($agrupacion), $movimientos->all(), $agrupacion, 'monto'),
                $this->seccion('Detalle de egresos', ['Fecha', 'Tipo', 'Concepto', 'Referencia / categoría', 'Monto'], $movimientos->map(fn ($movimiento) => array_values($movimiento))->all()),
            ],
        ];
    }

    private function datosClientes(int $storeId, ?string $fechaInicio, ?string $fechaFin, string $agrupacion): array
    {
        $ventasQuery = DB::table('ventas')
            ->where('id_tienda', $storeId)
            ->whereNotNull('id_cliente')
            ->where(function ($query) {
                $query->whereNull('notas')
                    ->orWhere(function ($query) {
                        $query->where('notas', 'not like', 'CANCELADA:%')
                            ->where('notas', 'not like', 'DEVOLUCION:%');
                    });
            });
        $this->filtrarFechas($ventasQuery, 'fecha', $fechaInicio, $fechaFin);
        $ventasPorCliente = $ventasQuery
            ->select('id_cliente', DB::raw('COUNT(*) as ventas'), DB::raw('SUM(total) as total'))
            ->groupBy('id_cliente')
            ->get()
            ->keyBy('id_cliente');

        $clientes = DB::table('clientes')
            ->where('id_tienda', $storeId)
            ->where('activo', 1)
            ->orderBy('nombre')
            ->get(['id_cliente', 'nombre', 'telefono', 'correo', 'creado_en'])
            ->map(function ($cliente) use ($ventasPorCliente) {
                $ventas = $ventasPorCliente->get($cliente->id_cliente);

                return [
                    'nombre' => $cliente->nombre,
                    'telefono' => $cliente->telefono ?? '—',
                    'correo' => $cliente->correo ?? '—',
                    'registro' => $cliente->creado_en ?? '—',
                    'ventas' => (int) ($ventas->ventas ?? 0),
                    'total' => (float) ($ventas->total ?? 0),
                ];
            })
            ->sortByDesc('total')
            ->values();

        $nuevosQuery = DB::table('clientes')
            ->where('id_tienda', $storeId)
            ->where('activo', 1);
        $this->filtrarFechas($nuevosQuery, 'creado_en', $fechaInicio, $fechaFin);
        $nuevos = $nuevosQuery->get(['creado_en'])
            ->map(fn ($cliente) => ['fecha' => $cliente->creado_en, 'monto' => 0]);

        return [
            'titulo' => 'Reporte de clientes',
            'activos' => $clientes->count(),
            'nuevos' => $nuevos->count(),
            'resumen' => [
                $this->indicador('Clientes activos', $clientes->count()),
                $this->indicador('Clientes nuevos en el periodo', $nuevos->count()),
                $this->indicador('Ventas a clientes en el periodo', $ventasPorCliente->sum('ventas')),
            ],
            'secciones' => [
                $this->seccionAgrupada('Clientes nuevos por '.$this->nombreAgrupacion($agrupacion), $nuevos->all(), $agrupacion),
                $this->seccion('Clientes activos', ['Cliente', 'Teléfono', 'Correo', 'Registro', 'Ventas en el periodo', 'Importe de ventas'], $clientes->map(fn ($cliente) => array_values($cliente))->all()),
            ],
        ];
    }

    private function seccionAgrupada(string $titulo, array $registros, string $agrupacion, string $campoImporte = 'total'): array
    {
        $grupos = [];
        foreach ($registros as $registro) {
            if (empty($registro['fecha'])) {
                continue;
            }

            $fecha = Carbon::parse($registro['fecha']);
            if ($agrupacion === 'semana') {
                $inicio = $fecha->copy()->startOfWeek();
                $clave = $inicio->toDateString();
                $periodo = $inicio->format('d/m/Y').' - '.$inicio->copy()->endOfWeek()->format('d/m/Y');
            } elseif ($agrupacion === 'mes') {
                $clave = $fecha->format('Y-m');
                $periodo = $fecha->format('m/Y');
            } else {
                $clave = $fecha->toDateString();
                $periodo = $fecha->format('d/m/Y');
            }

            $grupos[$clave] ??= ['periodo' => $periodo, 'registros' => 0, 'importe' => 0.0];
            $grupos[$clave]['registros']++;
            $grupos[$clave]['importe'] += (float) ($registro[$campoImporte] ?? 0);
        }
        ksort($grupos);

        return $this->seccion($titulo, ['Periodo', 'Registros', 'Importe total'], array_map(
            fn ($grupo) => [$grupo['periodo'], $grupo['registros'], $grupo['importe']],
            array_values($grupos),
        ));
    }

    private function seccion(string $titulo, array $columnas, array $filas): array
    {
        return [
            'titulo' => $titulo,
            'columnas' => $columnas,
            'filas' => $filas,
        ];
    }

    private function indicador(string $etiqueta, int|float $valor, bool $esMoneda = false): array
    {
        return [
            'etiqueta' => $etiqueta,
            'valor' => $esMoneda
                ? '$'.number_format($valor, 2)
                : (is_int($valor) ? number_format($valor) : number_format($valor, 2)),
        ];
    }

    private function filtrarFechas(Builder $consulta, string $columna, ?string $fechaInicio, ?string $fechaFin): void
    {
        if ($fechaInicio !== null && $fechaFin !== null) {
            $consulta->whereBetween($columna, [$fechaInicio, $fechaFin]);
        }
    }

    private function nombreAgrupacion(string $agrupacion): string
    {
        return match ($agrupacion) {
            'semana' => 'semana',
            'mes' => 'mes',
            default => 'día',
        };
    }

    private function nombreCategoria(string $categoria): string
    {
        return match ($categoria) {
            'servicio_luz' => 'Servicio de luz',
            'servicio_agua' => 'Servicio de agua',
            'sueldo' => 'Sueldo',
            'otros_gastos' => 'Otros gastos',
            default => $categoria ?: 'Sin categoría',
        };
    }
}
