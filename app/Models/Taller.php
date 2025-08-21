<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Taller extends Model
{
    protected $table = 'talleres';

    protected $fillable = [
        'nombre_taller',    // <- usa el nombre real de la columna
        'descripcion',
        'cupo_maximo',
        'edad_minima',
        'edad_maxima',
        'maestro_id',
        'salon_id',
        'horario',
        'fecha_inicio',
        'fecha_final',
    ];
    public function horarios() {
    return $this->hasMany(\App\Models\Horario::class, 'taller_id');
}

}
