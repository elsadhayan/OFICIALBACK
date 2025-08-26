<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    public function registrar(Request $request)
    {
        $request->validate([
            'curp' => 'required|string|unique:usuario',
            'contrasena' => 'required|string|min:6',
            'role' => 'required|string',
        ]);

        Usuario::create([
            'curp' => $request->curp,
            'contrasena' => bcrypt($request->contrasena),
            'role' => $request->role
        ]);

        return response()->json(['message' => 'Registro exitoso'], 201);
    }

    public function login(Request $request)
    {
        $request->validate([
            'curp' => 'required|string',
            'contrasena' => 'required|string'
        ]);

        $usuario = Usuario::where('curp', $request->curp)->first();

        if (!$usuario || !Hash::check($request->contrasena, $usuario->contrasena)) {
            return response()->json(['message' => 'Credenciales incorrectas'], 401);
        }

        // ✅ Generar token con Sanctum
        $token = $usuario->createToken('API Token')->plainTextToken;

        // ✅ Respuesta con token incluido
        return response()->json([
            'access_token' => $token,
            'token_type'   => 'Bearer',
            'message'      => 'Inicio de sesión exitoso',
            'role'         => $usuario->role,
            'id'           => $usuario->id
        ], 200);
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required','string'],
            'new_password' => [
                'required','string','confirmed','different:current_password',
                Password::min(8)->letters()->numbers()
            ],
        ], [
            'new_password.confirmed' => 'La confirmación no coincide.',
            'new_password.different' => 'La nueva contraseña debe ser distinta a la actual.',
        ]);

        // Aseguramos un modelo Eloquent (evita el "Undefined method save")
        $authId = Auth::id();
        if (!$authId) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        /** @var \App\Models\Usuario $user */
        $user = Usuario::find($authId);

        if (!$user || !Hash::check($request->current_password, $user->contrasena)) {
            return response()->json(['message' => 'La contraseña actual es incorrecta.'], 400);
        }

        $user->contrasena = Hash::make($request->new_password);
        $user->save();

   // En AuthController@changePassword, después de guardar:
$user->tokens()->delete();
return response()->json(['message' => 'Contraseña actualizada. Inicia sesión de nuevo.']);


        return response()->json(['message' => 'Contraseña actualizada correctamente.']);
    }
    public function resetPasswordByCurp(Request $request)
{
    $request->validate([
        'curp' => ['required','string','size:18','exists:usuario,curp'],
        'new_password' => [
            'required','string','confirmed',
            Password::min(8)->letters()->numbers()
        ],
    ], [
        'curp.exists' => 'No existe un usuario con esa CURP.',
        'new_password.confirmed' => 'La confirmación no coincide.',
    ]);

    $curp = strtoupper($request->curp);
    /** @var \App\Models\Usuario $usuario */
    $usuario = Usuario::where('curp', $curp)->first();

    // Actualiza la contraseña
    $usuario->contrasena = Hash::make($request->new_password);
    $usuario->save();


     $usuario->tokens()->delete();

    return response()->json(['message' => 'Contraseña restablecida correctamente.']);
}
public function actualizarPerfil(Request $request, $id)
{
    $request->validate([
        'curp' => 'required|string|max:18|unique:usuario,curp,' . $id,
        'contrasena' => 'nullable|string|min:6'
    ]);

    $usuario = DB::table('usuario')->where('id', $id)->first();

    if (!$usuario) {
        return response()->json(['error' => 'Usuario no encontrado'], 404);
    }

    // Actualización
    $data = ['curp' => $request->curp];

    if (!empty($request->contrasena)) {
        $data['contrasena'] = Hash::make($request->contrasena);
    }

    DB::table('usuario')->where('id', $id)->update($data);

    return response()->json(['mensaje' => 'Perfil actualizado correctamente']);
}
}
