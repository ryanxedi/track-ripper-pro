<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
#[Fillable(['download_id', 'stage', 'level', 'message', 'context'])]
class DownloadLog extends Model {
    public function download(): BelongsTo { return $this->belongsTo(Download::class); }
    protected function casts(): array { return ['context' => 'array']; }
}
