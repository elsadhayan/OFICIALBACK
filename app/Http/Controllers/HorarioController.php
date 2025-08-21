<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Horario;

class HorarioController extends Controller
{
    public function index(Request $request)
    {
        $tallerId = $request->get('taller_id');
        $q = Horario::query()->with('taller:id,nombre_taller');

        if ($tallerId) $q->where('taller_id', $tallerId);

        return response()->json(
            $q->orderBy('taller_id')->orderBy('dia_semana')->orderBy('hora_inicio')->get()
        );
    }

    public function show($id)
    {
        $horario = Horario::with('taller:id,nombre_taller')->findOrFail($id);
        return response()->json($horario);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'taller_id'   => 'required|integer|exists:talleres,id',
            'dia_semana'  => 'required|string|max:20',
            'hora_inicio' => 'required|date_format:H:i',
            'hora_fin'    => 'required|date_format:H:i|after:hora_inicio',
            'salon_id'    => 'nullable|integer|exists:salones,id',
        ]);

        $horario = Horario::create($data);
        return response()->json($horario, 201);
    }

    public function update(Request $request, $id)
    {
        $horario = Horario::findOrFail($id);

        $data = $request->validate([
            'taller_id'   => 'sometimes|required|integer|exists:talleres,id',
            'dia_semana'  => 'sometimes|required|string|max:20',
            'hora_inicio' => 'sometimes|required|date_format:H:i',
            'hora_fin'    => 'sometimes|required|date_format:H:i|after:hora_inicio',
            'salon_id'    => 'sometimes|nullable|integer|exists:salones,id',
        ]);

        $horario->update($data);
        return response()->json($horario);
    }

    public function destroy($id)
    {
        $horario = Horario::findOrFail($id);
        $horario->delete();
        return response()->json(['message' => 'Horario eliminado']);
    }
}
