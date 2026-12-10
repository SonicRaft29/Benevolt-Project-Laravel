<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Formule extends Model
{
    protected $table = 'formule';

    protected $primaryKey = 'codeformule';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;
}
