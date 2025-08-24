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
     * Mis pagos (lista para la tabla del front)
     * - Normaliza fecha_emision (si quedó futura usa created_at)
     * - La descarga SIEMPRE va a /api/pagos/descargar/{pago_id}
     */
    public function misPagos()
    {
        $userId = Auth::id();

        $alumnoIds = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $userId))
            ->pluck('id');

        $pagos = Pago::with('alumno')
            ->whereIn('alumno_id', $alumnoIds)
            ->orderByDesc('created_at')
            ->get();

        $ahoraMx = now('America/Mexico_City');

        foreach ($pagos as $pago) {
            // Nombre de alumno
            $a = $pago->alumno;
            $pago->alumno_nombre = trim(($a->nombres ?? '') . ' ' . ($a->apellido_paterno ?? '') . ' ' . ($a->apellido_materno ?? ''));

            // Taller del último IR (para descripción)
            $ir = InscripcionReinscripcion::with('taller')
                ->where('alumno_id', $pago->alumno_id)
                ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
                ->orderByDesc('id')
                ->first();
            $taller = optional(optional($ir)->taller)->nombre_taller;

            // Normalización de fecha_emision para la VISTA
            $emision  = $pago->fecha_emision ? Carbon::parse((string)$pago->fecha_emision, 'America/Mexico_City') : null;
            $creacion = $pago->created_at   ? Carbon::parse((string)$pago->created_at, 'America/Mexico_City')   : null;

            if ($emision && $emision->gt($ahoraMx)) {
                $pago->fecha_emision = $creacion ? $creacion->toDateString() : $ahoraMx->toDateString();
            } elseif ($emision) {
                $pago->fecha_emision = $emision->toDateString();
            } elseif ($creacion) {
                $pago->fecha_emision = $creacion->toDateString();
            } else {
                $pago->fecha_emision = $ahoraMx->toDateString();
            }

            if ($pago->tipo_pago === 'mensualidad') {
                $mens = Mensualidad::where('pago_id', $pago->id)->first();
                $mes  = $mens->mes ?? null;

                $pago->descripcion = 'Mensualidad' . ($mes ? " de $mes" : '') . ($taller ? " - $taller" : '');
                $pago->pdf_url     = url("/api/pagos/descargar/{$pago->id}"); // descarga directa
                $pago->concepto    = 'Mensualidad';
            } else {
                $concepto = ucfirst($pago->tipo_pago);
                if ($concepto === 'Inscripcion')  $concepto = 'Inscripción';
                if ($concepto === 'Reinscripcion') $concepto = 'Reinscripción';

                $yyyyMm       = substr((string)$pago->fecha_emision, 0, 7);
                $periodoLabel = $this->periodoActual($yyyyMm)['label'] ?? null;

                $pago->descripcion = $concepto
                    . ($taller ? " - $taller" : '')
                    . ($periodoLabel ? " ({$periodoLabel})" : '');

                $pago->pdf_url  = url("/api/pagos/descargar/{$pago->id}"); // descarga directa
                $pago->concepto = $concepto;
            }
        }

        return response()->json($pagos);
    }

    /**
     * Genera/recupera ORDEN de Inscripción/Reinscripción para un alumno en el cuatrimestre indicado.
     * - Reutiliza por periodo_key; si falta, migra usando rango por fecha_emision.
     * - Solo crea si de verdad no existe.
     * - Devuelve PDF.
     */
    public function generarOrdenPago($alumno_id)
    {
        $usuario_id = Auth::id();

        // 1) Validar pertenencia
        $alumno = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $usuario_id))
            ->where('id', $alumno_id)
            ->firstOrFail();

        // Tutor (nombre)
        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        // 2) Periodo objetivo (por ?fecha=YYYY-MM o actual)
        $periodo    = $this->periodoActual(request('fecha'));
        $periodoKey = $this->periodoKey($periodo);
        $inicio     = $periodo['inicio']->toDateString();
        $fin        = $periodo['fin']->toDateString();

        // 3) IR dentro del PERIODO; si no hay, el más reciente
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
        $tipo = Str::of($raw)->lower()->squish()
            ->replace(['á','é','í','ó','ú','Á','É','Í','Ó','Ú'], ['a','e','i','o','u','a','e','i','o','u'])
            ->value();
        $tipo = ($tipo === 'reinscripcion') ? 'reinscripcion' : 'inscripcion';

        $titulo   = ($tipo === 'reinscripcion') ? 'Formato de pago de reinscripción' : 'Formato de pago de inscripción';
        $concepto = ($tipo === 'reinscripcion') ? 'Reinscripción' : 'Inscripción';

        // 5) Reutilizar por periodo_key
        $pago = Pago::where('alumno_id', $alumno->id)
            ->where('tipo_pago', $tipo)
            ->where('periodo_key', $periodoKey)
            ->latest('id')
            ->first();

        // Migración silenciosa por rango de fecha_emision
        if (!$pago) {
            $pago = Pago::where('alumno_id', $alumno->id)
                ->where('tipo_pago', $tipo)
                ->whereBetween('fecha_emision', [$inicio, $fin])
                ->latest('id')
                ->first();

            if ($pago && empty($pago->periodo_key)) {
                $pago->periodo_key = $periodoKey;
                $pago->save();
            }
        }

        // Crear si no existe
        if (!$pago) {
            $ahoraMx = now('America/Mexico_City');
            $pago = Pago::create([
                'alumno_id'         => $alumno->id,
                'tipo_pago'         => $tipo,
                'folio'             => ($tipo === 'reinscripcion' ? 'REINS-' : 'INS-') . strtoupper(uniqid()),
                'monto'             => 100.00,
                'fecha_emision'     => $ahoraMx,
                'fecha_vencimiento' => $ahoraMx->copy()->addDays(30),
                'estado'            => 'pendiente',
                'periodo_key'       => $periodoKey,
            ]);
        }

        // 6) Descripción del taller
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
     * Genera PDF de Mensualidad para un registro ya creado (por id).
     */
    public function generarMensualidadPDF($mensualidad_id)
    {
        $usuario_id = Auth::id();

        $mensualidad = Mensualidad::with(['alumno.tutor'])->findOrFail($mensualidad_id);
        $alumno = $mensualidad->alumno;

        if (!$alumno || !$alumno->tutor) abort(422, 'El alumno no tiene tutor asociado.');
        if ((int)$alumno->tutor->usuario_id !== (int)$usuario_id) abort(403, 'El alumno no pertenece al usuario autenticado.');

        // Taller del último IR
        $insc = InscripcionReinscripcion::with('taller')
            ->where('alumno_id', $alumno->id)
            ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
            ->orderByDesc('id')
            ->first();

        $tallerNombre = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller';

        // Pago
        $monto = 50.00;
        if ($mensualidad->pago_id) {
            $pago = Pago::findOrFail($mensualidad->pago_id);
        } else {
            $ahoraMx = now('America/Mexico_City');
            $pago = Pago::create([
                'alumno_id'         => $alumno->id,
                'tipo_pago'         => 'mensualidad',
                'folio'             => 'MN-' . strtoupper(uniqid()),
                'monto'             => $monto,
                'fecha_emision'     => $ahoraMx,
                'fecha_vencimiento' => $ahoraMx->copy()->addDays(30),
                'estado'            => 'pendiente',
            ]);
            $mensualidad->pago_id = $pago->id;
            $mensualidad->save();
        }

        $mes         = $mensualidad->mes;
        $descripcion = 'Mensualidad ' . ($mes ? "de $mes" : '') . ' - ' . $tallerNombre;

        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        $pdf = Pdf::loadView('pdf.orden_pago', [
            'alumno'       => $alumno,
            'pago'         => $pago,
            'descripcion'  => $descripcion,
            'titulo'       => 'Formato de pago de mensualidad',
            'concepto'     => 'Mensualidad',
            'tutor_nombre' => $tutor_nombre,
        ]);

        return $pdf->download('orden_pago_mensualidad_' . $pago->folio . '.pdf');
    }

    /**
     * Generar/Reutilizar Mensualidad por alumno y mes (?mes=YYYY-MM)
     * - Úsala desde el botón "Generar orden de pago mensual".
     */
    public function generarMensualidadPorAlumno($alumno_id)
    {
        $usuario_id = Auth::id();

        // 1) Validar alumno del usuario
        $alumno = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $usuario_id))
            ->where('id', $alumno_id)
            ->firstOrFail();

        // 2) Mes objetivo
        $mesParam = request('mes'); // ej. 2025-09
        $ref      = $mesParam ? Carbon::parse($mesParam . '-01', 'America/Mexico_City') : now('America/Mexico_City');
        $yyyyMm   = $ref->format('Y-m');
        $mesLabel = ucfirst($ref->locale('es')->isoFormat('MMMM YYYY'));

        // 3) Taller del último IR (para descripción)
        $insc = InscripcionReinscripcion::with('taller')
            ->where('alumno_id', $alumno->id)
            ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
            ->orderByDesc('id')
            ->first();
        $tallerNombre = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller';

        // 4) Transacción: crear/reutilizar
        [$mensualidad, $pago] = DB::transaction(function () use ($alumno, $yyyyMm) {
            $mensualidad = Mensualidad::where('alumno_id', $alumno->id)
                ->where('mes', $yyyyMm)
                ->first();

            if ($mensualidad && $mensualidad->pago_id) {
                $pago = Pago::findOrFail($mensualidad->pago_id);
                return [$mensualidad, $pago];
            }

            $ahoraMx = now('America/Mexico_City');

            $pago = Pago::create([
                'alumno_id'         => $alumno->id,
                'tipo_pago'         => 'mensualidad',
                'folio'             => 'MN-' . strtoupper(uniqid()),
                'monto'             => 50.00,
                'fecha_emision'     => $ahoraMx,
                'fecha_vencimiento' => $ahoraMx->copy()->addDays(30),
                'estado'            => 'pendiente',
            ]);

            if ($mensualidad) {
                $mensualidad->pago_id = $pago->id;
                $mensualidad->save();
            } else {
                $mensualidad = Mensualidad::create([
                    'alumno_id' => $alumno->id,
                    'mes'       => $yyyyMm,
                    'pago_id'   => $pago->id,
                ]);
            }

            return [$mensualidad, $pago];
        });

        // 5) PDF
        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        $pdf = Pdf::loadView('pdf.orden_pago', [
            'alumno'       => $alumno,
            'pago'         => $pago,
            'descripcion'  => "Mensualidad de $mesLabel" . ($tallerNombre ? " - $tallerNombre" : ''),
            'titulo'       => 'Formato de pago de mensualidad',
            'concepto'     => 'Mensualidad',
            'tutor_nombre' => $tutor_nombre,
        ]);

        return $pdf->download('orden_pago_mensualidad_' . $pago->folio . '.pdf');
    }

    /**
     * Descargar SIEMPRE por pago_id (no crea ni modifica nada)
     */
    public function descargarPorPago($pago_id)
    {
        $userId = Auth::id();

        $pago   = Pago::with('alumno.tutor')->findOrFail($pago_id);
        $alumno = $pago->alumno;

        if (!$alumno || !$alumno->tutor || (int)$alumno->tutor->usuario_id !== (int)$userId) {
            abort(403, 'No autorizado.');
        }

        // Tutor
        $tutor = $alumno->tutor;
        $tutor_nombre = $tutor
            ? trim(implode(' ', array_filter([
                $tutor->nombres ?? null,
                $tutor->apellido_paterno ?? null,
                $tutor->apellido_materno ?? null,
            ])))
            : 'Sin tutor';

        if ($pago->tipo_pago === 'mensualidad') {
            $mens = Mensualidad::where('pago_id', $pago->id)->first();
            $mes  = $mens->mes ?? null;

            $insc = InscripcionReinscripcion::with('taller')
                ->where('alumno_id', $alumno->id)
                ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
                ->orderByDesc('id')
                ->first();
            $tallerNombre = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller';

            $titulo      = 'Formato de pago de mensualidad';
            $concepto    = 'Mensualidad';
            $descripcion = 'Mensualidad ' . ($mes ? "de $mes" : '') . ($tallerNombre ? " - $tallerNombre" : '');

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

        // Inscripción/Reinscripción
        $titulo   = ($pago->tipo_pago === 'reinscripcion') ? 'Formato de pago de reinscripción' : 'Formato de pago de inscripción';
        $concepto = ($pago->tipo_pago === 'reinscripcion') ? 'Reinscripción' : 'Inscripción';

        $label = $this->periodoLabelFromKey($pago->periodo_key);
        if (!$label && $pago->fecha_emision) {
            $yyyyMm = substr((string)$pago->fecha_emision, 0, 7);
            $label  = $this->periodoActual($yyyyMm)['label'] ?? null;
        }

        $insc = InscripcionReinscripcion::with('taller')
            ->where('alumno_id', $alumno->id)
            ->orderByRaw("COALESCE(fecha_inscripcion, '1970-01-01'::date) DESC")
            ->orderByDesc('id')
            ->first();
        $descripcion = optional(optional($insc)->taller)->nombre_taller ?? 'Sin taller asignado';

        $pdf = Pdf::loadView('pdf.orden_pago', [
            'alumno'       => $alumno,
            'tutor_nombre' => $tutor_nombre,
            'pago'         => $pago,
            'descripcion'  => $descripcion,
            'titulo'       => $titulo,
            'concepto'     => $concepto,
            'periodo'      => $label,
        ]);

        return $pdf->download(
            ($pago->tipo_pago === 'reinscripcion' ? 'orden_pago_reinscripcion_' : 'orden_pago_inscripcion_') . $pago->folio . '.pdf'
        );
    }

    /** --------- Utilidades de periodo ---------- */

    private function periodoActual(?string $fechaRef = null): array
    {
        $ref = $fechaRef ? Carbon::parse($fechaRef, 'America/Mexico_City') : now('America/Mexico_City');
        $y   = (int) $ref->year;
        $m   = (int) $ref->month;

        if ($y === 2025) {
            $inicio = Carbon::create(2025, 9, 1, 0, 0, 0, 'America/Mexico_City');
            $fin    = Carbon::create(2025, 12, 1, 0, 0, 0, 'America/Mexico_City')->endOfMonth();
            return ['inicio' => $inicio, 'fin' => $fin, 'label' => "Septiembre–Diciembre 2025"];
        }

        if ($m >= 1 && $m <= 4) {
            $inicio = Carbon::create($y, 1, 1, 0, 0, 0, 'America/Mexico_City');
            $fin    = Carbon::create($y, 4, 1, 0, 0, 0, 'America/Mexico_City')->endOfMonth();
            $label  = "Enero–Abril $y";
        } elseif ($m >= 5 && $m <= 8) {
            $inicio = Carbon::create($y, 5, 1, 0, 0, 0, 'America/Mexico_City');
            $fin    = Carbon::create($y, 8, 1, 0, 0, 0, 'America/Mexico_City')->endOfMonth();
            $label  = "Mayo–Agosto $y";
        } else {
            $inicio = Carbon::create($y, 9, 1, 0, 0, 0, 'America/Mexico_City');
            $fin    = Carbon::create($y, 12, 1, 0, 0, 0, 'America/Mexico_City')->endOfMonth();
            $label  = "Septiembre–Diciembre $y";
        }

        return ['inicio' => $inicio, 'fin' => $fin, 'label' => $label];
    }

    private function periodoKey(array $periodo): string
    {
        /** @var Carbon $ini */
        $ini = $periodo['inicio'];
        $y   = (int) $ini->year;
        $m   = (int) $ini->month;

        if ($y === 2025) return "2025-SepDic";
        if ($m >= 1 && $m <= 4)  return "{$y}-EneAbr";
        if ($m >= 5 && $m <= 8)  return "{$y}-MayAgo";
        return "{$y}-SepDic";
    }

    private function periodoLabelFromKey(?string $key): ?string
    {
        if (!$key) return null;
        if ($key === '2025-SepDic') return 'Septiembre–Diciembre 2025';
        if (!preg_match('/^(\\d{4})-(EneAbr|MayAgo|SepDic)$/', $key, $m)) return null;

        $y = (int) $m[1];
        return match ($m[2]) {
            'EneAbr' => "Enero–Abril $y",
            'MayAgo' => "Mayo–Agosto $y",
            'SepDic' => "Septiembre–Diciembre $y",
            default  => null,
        };
    }
}
