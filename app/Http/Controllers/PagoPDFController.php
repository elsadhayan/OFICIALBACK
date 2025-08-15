<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Alumno;
use App\Models\InscripcionReinscripcion;
use App\Models\Pago;
use App\Models\Mensualidad;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PagoPDFController extends Controller
{
    /**
     * Genera PDF para Inscripción/Reinscripción.
     * - Detecta periodo (con regla 2025 = Sep–Dic).
     * - Reutiliza 1 pago por cuatrimestre (alumno+tipo) según fecha_emision dentro del periodo.
     * - Si no existe, crea uno nuevo y fuerza fecha_emision dentro del periodo.
     */
    public function generarOrdenPago($alumno_id)
    {
        $usuario_id = Auth::id();

        // 1) Validar pertenencia
        $alumno = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $usuario_id))
            ->where('id', $alumno_id)
            ->firstOrFail();

        // Tutor (nombre completo)
        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        // 2) Periodo actual (o ?fecha=YYYY-MM)
        $periodo = $this->periodoActual(request('fecha')); // ej. ?fecha=2026-02
        $inicio  = $periodo['inicio']->toDateString();
        $fin     = $periodo['fin']->toDateString();

        // 3) IR del PERIODO; si no hay, cae al más reciente
        $inscripcion = InscripcionReinscripcion::with('taller')
            ->where('alumno_id', $alumno->id)
            ->whereBetween('fecha_inscripcion', [$inicio, $fin])
            ->orderByDesc('fecha_inscripcion')
            ->first();

        if (!$inscripcion) {
            $inscripcion = InscripcionReinscripcion::with('taller')
                ->where('alumno_id', $alumno->id)
                ->orderByDesc('fecha_inscripcion')
                ->orderByDesc('id')
                ->firstOrFail();
        }

        // 4) Tipo normalizado
        $raw  = (string) ($inscripcion->tipo_pago ?? '');
        $tipo = Str::of($raw)
            ->lower()->squish()
            ->replace(['á','é','í','ó','ú','Á','É','Í','Ó','Ú'], ['a','e','i','o','u','a','e','i','o','u'])
            ->value();
        $tipo = ($tipo === 'reinscripcion') ? 'reinscripcion' : 'inscripcion';

        $titulo   = ($tipo === 'reinscripcion') ? 'Formato de pago de reinscripción' : 'Formato de pago de inscripción';
        $concepto = ($tipo === 'reinscripcion') ? 'Reinscripción' : 'Inscripción';

        // 5) UNO POR CUATRIMESTRE (reutiliza si existe dentro del periodo)
        $pago = Pago::where('alumno_id', $alumno->id)
            ->where('tipo_pago', $tipo)
            ->whereBetween('fecha_emision', [$inicio, $fin])
            ->latest('fecha_emision')
            ->first();

        if (!$pago) {
            // Forzar fecha_emision dentro del periodo si hoy cae fuera (ej. Agosto 2025)
            $ahora        = Carbon::now();
            $fechaEmision = ($ahora->lt($periodo['inicio']) || $ahora->gt($periodo['fin']))
                ? $periodo['inicio']->copy()
                : $ahora->copy();

            $pago = Pago::create([
                'alumno_id'         => $alumno->id,
                'tipo_pago'         => $tipo,
                'folio'             => ($tipo === 'reinscripcion' ? 'REINS-' : 'INS-') . strtoupper(uniqid()),
                'monto'             => 100.00,
                'fecha_emision'     => $fechaEmision,
                'fecha_vencimiento' => $fechaEmision->copy()->addDays(30),
                'estado'            => 'pendiente',
            ]);
        }

        // 6) Descripción = nombre del taller
        $descripcion = optional($inscripcion->taller)->nombre_taller ?? 'Sin taller asignado';

        // 7) PDF
        $pdf = Pdf::loadView('pdf.orden_pago', [
            'alumno'       => $alumno,
            'tutor_nombre' => $tutor_nombre,
            'pago'         => $pago,
            'descripcion'  => $descripcion,
            'titulo'       => $titulo,
            'concepto'     => $concepto,
            'periodo'      => $periodo['label'],
        ]);

        return $pdf->download(($tipo === 'reinscripcion' ? 'orden_pago_reinscripcion_' : 'orden_pago_inscripcion_') . $pago->folio . '.pdf');
    }

    /**
     * Genera PDF para Mensualidad (bajo demanda por mes).
     */
    public function generarMensualidadPDF($mensualidad_id)
    {
        $usuario_id = Auth::id();

        // 1) Cargar mensualidad + alumno + tutor
        $mensualidad = Mensualidad::with(['alumno.tutor'])->findOrFail($mensualidad_id);
        $alumno = $mensualidad->alumno;

        if (!$alumno || !$alumno->tutor) {
            abort(422, 'El alumno no tiene tutor asociado.');
        }
        if ((int)$alumno->tutor->usuario_id !== (int)$usuario_id) {
            abort(403, 'El alumno no pertenece al usuario autenticado.');
        }

        // 2) Taller del último IR
        $insc = InscripcionReinscripcion::with('taller')
            ->where('alumno_id', $alumno->id)
            ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
            ->orderByDesc('id')
            ->first();

        $tallerNombre = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller';

        // 3) Pago (monto fijo). Reutiliza si ya existe en la mensualidad.
        $monto = 50.00; // fijo para mensualidad

        if ($mensualidad->pago_id) {
            $pago = Pago::findOrFail($mensualidad->pago_id);
        } else {
            $pago = Pago::create([
                'alumno_id'         => $alumno->id,
                'tipo_pago'         => 'mensualidad',
                'folio'             => 'MN-' . strtoupper(uniqid()),
                'monto'             => $monto,
                'fecha_emision'     => now(),
                'fecha_vencimiento' => now()->addDays(30),
                'estado'            => 'pendiente',
            ]);
            $mensualidad->pago_id = $pago->id;
            $mensualidad->save();
        }

        // 4) Datos para la vista
        $titulo      = 'Formato de pago de mensualidad';
        $concepto    = 'Mensualidad';
        $mes         = $mensualidad->mes; // texto como lo guardas
        $descripcion = 'Mensualidad ' . ($mes ? "de $mes" : '') . ' - ' . $tallerNombre;

        // Tutor (nombre completo)
        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        // 5) Generar PDF reutilizando la misma vista
        $pdf = Pdf::loadView('pdf.orden_pago', [
            'alumno'       => $alumno,
            'pago'         => $pago,
            'descripcion'  => $descripcion,
            'titulo'       => $titulo,
            'concepto'     => $concepto,
            'tutor_nombre' => $tutor_nombre,
        ]);

        return $pdf->download('orden_pago_mensualidad_' . $pago->folio . '.pdf');
    }

    /**
     * Mis pagos (para el tutor logeado).
     * Enriquecido con alumno_nombre, descripción y pdf_url correcto por tipo.
     */
    public function misPagos()
    {
        $userId = Auth::id();

        // 1) IDs de alumnos del usuario (vía tutor)
        $alumnoIds = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $userId))
            ->pluck('id');

        // 2) Pagos con su alumno
        $pagos = Pago::with('alumno')
            ->whereIn('alumno_id', $alumnoIds)
            ->orderByDesc('created_at')
            ->get();

        // 3) Enriquecer para el front
        foreach ($pagos as $pago) {
            // Nombre del alumno
            $a = $pago->alumno;
            $pago->alumno_nombre = trim(($a->nombres ?? '') . ' ' . ($a->apellido_paterno ?? '') . ' ' . ($a->apellido_materno ?? ''));

            // Taller del último IR del alumno
            $ir = InscripcionReinscripcion::with('taller')
                ->where('alumno_id', $pago->alumno_id)
                ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
                ->orderByDesc('id')
                ->first();

            $taller = optional(optional($ir)->taller)->nombre_taller;

            if ($pago->tipo_pago === 'mensualidad') {
                // Mensualidad: obtener mes y URL específica
                $mens = Mensualidad::where('pago_id', $pago->id)->first();
                $mes  = $mens->mes ?? null;

                $pago->descripcion = 'Mensualidad' . ($mes ? " de $mes" : '') . ($taller ? " - $taller" : '');
                $pago->pdf_url     = $mens ? url("/api/pagos/pdf/mensualidad/{$mens->id}") : null;
                $pago->concepto    = 'Mensualidad';
            } else {
                // Inscripción / Reinscripción
                $concepto = ucfirst($pago->tipo_pago); // "Inscripcion" / "Reinscripcion"
                if ($concepto === 'Inscripcion')  $concepto = 'Inscripción';
                if ($concepto === 'Reinscripcion') $concepto = 'Reinscripción';

                // Periodo según fecha_emision de este pago
                $yyyyMm       = substr((string)$pago->fecha_emision, 0, 7); // YYYY-MM
                $periodoLabel = $this->periodoActual($yyyyMm)['label'] ?? null;

                $pago->descripcion = $concepto
                    . ($taller ? " - $taller" : '')
                    . ($periodoLabel ? " ({$periodoLabel})" : '');

                // Descargar la ORDEN del mismo cuatrimestre del pago:
                $pago->pdf_url  = url("/api/pagos/pdf/{$pago->alumno_id}?fecha={$yyyyMm}");
                $pago->concepto = $concepto;
            }
        }

        return response()->json($pagos);
    }

    /**
     * Periodo con año y rango de fechas.
     * - 2025: SIEMPRE Septiembre–Diciembre 2025.
     * - Desde 2026: Ene–Abr, May–Ago, Sep–Dic.
     * - $fechaRef opcional (YYYY-MM o YYYY-MM-DD) para calcular a partir de esa fecha.
     */
    private function periodoActual(?string $fechaRef = null): array
    {
        $ref = $fechaRef ? Carbon::parse($fechaRef) : Carbon::now();
        $y   = (int) $ref->year;
        $m   = (int) $ref->month;

        // Regla especial 2025
        if ($y === 2025) {
            $inicio = Carbon::create(2025, 9, 1)->startOfDay();   // 1 Sep 2025
            $fin    = Carbon::create(2025, 12, 1)->endOfMonth();  // 31 Dic 2025
            $label  = "Septiembre–Diciembre 2025";
            return ['inicio' => $inicio, 'fin' => $fin, 'label' => $label];
        }

        // A partir de 2026: 3 cuatrimestres
        if ($m >= 1 && $m <= 4) {
            $inicio = Carbon::create($y, 1, 1)->startOfDay();
            $fin    = Carbon::create($y, 4, 1)->endOfMonth();
            $label  = "Enero–Abril $y";
        } elseif ($m >= 5 && $m <= 8) {
            $inicio = Carbon::create($y, 5, 1)->startOfDay();
            $fin    = Carbon::create($y, 8, 1)->endOfMonth();
            $label  = "Mayo–Agosto $y";
        } else { // 9–12
            $inicio = Carbon::create($y, 9, 1)->startOfDay();
            $fin    = Carbon::create($y, 12, 1)->endOfMonth();
            $label  = "Septiembre–Diciembre $y";
        }

        return ['inicio' => $inicio, 'fin' => $fin, 'label' => $label];
    }
  public function generarMensualidadPorAlumno($alumno_id)
{
    $usuario_id = \Illuminate\Support\Facades\Auth::id();

    // 1) Validar alumno del usuario
    $alumno = \App\Models\Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $usuario_id))
        ->where('id', $alumno_id)
        ->firstOrFail();

    // 2) Mes objetivo: ?mes=YYYY-MM ó mes actual
    $mesParam = request('mes'); // ej. 2025-09
    $ref = $mesParam ? \Carbon\Carbon::parse($mesParam . '-01') : \Carbon\Carbon::now();
    $yyyyMm   = $ref->format('Y-m');
    $mesLabel = ucfirst($ref->locale('es')->isoFormat('MMMM YYYY'));

    // 3) Taller del último IR (para descripción)
    $insc = \App\Models\InscripcionReinscripcion::with('taller')
        ->where('alumno_id', $alumno->id)
        ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
        ->orderByDesc('id')
        ->first();
    $tallerNombre = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller';

    $monto = 50.00; // mensualidad fija

    // 4) Transacción: crear primero el PAGO (si hace falta) y luego la MENSUALIDAD
    $resultado = DB::transaction(function () use ($alumno, $yyyyMm, $monto) {
        // ¿Ya existe mensualidad para ese alumno+mes?
        $mensualidad = \App\Models\Mensualidad::where('alumno_id', $alumno->id)
            ->where('mes', $yyyyMm)
            ->first();

        if ($mensualidad && $mensualidad->pago_id) {
            // Reutilizar pago existente
            $pago = \App\Models\Pago::findOrFail($mensualidad->pago_id);
            return [$mensualidad, $pago];
        }

        // Si NO existe mensualidad, o existe SIN pago_id: crear el PAGO primero
        $pago = \App\Models\Pago::create([
            'alumno_id'         => $alumno->id,
            'tipo_pago'         => 'mensualidad',
            'folio'             => 'MN-' . strtoupper(uniqid()),
            'monto'             => $monto,
            'fecha_emision'     => now(),
            'fecha_vencimiento' => now()->addDays(30),
            'estado'            => 'pendiente',
        ]);

        if ($mensualidad) {
            // Caso raro: mensualidad ya estaba pero sin pago_id (si tu columna es NOT NULL no debería pasar)
            $mensualidad->pago_id = $pago->id;
            $mensualidad->save();
        } else {
            // Crear mensualidad ya con pago_id para respetar NOT NULL
            $mensualidad = \App\Models\Mensualidad::create([
                'alumno_id' => $alumno->id,
                'mes'       => $yyyyMm,
                'pago_id'   => $pago->id, // <- clave: NO NULL
            ]);
        }

        return [$mensualidad, $pago];
    });

    [$mensualidad, $pago] = $resultado;

    // ?debug=1 -> devuelve JSON (útil para probar)
    if (request()->boolean('debug')) {
        return response()->json([
            'ok'          => true,
            'alumno_id'   => $alumno->id,
            'mes'         => $yyyyMm,
            'mensualidad' => $mensualidad,
            'pago'        => $pago,
        ]);
    }

    // 5) Datos PDF
    $titulo      = 'Formato de pago de mensualidad';
    $concepto    = 'Mensualidad';
    $descripcion = "Mensualidad de $mesLabel" . ($tallerNombre ? " - $tallerNombre" : '');

    // Tutor (nombre completo)
    $tutor = $alumno->tutor;
    $tutor_nombre = $tutor
        ? trim(implode(' ', array_filter([
            $tutor->nombres ?? null,
            $tutor->apellido_paterno ?? null,
            $tutor->apellido_materno ?? null,
        ])))
        : 'Sin tutor';

    // 6) PDF
    $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.orden_pago', [
        'alumno'       => $alumno,
        'pago'         => $pago,
        'descripcion'  => $descripcion,
        'titulo'       => $titulo,
        'concepto'     => $concepto,
        'tutor_nombre' => $tutor_nombre,
    ]);

    return $pdf->download('orden_pago_mensualidad_' . $pago->folio . '.pdf');
}



}
