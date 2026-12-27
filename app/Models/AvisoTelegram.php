<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AvisoTelegram extends Model
{
    protected $table = 'avisos_telegram';

    protected $fillable = ['personal_id', 'fecha', 'turno', 'tipo'];
}
