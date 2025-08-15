<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Mensualidad extends Model
{
    protected $table = 'mensualidad';

    protected $fillable = [
        'mes',        // texto: p.ej. 'Agosto' o '2025-08' (como lo manejen)
        'alumno_id',
        'pago_id',
    ];

    public function alumno()
    {
        return $this->belongsTo(\App\Models\Alumno::class, 'alumno_id');
    }

    public function pago()
    {
        return $this->belongsTo(\App\Models\Pago::class, 'pago_id');
    }
}
