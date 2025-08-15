<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alumno extends Model
{
    protected $table = 'alumno';

    protected $fillable = [
        'apellido_paterno',
        'apellido_materno',
        'nombres',
        'fecha_nacimiento',
        'edad',
        'sexo',
        'numero_telefono',
        'numero_casa',
        'usuario_id',
        'tutor_id',
        'academico_id',
        'taller_id',
        'taller_cultural'
    ];
 public function tutor() { return $this->belongsTo(\App\Models\Tutor::class, 'tutor_id'); }

public function pagos()
{
    return $this->hasMany(Pago::class, 'alumno_id');
}
// app/Models/Alumno.php
public function mensualidades()
{
    return $this->hasMany(\App\Models\Mensualidad::class, 'alumno_id');
}


}

