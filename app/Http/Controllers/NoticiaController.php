<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Noticia;

class NoticiaController extends Controller
{
    public function index(Request $request)
    {
        $query = Noticia::query();

        // filtros opcionales
        if ($request->has('activo')) {
            $query->where('activo', filter_var($request->get('activo'), FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->has('q')) {
            $q = $request->get('q');
            $query->where(function ($sub) use ($q) {
                $sub->where('titulo', 'ILIKE', "%{$q}%")
                    ->orWhere('contenido', 'ILIKE', "%{$q}%");
            });
        }

        $noticias = $query->orderByDesc('publicado_en')
                          ->orderByDesc('id')
                          ->paginate($request->get('per_page', 15));

        return response()->json($noticias);
    }

    public function show(Noticia $noticia)
    {
        return response()->json($noticia);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'titulo'       => 'required|string|max:150',
            'contenido'    => 'required|string',
            'imagen_url'   => 'nullable|string|max:255',
            'publicado_en' => 'nullable|date',
            'activo'       => 'boolean',
        ]);

        $noticia = Noticia::create($data);

        return response()->json($noticia, 201);
    }

    public function update(Request $request, Noticia $noticia)
    {
        $data = $request->validate([
            'titulo'       => 'sometimes|required|string|max:150',
            'contenido'    => 'sometimes|required|string',
            'imagen_url'   => 'sometimes|nullable|string|max:255',
            'publicado_en' => 'sometimes|nullable|date',
            'activo'       => 'sometimes|boolean',
        ]);

        $noticia->update($data);

        return response()->json($noticia);
    }

    public function destroy(Noticia $noticia)
    {
        $noticia->delete();

        return response()->json(['message' => 'Noticia eliminada']);
    }
}
