<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    protected $table = 'pagos'; // nombre exacto de la tabla

    protected $fillable = [
        'monto',
        'folio',
        'fecha_emision',
        'fecha_vencimiento',
        'estado',
        'tipo_pago',
        'pdf_ruta',
         'alumno_id',
         'periodo_key',

    ];
     public function alumno()
    {
        return $this->belongsTo(Alumno::class, 'alumno_id');
    }
}
