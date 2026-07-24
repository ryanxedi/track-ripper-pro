<?php
namespace App\Models;
use App\Enums\DownloadStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
#[Fillable(['track_id', 'status', 'progress', 'provider', 'source_id', 'candidate_score', 'candidate_reasons', 'file_path', 'retry_count', 'error_message', 'started_at', 'completed_at'])]
class Download extends Model {
    public function track(): BelongsTo { return $this->belongsTo(Track::class); }
    protected function casts(): array { return ['status' => DownloadStatus::class, 'candidate_reasons' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime']; }
}
