<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('tiendas', function (Blueprint $table) {
            $table->increments('id_tienda');
            $table->string('nombre');
        });
        Schema::create('usuarios', function (Blueprint $table) {
            $table->increments('id_usuario');
            $table->string('nombre');
            $table->string('correo');
            $table->string('contrasena');
            $table->string('rol');
            $table->unsignedInteger('id_tienda');
            $table->boolean('activo')->default(true);
        });
        Schema::create('clientes', function (Blueprint $table) {
            $table->increments('id_cliente');
            $table->unsignedInteger('id_tienda');
            $table->string('nombre');
            $table->string('telefono')->nullable();
            $table->string('correo')->nullable();
            $table->string('tipo_cliente')->nullable();
            $table->date('creado_en')->nullable();
            $table->boolean('activo')->default(true);
        });
        Schema::create('ventas', function (Blueprint $table) {
            $table->increments('id_venta');
            $table->string('folio');
            $table->unsignedInteger('id_usuario');
            $table->unsignedInteger('id_cliente')->nullable();
            $table->unsignedInteger('id_tienda');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('descuento', 5, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('notas')->nullable();
            $table->date('fecha');
        });
        Schema::create('catalogo_productos', function (Blueprint $table) {
            $table->increments('id_catalogo');
            $table->string('nombre');
        });
        Schema::create('unidades', function (Blueprint $table) {
            $table->increments('id_unidad');
            $table->string('codigo');
        });
        Schema::create('productos', function (Blueprint $table) {
            $table->increments('id_producto');
            $table->unsignedInteger('id_catalogo');
            $table->unsignedInteger('id_unidad')->nullable();
            $table->unsignedInteger('id_tienda');
            $table->string('presentacion')->nullable();
            $table->decimal('stock_actual', 10, 2)->default(0);
            $table->decimal('stock_minimo', 10, 2)->default(0);
            $table->decimal('precio_venta', 10, 2)->nullable();
            $table->boolean('activo')->default(true);
        });
        Schema::create('proveedores', function (Blueprint $table) {
            $table->increments('id_proveedor');
            $table->string('nombre');
        });
        Schema::create('compras', function (Blueprint $table) {
            $table->increments('id_compra');
            $table->string('folio')->nullable();
            $table->unsignedInteger('id_proveedor')->nullable();
            $table->unsignedInteger('id_tienda');
            $table->decimal('total', 12, 2)->default(0);
            $table->date('fecha');
        });
        Schema::create('gastos', function (Blueprint $table) {
            $table->increments('id_gastos');
            $table->string('concepto');
            $table->string('categoria')->nullable();
            $table->decimal('monto', 12, 2);
            $table->unsignedInteger('id_tienda');
            $table->date('fecha');
        });

        DB::table('tiendas')->insert([
            ['id_tienda' => 1, 'nombre' => 'Sucursal principal'],
            ['id_tienda' => 2, 'nombre' => 'Otra sucursal'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('gastos');
        Schema::dropIfExists('compras');
        Schema::dropIfExists('proveedores');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('unidades');
        Schema::dropIfExists('catalogo_productos');
        Schema::dropIfExists('ventas');
        Schema::dropIfExists('clientes');
        Schema::dropIfExists('usuarios');
        Schema::dropIfExists('tiendas');

        parent::tearDown();
    }

    public function test_sales_report_applies_period_store_and_cancellation_filters(): void
    {
        $usuario = $this->crearUsuario('superadmin');
        $this->crearVenta('V-VALIDA', 1, now()->subDays(2)->toDateString(), 100);
        $this->crearVenta('V-CANCELADA', 1, now()->subDays(2)->toDateString(), 900, 'CANCELADA: prueba');
        $this->crearVenta('V-ANTIGUA', 1, now()->subMonths(2)->toDateString(), 800);
        $this->crearVenta('V-OTRA-SUCURSAL', 2, now()->subDays(2)->toDateString(), 700);

        $this->actingAs($usuario)
            ->get(route('reportes', ['tipo' => 'ventas', 'periodo' => 'mes', 'agrupacion' => 'semana']))
            ->assertOk()
            ->assertSee('V-VALIDA')
            ->assertDontSee('V-CANCELADA')
            ->assertDontSee('V-ANTIGUA')
            ->assertDontSee('V-OTRA-SUCURSAL')
            ->assertSee('Reporte general')
            ->assertDontSee('Comparativo')
            ->assertSee('Esta semana');
    }

    public function test_general_report_contains_sales_inventory_purchases_expenses_and_clients(): void
    {
        $usuario = $this->crearUsuario('superadmin');
        DB::table('clientes')->insert([
            'id_cliente' => 1,
            'id_tienda' => 1,
            'nombre' => 'Cliente general',
            'creado_en' => now()->toDateString(),
            'activo' => true,
        ]);
        DB::table('ventas')->insert([
            'folio' => 'V-GENERAL',
            'id_usuario' => $usuario->id_usuario,
            'id_cliente' => 1,
            'id_tienda' => 1,
            'subtotal' => 500,
            'descuento' => 0,
            'total' => 500,
            'fecha' => now()->toDateString(),
        ]);
        DB::table('catalogo_productos')->insert(['id_catalogo' => 1, 'nombre' => 'Producto general']);
        DB::table('unidades')->insert(['id_unidad' => 1, 'codigo' => 'pza']);
        DB::table('productos')->insert([
            'id_catalogo' => 1,
            'id_unidad' => 1,
            'id_tienda' => 1,
            'stock_actual' => 4,
            'stock_minimo' => 2,
            'precio_venta' => 20,
            'activo' => true,
        ]);
        DB::table('proveedores')->insert(['id_proveedor' => 1, 'nombre' => 'Proveedor general']);
        DB::table('compras')->insert([
            'folio' => 'C-GENERAL',
            'id_proveedor' => 1,
            'id_tienda' => 1,
            'total' => 120,
            'fecha' => now()->toDateString(),
        ]);
        DB::table('gastos')->insert([
            'concepto' => 'Renta general',
            'categoria' => 'otros_gastos',
            'monto' => 80,
            'id_tienda' => 1,
            'fecha' => now()->toDateString(),
        ]);

        $this->actingAs($usuario)
            ->get(route('reportes', ['tipo' => 'general', 'periodo' => 'mes']))
            ->assertOk()
            ->assertSee('Reporte general')
            ->assertSee('Producto general')
            ->assertSee('Proveedor general')
            ->assertSee('Renta general')
            ->assertSee('Cliente general')
            ->assertSee('Ventas totales');
    }

    public function test_pdf_and_excel_buttons_download_real_report_files(): void
    {
        $usuario = $this->crearUsuario('superadmin');
        $this->crearVenta('V-EXPORTAR', 1, now()->toDateString(), 100);

        $pdf = $this->actingAs($usuario)
            ->get(route('reportes.exportar', [
                'tipo' => 'ventas',
                'periodo' => 'mes',
                'agrupacion' => 'dia',
                'formato' => 'pdf',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertDownload();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $response = $this->actingAs($usuario)
            ->get(route('reportes.exportar', [
                'tipo' => 'ventas',
                'periodo' => 'mes',
                'agrupacion' => 'dia',
                'formato' => 'xlsx',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertDownload();

        $content = $response->streamedContent();
        $this->assertStringStartsWith('PK', $content);
        $path = tempnam(sys_get_temp_dir(), 'reportes-xlsx-');
        $this->assertNotFalse($path);
        file_put_contents($path, $content);

        try {
            $archive = new \ZipArchive;
            $this->assertSame(true, $archive->open($path));
            $this->assertNotFalse($archive->getFromName('xl/workbook.xml'));
            $archive->close();
        } finally {
            unlink($path);
        }
    }

    public function test_employees_cannot_view_reports_or_use_report_exports(): void
    {
        $usuario = $this->crearUsuario('empleado');

        $this->actingAs($usuario)
            ->get(route('clientes'))
            ->assertOk()
            ->assertDontSee('Reportes');
        $this->actingAs($usuario)
            ->get(route('reportes'))
            ->assertForbidden();
        $this->actingAs($usuario)
            ->get(route('reportes.exportar', ['formato' => 'pdf']))
            ->assertForbidden();
        $this->actingAs($usuario)
            ->get(route('reportes', ['tipo' => 'compras']))
            ->assertForbidden();
        $this->actingAs($usuario)
            ->get(route('reportes', ['tipo' => 'egresos']))
            ->assertForbidden();
    }

    private function crearUsuario(string $rol): Usuario
    {
        return Usuario::query()->create([
            'nombre' => 'Usuario de reportes',
            'correo' => uniqid('reportes-', true).'@example.test',
            'contrasena' => 'hash',
            'rol' => $rol,
            'id_tienda' => 1,
            'activo' => true,
        ]);
    }

    private function crearVenta(string $folio, int $storeId, string $fecha, float $total, ?string $notas = null): void
    {
        DB::table('ventas')->insert([
            'folio' => $folio,
            'id_usuario' => 1,
            'id_tienda' => $storeId,
            'subtotal' => $total,
            'descuento' => 0,
            'total' => $total,
            'notas' => $notas,
            'fecha' => $fecha,
        ]);
    }
}
