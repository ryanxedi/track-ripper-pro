<?php

return [
    'spotify' => [
        'client_id' => env('SPOTIFY_CLIENT_ID'),
        'client_secret' => env('SPOTIFY_CLIENT_SECRET'),
        'browser_node_path' => env('TUNE_RIPPER_NODE_PATH', 'node'),
    ],
    'music_library_path' => env('TUNE_RIPPER_LIBRARY_PATH', storage_path('app/music')),
    'm3u_library_path' => env('TUNE_RIPPER_M3U_LIBRARY_PATH'),
    'temporary_path' => env('TUNE_RIPPER_TEMP_PATH', storage_path('app/tmp')),
    'yt_dlp_path' => env('TUNE_RIPPER_YT_DLP_PATH', 'yt-dlp'),
    'yt_dlp_browser' => env('TUNE_RIPPER_YT_DLP_BROWSER'),
    'yt_dlp_cookies_path' => env('TUNE_RIPPER_YT_DLP_COOKIES_PATH', storage_path('app/youtube-cookies.txt')),
    'yt_dlp_js_runtime' => env('TUNE_RIPPER_YT_DLP_JS_RUNTIME'),
    'yt_dlp_remote_components' => env('TUNE_RIPPER_YT_DLP_REMOTE_COMPONENTS'),
    'ffmpeg_path' => env('TUNE_RIPPER_FFMPEG_PATH', 'ffmpeg'),
    'search_limit' => (int) env('TUNE_RIPPER_SEARCH_LIMIT', 8),
    'audio_quality' => env('TUNE_RIPPER_AUDIO_QUALITY', '320K'),
    'ca_cert_path' => env('TUNE_RIPPER_CA_CERT_PATH', base_path('tools/cacert.pem')),
    'filename_template' => env('TUNE_RIPPER_FILENAME_TEMPLATE', '{artist} - {title}.mp3'),
    'folder_template' => env('TUNE_RIPPER_FOLDER_TEMPLATE', '{artist}/{album}'),
    'worker' => [
        'allow_web_start' => filter_var(env('TUNE_RIPPER_ALLOW_WEB_WORKER_START', false), FILTER_VALIDATE_BOOLEAN),
        'concurrency' => max(1, min(6, (int) env('TUNE_RIPPER_WORKER_CONCURRENCY', 3))),
        'heartbeat_ttl' => 15,
    ],
];
