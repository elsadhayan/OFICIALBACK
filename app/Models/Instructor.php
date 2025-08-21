<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Instructor extends Model
{
    // Usa la tabla 'maestros'
    protected $table = 'maestros';

    protected $fillable = [
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'telefono',
        'correo',
        'especialidad',
        'usuario_id',
    ];
}
