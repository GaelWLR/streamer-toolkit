<?php

namespace App\Models;

use App\Rendering\SourceHash;
use Database\Factories\RenderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @use HasFactory<RenderFactory>
 */
class Render extends Model
{
    /** @use HasFactory<RenderFactory> */
    use HasFactory;

    protected $guarded = ['source_hash', 'status', 'output_path'];

    public function episode(): BelongsTo
    {
        return $this->belongsTo(Episode::class);
    }

    public function isStale(): bool
    {
        return $this->source_hash !== SourceHash::for($this->episode);
    }
}
