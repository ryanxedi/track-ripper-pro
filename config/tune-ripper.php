<?php
return [
    'spotify' => [
        'client_id' => env('SPOTIFY_CLIENT_ID'),
        'client_secret' => env('SPOTIFY_CLIENT_SECRET'),
    ],
    'music_library_path' => env('TUNE_RIPPER_LIBRARY_PATH', storage_path('app/music')),
    'temporary_path' => env('TUNE_RIPPER_TEMP_PATH', storage_path('app/tmp')),
    'yt_dlp_path' => env('TUNE_RIPPER_YT_DLP_PATH', 'yt-dlp'),
    'ffmpeg_path' => env('TUNE_RIPPER_FFMPEG_PATH', 'ffmpeg'),
    'search_limit' => (int) env('TUNE_RIPPER_SEARCH_LIMIT', 8),
    'audio_quality' => env('TUNE_RIPPER_AUDIO_QUALITY', '320K'),
    'ca_cert_path' => env('TUNE_RIPPER_CA_CERT_PATH', base_path('tools/cacert.pem')),
    'filename_template' => env('TUNE_RIPPER_FILENAME_TEMPLATE', '{artist} - {title}.mp3'),
    'folder_template' => env('TUNE_RIPPER_FOLDER_TEMPLATE', '{artist}/{album}'),
];
