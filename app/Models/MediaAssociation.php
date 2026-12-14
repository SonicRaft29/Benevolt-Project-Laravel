<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MediaAssociation extends Model
{
    protected $table = 'media_association';

    protected $primaryKey = 'idmediaassociation';

    public $timestamps = false;

    protected $fillable = ['idassociation', 'idrapportmission', 'type', 'ressource', 'accordgalerie', 'contenu', 'contenu_mime'];
}
