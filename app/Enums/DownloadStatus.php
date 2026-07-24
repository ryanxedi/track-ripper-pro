<?php

namespace App\Enums;

enum DownloadStatus: string
{
    case Pending = 'pending';
    case Metadata = 'metadata';
    case Searching = 'searching';
    case Ranking = 'ranking';
    case Downloading = 'downloading';
    case Converting = 'converting';
    case Tagging = 'tagging';
    case Artwork = 'artwork';
    case Moving = 'moving';
    case Completed = 'completed';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
}
