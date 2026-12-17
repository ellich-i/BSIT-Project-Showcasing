<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMedia extends Model
{
    protected $table = 'project_media';

    public $timestamps = false;

    protected $fillable = ['project_id', 'media_type', 'url', 'original_name', 'caption'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
