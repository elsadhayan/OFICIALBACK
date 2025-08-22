<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

use App\Models\Alumno;
use App\Models\AlumnoAcademico;
use App\Models\DatosMedicos;
use App\Models\InscripcionReinscripcion;
use App\Models\Tutor;
use App\Models\Pago;
use Carbon\Carbon;

class InscripcionController extends Controller
{
    /* =========================
       store() — versión de JUAN
       ========================= */
    public function store(Request $request)
    {
        Log::info('📥 Datos recibidos:', $request->all());
        DB::beginTransaction();

        try {
            $usuario_id = Auth::user()->id;

            // 🔍 Validar taller y edad
            $tallerId = $request->input('taller_id');
            $edadIngresada = $request->input('edad');

            $taller = DB::table('talleres')->where('id', $tallerId)->first();

            if (!$taller) {
                return response()->json(['mensaje' => '❌ El taller no existe.'], 404);
            }

            if (!is_null($taller->edad_minima) && $edadIngresada < $taller->edad_minima) {
                return response()->json(['mensaje' => "❌ La edad mínima para este taller es {$taller->edad_minima} años."], 400);
            }

            if (!is_null($taller->edad_maxima) && $edadIngresada > $taller->edad_maxima) {
                return response()->json(['mensaje' => "❌ La edad máxima para este taller es {$taller->edad_maxima} años."], 400);
            }

            $inscritos = DB::table('inscripcion_reinscripcion')
                ->where('taller_id', $tallerId)
                ->count();

            if (!is_null($taller->cupo_maximo) && $inscritos >= $taller->cupo_maximo) {
                return response()->json(['mensaje' => "❌ El taller ya alcanzó su cupo máximo de {$taller->cupo_maximo} inscritos."], 400);
            }

            // 1. Crear tutor
            $tutor = Tutor::create([
                'apellido_paterno'  => $request->input('apellido_paterno_tutor'),
                'apellido_materno'  => $request->input('apellido_materno_tutor'),
                'nombres'           => $request->input('nombres_tutor'),
                'numero_telefonico' => $request->input('numero_telefonico'),
                'correo'            => $request->input('correo'),
                'domicilio'         => $request->input('domicilio'),
                'usuario_id'        => $usuario_id,
            ]);

            // 2. Crear datos académicos
            $academico = AlumnoAcademico::create([
                'estudio_alumno'        => $request->input('estudio_alumno'),
                'grado_estudio'         => $request->input('grado_estudio'),
                'institucion_educativa' => $request->input('institucion_educativa'),
                'escuela_nueva'         => $request->input('escuela_nueva'),
                'estado'                => $request->input('estado'),
            ]);

            // 3. Crear alumno
            $alumno = Alumno::create([
                'apellido_paterno' => $request->input('apellido_paterno'),
                'apellido_materno' => $request->input('apellido_materno'),
                'nombres'          => $request->input('nombres'),
                'fecha_nacimiento' => $request->input('fecha_nacimiento'),
                'edad'             => $edadIngresada,
                'sexo'             => $request->input('sexo'),
                'numero_telefono'  => $request->input('numero_telefono'),
                'numero_casa'      => $request->input('numero_casa'),
                'taller_cultural'  => $taller->nombre_taller,
                'usuario_id'       => $usuario_id,
                'tutor_id'         => $tutor->id,
                'academico_id'     => $academico->id,
                'taller_id'        => $tallerId,
            ]);

            // 4. Crear datos médicos
            DatosMedicos::create([
                'alumno_id'               => $alumno->id,
                'alergia'                 => $request->input('alergia'),
                'alergia_descripcion'     => $request->input('alergia_descripcion'),
                'tipo_sangre'             => $request->input('tipo_sangre'),
                'tratamiento_medico'      => $request->input('tratamiento_medico') === 'Si',
                'tratamiento_descripcion' => $request->input('tratamiento_descripcion'),
                'enfermedad_cronica'      => $request->input('enfermedad_cronica'),
                'enfermedad_descripcion'  => $request->input('enfermedad_descripcion'),
                'tutor_emergencia'        => $request->input('tutor_emergencia'),
                'telefono_emergencia'     => $request->input('telefono_emergencia'),
            ]);

            // 5. Crear inscripción (registro histórico)
            DB::table('inscripcion_reinscripcion')->insert([
                'tipo_pago'         => 'inscripción',
                'periodo'           => 'Agosto-Diciembre',
                'fecha_inscripcion' => now(),
                'estado'            => 'pendiente',
                'alumno_id'         => $alumno->id,
                'taller_id'         => $tallerId,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);

            // 6. ❗ Crear (o reutilizar) el PAGO de INSCRIPCIÓN automáticamente (1 por cuatrimestre)
            $tipo = 'inscripcion';
            $periodo = $this->periodoActual(); // con fecha actual
            $inicio  = $periodo['inicio']->toDateString();
            $fin     = $periodo['fin']->toDateString();

            $pagoExistente = Pago::where('alumno_id', $alumno->id)
                ->where('tipo_pago', $tipo)
                ->whereBetween('fecha_emision', [$inicio, $fin])
                ->latest('fecha_emision')
                ->first();

            if (!$pagoExistente) {
                $ahora = Carbon::now();
                $fechaEmision = ($ahora->lt($periodo['inicio']) || $ahora->gt($periodo['fin']))
                    ? $periodo['inicio']->copy()
                    : $ahora->copy();

                Pago::create([
                    'alumno_id'         => $alumno->id,
                    'tipo_pago'         => $tipo,
                    'folio'             => 'INS-' . strtoupper(uniqid()),
                    'monto'             => 100.00,
                    'fecha_emision'     => $fechaEmision,
                    'fecha_vencimiento' => $fechaEmision->copy()->addDays(30),
                    'estado'            => 'pendiente',
                ]);
            }

            DB::commit();

            if ($request->has('modo') && $request->input('modo') === 'reinscripcion') {
                return response()->json(['mensaje' => 'Reinscripción actualizada con éxito'], 200);
            } else {
                return response()->json(['mensaje' => 'Inscripción registrada con éxito'], 201);
            }

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('❌ Error al registrar inscripción:', ['error' => $e->getMessage()]);
            return response()->json([
                'mensaje' => '❌ Error al registrar la inscripción',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    /* =========================
       MÉTODOS DE TU CONTROLADOR
       ========================= */

    public function listarPendientes()
    {
        $inscripciones = DB::table('inscripcion_reinscripcion')
            ->join('alumno', 'inscripcion_reinscripcion.alumno_id', '=', 'alumno.id')
            ->join('talleres', 'inscripcion_reinscripcion.taller_id', '=', 'talleres.id')
            ->where('inscripcion_reinscripcion.estado', 'pendiente')
            ->select(
                'inscripcion_reinscripcion.id',
                'alumno.nombres',
                'alumno.apellido_paterno',
                'alumno.apellido_materno',
                'talleres.nombre_taller',
                'inscripcion_reinscripcion.fecha_inscripcion',
                'inscripcion_reinscripcion.alumno_id',
                'inscripcion_reinscripcion.estado'
            )
            ->get();

        return response()->json($inscripciones);
    }

    public function aceptarInscripcion($id)
    {
        DB::table('inscripcion_reinscripcion')
            ->where('id', $id)
            ->update(['estado' => 'aceptada']);

        return response()->json(['mensaje' => 'Inscripción aceptada']);
    }

    public function rechazarInscripcion($id)
    {
        DB::table('inscripcion_reinscripcion')->where('id', $id)->delete();

        return response()->json(['mensaje' => 'Inscripción rechazada y eliminada']);
    }

    /* =========================
       MÉTODOS EXTRA DE JUAN
       ========================= */

    public function obtenerPorUsuario(Request $request)
    {
        $usuarioId = Auth::id();

        $inscripcion = DB::table('inscripcion_reinscripcion as ir')
            ->join('alumno as a', 'a.id', '=', 'ir.alumno_id')
            ->join('tutor as t', 't.id', '=', 'a.tutor_id')
            ->join('alumno_academico as aa', 'aa.id', '=', 'a.academico_id')
            ->join('alumno_dato_medico as dm', 'dm.alumno_id', '=', 'a.id')
            ->select(
                'a.taller_id',
                'a.apellido_paterno',
                'a.apellido_materno',
                'a.nombres',
                'a.fecha_nacimiento',
                'a.edad',
                'a.sexo',
                'a.numero_telefono',
                'a.numero_casa',
                'a.taller_cultural',
                'a.usuario_id',
                'dm.alergia',
                'dm.alergia_descripcion',
                'dm.tipo_sangre',
                'dm.tratamiento_medico',
                'dm.tratamiento_descripcion',
                'dm.enfermedad_cronica',
                'dm.enfermedad_descripcion',
                'dm.tutor_emergencia',
                'dm.telefono_emergencia',
                'aa.estudio_alumno',
                'aa.grado_estudio',
                'aa.institucion_educativa',
                'aa.escuela_nueva',
                'aa.estado',
                't.apellido_paterno as apellido_paterno_tutor',
                't.apellido_materno as apellido_materno_tutor',
                't.nombres as nombres_tutor',
                't.numero_telefonico',
                't.correo',
                't.domicilio'
            )
            ->where('a.usuario_id', $usuarioId)
            ->orderByDesc('ir.id')
            ->first();

        if (!$inscripcion) {
            return response()->json(['mensaje' => 'No se encontró ninguna inscripción previa.'], 404);
        }

        return response()->json($inscripcion);
    }

    public function updateReinscripcion(Request $request)
    {
        Log::info('📥 Datos recibidos para reinscripción:', $request->all());
        DB::beginTransaction();

        try {
            $usuario_id = Auth::user()->id;

            $alumno = Alumno::where('usuario_id', $usuario_id)->latest()->first();

            if (!$alumno) {
                return response()->json(['mensaje' => '❌ No se encontró un alumno asociado al usuario.'], 404);
            }

            $tallerId = $request->input('taller_id');
            $edadIngresada = $request->input('edad');
            $taller = DB::table('talleres')->where('id', $tallerId)->first();

            if (!$taller) {
                return response()->json(['mensaje' => '❌ El taller no existe.'], 404);
            }

            if (!is_null($taller->edad_minima) && $edadIngresada < $taller->edad_minima) {
                return response()->json(['mensaje' => "❌ La edad mínima para este taller es {$taller->edad_minima} años."], 400);
            }

            if (!is_null($taller->edad_maxima) && $edadIngresada > $taller->edad_maxima) {
                return response()->json(['mensaje' => "❌ La edad máxima para este taller es {$taller->edad_maxima} años."], 400);
            }

            if ($alumno->taller_id != $tallerId) {
                $inscritos = DB::table('inscripcion_reinscripcion')
                    ->where('taller_id', $tallerId)
                    ->count();

                if (!is_null($taller->cupo_maximo) && $inscritos >= $taller->cupo_maximo) {
                    return response()->json([
                        'mensaje' => "❌ El taller ya alcanzó su cupo máximo de {$taller->cupo_maximo} inscritos."
                    ], 400);
                }
            }

            Tutor::find($alumno->tutor_id)->update([
                'apellido_paterno'  => $request->input('apellido_paterno_tutor'),
                'apellido_materno'  => $request->input('apellido_materno_tutor'),
                'nombres'           => $request->input('nombres_tutor'),
                'numero_telefonico' => $request->input('numero_telefonico'),
                'correo'            => $request->input('correo'),
                'domicilio'         => $request->input('domicilio'),
            ]);

            AlumnoAcademico::find($alumno->academico_id)->update([
                'estudio_alumno'        => $request->input('estudio_alumno'),
                'grado_estudio'         => $request->input('grado_estudio'),
                'institucion_educativa' => $request->input('institucion_educativa'),
                'escuela_nueva'         => $request->input('escuela_nueva'),
                'estado'                => $request->input('estado'),
            ]);

            DatosMedicos::where('alumno_id', $alumno->id)->update([
                'alergia'                 => $request->input('alergia'),
                'alergia_descripcion'     => $request->input('alergia_descripcion'),
                'tipo_sangre'             => $request->input('tipo_sangre'),
                'tratamiento_medico'      => $request->input('tratamiento_medico') === 'Si',
                'tratamiento_descripcion' => $request->input('tratamiento_descripcion'),
                'enfermedad_cronica'      => $request->input('enfermedad_cronica'),
                'enfermedad_descripcion'  => $request->input('enfermedad_descripcion'),
                'tutor_emergencia'        => $request->input('tutor_emergencia'),
                'telefono_emergencia'     => $request->input('telefono_emergencia'),
            ]);

            $alumno->update([
                'apellido_paterno' => $request->input('apellido_paterno'),
                'apellido_materno' => $request->input('apellido_materno'),
                'nombres'          => $request->input('nombres'),
                'fecha_nacimiento' => $request->input('fecha_nacimiento'),
                'edad'             => $edadIngresada,
                'sexo'             => $request->input('sexo'),
                'numero_telefono'  => $request->input('numero_telefono'),
                'numero_casa'      => $request->input('numero_casa'),
                'taller_cultural'  => $taller->nombre_taller,
                'taller_id'        => $tallerId,
            ]);

            DB::table('inscripcion_reinscripcion')->insert([
                'tipo_pago'         => 'reinscripción',
                'periodo'           => 'Agosto-Diciembre',
                'fecha_inscripcion' => now(),
                'estado'            => 'pendiente',
                'alumno_id'         => $alumno->id,
                'taller_id'         => $tallerId,
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);

            $tipo = 'reinscripcion';
            $periodo = $this->periodoActual();
            $inicio  = $periodo['inicio']->toDateString();
            $fin     = $periodo['fin']->toDateString();

            $pagoExistente = Pago::where('alumno_id', $alumno->id)
                ->where('tipo_pago', $tipo)
                ->whereBetween('fecha_emision', [$inicio, $fin])
                ->latest('fecha_emision')
                ->first();

            if (!$pagoExistente) {
                $ahora = Carbon::now();
                $fechaEmision = ($ahora->lt($periodo['inicio']) || $ahora->gt($periodo['fin']))
                    ? $periodo['inicio']->copy()
                    : $ahora->copy();

                Pago::create([
                    'alumno_id'         => $alumno->id,
                    'tipo_pago'         => $tipo,
                    'folio'             => 'REINS-' . strtoupper(uniqid()),
                    'monto'             => 100.00,
                    'fecha_emision'     => $fechaEmision,
                    'fecha_vencimiento' => $fechaEmision->copy()->addDays(30),
                    'estado'            => 'pendiente',
                ]);
            }

            DB::commit();
            return response()->json(['mensaje' => 'Reinscripción actualizada con éxito ✅'], 200);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('❌ Error al actualizar reinscripción:', ['error' => $e->getMessage()]);
            return response()->json([
                'mensaje' => '❌ Error al actualizar la reinscripción',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    // ⬇️ Cálculo de cuatrimestre
    private function periodoActual(?string $fechaRef = null): array
    {
        $ref = $fechaRef ? \Carbon\Carbon::parse($fechaRef) : \Carbon\Carbon::now();
        $y   = (int) $ref->year;
        $m   = (int) $ref->month;

        if ($y === 2025) {
            $inicio = \Carbon\Carbon::create(2025, 9, 1)->startOfDay();
            $fin    = \Carbon\Carbon::create(2025, 12, 1)->endOfMonth();
            $label  = "Septiembre–Diciembre 2025";
            return ['inicio' => $inicio, 'fin' => $fin, 'label' => $label];
        }

        if ($m >= 1 && $m <= 4) {
            $inicio = \Carbon\Carbon::create($y, 1, 1)->startOfDay();
            $fin    = \Carbon\Carbon::create($y, 4, 1)->endOfMonth();
            $label  = "Enero–Abril $y";
        } elseif ($m >= 5 && $m <= 8) {
            $inicio = \Carbon\Carbon::create($y, 5, 1)->startOfDay();
            $fin    = \Carbon\Carbon::create($y, 8, 1)->endOfMonth();
            $label  = "Mayo–Agosto $y";
        } else {
            $inicio = \Carbon\Carbon::create($y, 9, 1)->startOfDay();
            $fin    = \Carbon\Carbon::create($y, 12, 1)->endOfMonth();
            $label  = "Septiembre–Diciembre $y";
        }

        return ['inicio' => $inicio, 'fin' => $fin, 'label' => $label];
    }

    public function listarAlumnosDelUsuario()
    {
        $usuarioId = \Illuminate\Support\Facades\Auth::id();

        $alumnos = \App\Models\Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $usuarioId))
            ->select('id', 'nombres', 'apellido_paterno', 'apellido_materno', 'taller_cultural')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombres')
            ->get()
            ->map(function ($a) {
                $nombre = trim(($a->nombres ?? '').' '.($a->apellido_paterno ?? '').' '.($a->apellido_materno ?? ''));
                return [
                    'id'     => $a->id,
                    'nombre' => $nombre,
                    'taller' => $a->taller_cultural,
                ];
            });

        return response()->json($alumnos);
    }

    public function obtenerFormularioPorAlumno($alumno_id)
    {
        $usuarioId = \Illuminate\Support\Facades\Auth::id();

        $inscripcion = \Illuminate\Support\Facades\DB::table('inscripcion_reinscripcion as ir')
            ->join('alumno as a', 'a.id', '=', 'ir.alumno_id')
            ->join('tutor as t', 't.id', '=', 'a.tutor_id')
            ->join('alumno_academico as aa', 'aa.id', '=', 'a.academico_id')
            ->join('alumno_dato_medico as dm', 'dm.alumno_id', '=', 'a.id')
            ->select(
                'a.id as alumno_id',
                'a.taller_id',
                'a.apellido_paterno',
                'a.apellido_materno',
                'a.nombres',
                'a.fecha_nacimiento',
                'a.edad',
                'a.sexo',
                'a.numero_telefono',
                'a.numero_casa',
                'a.taller_cultural',
                'a.usuario_id',
                'dm.alergia',
                'dm.alergia_descripcion',
                'dm.tipo_sangre',
                'dm.tratamiento_medico',
                'dm.tratamiento_descripcion',
                'dm.enfermedad_cronica',
                'dm.enfermedad_descripcion',
                'dm.tutor_emergencia',
                'dm.telefono_emergencia',
                'aa.estudio_alumno',
                'aa.grado_estudio',
                'aa.institucion_educativa',
                'aa.escuela_nueva',
                'aa.estado',
                't.apellido_paterno as apellido_paterno_tutor',
                't.apellido_materno as apellido_materno_tutor',
                't.nombres as nombres_tutor',
                't.numero_telefonico',
                't.correo',
                't.domicilio'
            )
            ->where('a.usuario_id', $usuarioId)
            ->where('a.id', $alumno_id)
            ->orderByDesc('ir.id')
            ->first();

        if (!$inscripcion) {
            return response()->json(['mensaje' => 'No se encontró información para ese alumno.'], 404);
        }

        return response()->json($inscripcion);
    }

     public function misInscripciones()
    {
        $userId = Auth::id();

        // Alumnos del usuario (vía tutor)
        $alumnoIds = Alumno::whereHas('tutor', fn($q) => $q->where('usuario_id', $userId))
            ->pluck('id');

        // Inscripciones con su taller
        $inscripciones = InscripcionReinscripcion::with('taller')
            ->whereIn('alumno_id', $alumnoIds)
            ->orderByDesc('fecha_inscripcion')
            ->orderByDesc('id')
            ->get();

        // Formato amigable para el front
        $data = $inscripciones->map(function ($i) {
            return [
                'id'                => $i->id,
                'alumno_id'         => $i->alumno_id,
                'taller'            => optional($i->taller)->nombre_taller,
                'fecha_inscripcion' => $i->fecha_inscripcion,
                'estado'            => $i->estado,  // 'pendiente' | 'aceptada' | 'rechazada'
                'tipo_pago'         => $i->tipo_pago,
            ];
        });

        return response()->json($data);
    }

}
