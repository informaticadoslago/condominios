<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un dispositivo al que un usuario quiere los avisos de sesión de un horario (ver
 * HorarioSesionAviso). Si el usuario no tiene ninguna fila en ese horario, los avisos van
 * a todos sus dispositivos, también a los que añada después. Si ha elegido, tiene una fila
 * sin dispositivo (push_subscription_id null) y otra por cada marcado: con la primera sola
 * no va a ninguno, y así se queda si se quita del perfil el último marcado.
 * Se elige en "Configuración avisos" del horario semanal.
 */
class HorarioAvisoDispositivo extends Model
{
    protected $table = 'horario_aviso_dispositivos';

    protected $fillable = [
        'user_id',
        'horario_id',
        'push_subscription_id',
    ];
}
