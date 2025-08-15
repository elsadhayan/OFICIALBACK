<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Taller;


class InscripcionReinscripcion extends Model
{

    protected $table = 'inscripcion_reinscripcion'; // nombre exacto de la tabla

    protected $fillable = [
        'tipo_pago', 'periodo', 'fecha_inscripcion', 'estado',
        'alumno_id', 'taller_id', 'pago_id'
    ];
    public function taller()
{
    return $this->belongsTo(Taller::class, 'taller_id');
}

}
