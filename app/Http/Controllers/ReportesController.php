<?php

namespace App\Http\Controllers;

use App\Services\ReportesService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesController extends Controller
{
    private const REPORTES = [
        'ventas' => 'Ventas',
        'inventario' => 'Inventario',
        'compras' => 'Compras',
        'egresos' => 'Egresos',
        'clientes' => 'Clientes',
        'general' => 'Reporte general',
    ];

    private const PERIODOS = [
        'hoy' => 'Hoy',
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'mes_anterior' => 'Mes anterior',
        'anio' => 'Este año',
        'todo' => 'Todo el historial',
    ];

    private const AGRUPACIONES = [
        'dia' => 'Por día',
        'semana' => 'Por semana',
        'mes' => 'Por mes',
    ];

    public function index(Request $request, ReportesService $reportesService): View
    {
        $this->autorizarAcceso();
        $filters = $this->validarFiltros($request);
        $this->autorizarReporte($filters['tipo']);
        [$fechaInicio, $fechaFin] = $this->rangoFechas($filters['periodo']);
        $usuario = Auth::user();

        $report = $reportesService->generar(
            (int) $usuario->id_tienda,
            $filters['tipo'],
            $fechaInicio,
            $fechaFin,
            $filters['agrupacion'],
            $usuario->rol !== 'empleado',
            $usuario->rol === 'superadmin',
        );
        $report['periodo'] = $this->etiquetaPeriodo($filters['periodo'], $fechaInicio, $fechaFin);
        $report['agrupacion'] = self::AGRUPACIONES[$filters['agrupacion']];

        return view('panel.reportes', [
            'report' => $report,
            'filters' => $filters,
            'reportTypes' => $this->reportesPermitidos(),
            'periodos' => self::PERIODOS,
            'agrupaciones' => self::AGRUPACIONES,
        ]);
    }

    public function exportar(Request $request, ReportesService $reportesService): StreamedResponse|Response
    {
        $this->autorizarAcceso();
        $filters = $this->validarFiltros($request, exportar: true);
        $this->autorizarReporte($filters['tipo']);
        [$fechaInicio, $fechaFin] = $this->rangoFechas($filters['periodo']);
        $usuario = Auth::user();
        $report = $reportesService->generar(
            (int) $usuario->id_tienda,
            $filters['tipo'],
            $fechaInicio,
            $fechaFin,
            $filters['agrupacion'],
            $usuario->rol !== 'empleado',
            $usuario->rol === 'superadmin',
        );
        $report['periodo'] = $this->etiquetaPeriodo($filters['periodo'], $fechaInicio, $fechaFin);
        $filename = Str::slug($report['titulo']).'-'.now()->format('Ymd');

        if ($filters['formato'] === 'pdf') {
            return Pdf::loadView('panel.reportes-pdf', compact('report'))
                ->setPaper('a4', 'landscape')
                ->download($filename.'.pdf');
        }

        return $this->descargarExcel($report, $filename);
    }

    private function validarFiltros(Request $request, bool $exportar = false): array
    {
        $reglas = [
            'tipo' => ['sometimes', 'in:ventas,inventario,compras,egresos,clientes,general'],
            'periodo' => ['sometimes', 'in:hoy,semana,mes,mes_anterior,anio,todo'],
            'agrupacion' => ['sometimes', 'in:dia,semana,mes'],
        ];
        if ($exportar) {
            $reglas['formato'] = ['required', 'in:pdf,xlsx'];
        }

        $filtros = $request->validate($reglas);

        return [
            'tipo' => $filtros['tipo'] ?? 'ventas',
            'periodo' => $filtros['periodo'] ?? 'mes',
            'agrupacion' => $filtros['agrupacion'] ?? 'dia',
            'formato' => $filtros['formato'] ?? null,
        ];
    }

    private function autorizarReporte(string $tipo): void
    {
        $rol = Auth::user()->rol;
        abort_if($tipo === 'egresos' && $rol !== 'superadmin', 403);
    }

    private function autorizarAcceso(): void
    {
        abort_if(Auth::user()->rol === 'empleado', 403);
    }

    private function reportesPermitidos(): array
    {
        $rol = Auth::user()->rol;
        $reportes = self::REPORTES;
        if ($rol === 'empleado') {
            unset($reportes['compras']);
        }
        if ($rol !== 'superadmin') {
            unset($reportes['egresos']);
        }

        return $reportes;
    }

    private function rangoFechas(string $periodo): array
    {
        $hoy = now();

        return match ($periodo) {
            'hoy' => [$hoy->toDateString(), $hoy->toDateString()],
            'semana' => [$hoy->copy()->startOfWeek()->toDateString(), $hoy->copy()->endOfWeek()->toDateString()],
            'mes' => [$hoy->copy()->startOfMonth()->toDateString(), $hoy->copy()->endOfMonth()->toDateString()],
            'mes_anterior' => [
                $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $hoy->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'anio' => [$hoy->copy()->startOfYear()->toDateString(), $hoy->copy()->endOfYear()->toDateString()],
            default => [null, null],
        };
    }

    private function etiquetaPeriodo(string $periodo, ?string $fechaInicio, ?string $fechaFin): string
    {
        if ($periodo === 'todo') {
            return self::PERIODOS[$periodo];
        }

        return self::PERIODOS[$periodo].' ('.Carbon::parse($fechaInicio)->format('d/m/Y')
            .' — '.Carbon::parse($fechaFin)->format('d/m/Y').')';
    }

    private function descargarExcel(array $report, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $writer = new Xlsx($spreadsheet);
        $sections = $report['secciones'];

        foreach ($sections as $index => $section) {
            $sheet = $index === 0 ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $sheet->setTitle($this->nombreHoja($section['titulo'], $index));
            $sheet->setCellValue('A1', $report['titulo']);
            $sheet->setCellValue('A2', 'Periodo: '.$report['periodo']);
            $row = 4;

            if ($index === 0) {
                $sheet->setCellValue('A'.$row, 'Resumen');
                $sheet->getStyle('A'.$row)->getFont()->setBold(true);
                $row++;
                foreach ($report['resumen'] as $item) {
                    $this->escribirFila($sheet, $row++, [$item['etiqueta'], $item['valor']]);
                }
                $row++;
            }

            $sheet->setCellValue('A'.$row, $section['titulo']);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true);
            $row++;
            $this->escribirFila($sheet, $row, $section['columnas']);
            $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex(count($section['columnas'])).$row)
                ->getFont()->setBold(true);
            $row++;

            if ($section['filas'] === []) {
                $this->escribirFila($sheet, $row, ['Sin registros para el periodo.']);
            } else {
                foreach ($section['filas'] as $values) {
                    $this->escribirFila($sheet, $row++, $values);
                }
            }
        }

        return response()->streamDownload(
            static function () use ($writer, $spreadsheet): void {
                try {
                    $writer->save('php://output');
                } finally {
                    $spreadsheet->disconnectWorksheets();
                }
            },
            $filename.'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function escribirFila(Worksheet $sheet, int $fila, array $valores): void
    {
        foreach (array_values($valores) as $index => $valor) {
            $celda = Coordinate::stringFromColumnIndex($index + 1).$fila;
            if (is_int($valor) || is_float($valor)) {
                $sheet->setCellValue($celda, $valor);
            } else {
                $sheet->setCellValueExplicit($celda, (string) ($valor ?? ''), DataType::TYPE_STRING);
            }
        }
    }

    private function nombreHoja(string $titulo, int $index): string
    {
        $titulo = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', $titulo) ?? 'Reporte';
        $titulo = mb_substr(trim($titulo), 0, 27);

        return $titulo.' '.($index + 1);
    }
}
