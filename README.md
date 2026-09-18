# Track Ripper Pro

> A polished local music-library pipeline for turning shared Spotify or YouTube playlists into a beautifully tagged Apple Music collection.

Track Ripper Pro reads playlist metadata from a public Spotify or YouTube playlist link, downloads the exact YouTube playlist videos when available—or finds the best YouTube match for Spotify tracks—then converts and tags them with FFmpeg, embeds artwork, and places the finished files in a configured music library.

Spotify is used for the track list and metadata only. No audio is ripped from Spotify.

![Laravel](https://img.shields.io/badge/Laravel-13-ff2d20?logo=laravel&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3-42b883?logo=vue.js&logoColor=white)
![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178c6?logo=typescript&logoColor=white)
![SQLite](https://img.shields.io/badge/Development-SQLite-003b57?logo=sqlite&logoColor=white)
![License](https://img.shields.io/badge/license-MIT-8b5cf6)

## Quick setup — Docker

Docker runs the web app, queue worker, and scheduler together. Each platform maps a host music folder into the containers at `/music`.

### Windows

Install Docker Desktop for Windows and Apple Music. From the project folder, run:

```powershell
Copy-Item .env.docker.example .env.docker
```

Open `.env.docker` and replace `<username>` with your Windows username:

```dotenv
APPLE_MUSIC_PATH="C:/Users/<username>/Music/Apple Music/Media"
```

The mapped folder is where completed tracks are written for Apple Music.

### macOS

Install Docker Desktop for Mac and the Music app. Create the environment file:

```bash
cp .env.docker.example .env.docker
```

Set `APPLE_MUSIC_PATH` to the Media Location shown in **Music → Settings → Files**. A common default is:

```dotenv
APPLE_MUSIC_PATH="/Users/<username>/Music/Music/Media.localized"
```

If Docker Desktop reports a mount permission error, allow the selected folder under Docker Desktop’s file-sharing settings.

### Linux

Linux is supported for downloading and writing to a local music library. Apple Music and the Apple iPhone sync workflow are not natively available on Linux, so use any writable music folder:

```bash
cp .env.docker.example .env.docker
```

Set the mapped folder to an absolute Linux path:

```dotenv
APPLE_MUSIC_PATH="/home/<username>/Music"
```

### Start the application

After setting `APPLE_MUSIC_PATH`, build and start the application:

```bash
docker compose --env-file .env.docker up --build -d
```

Open [http://localhost:8000](http://localhost:8000).

View the application and worker logs with:

```bash
docker compose --env-file .env.docker logs -f app worker
```

Stop the application with:

```bash
docker compose --env-file .env.docker down
```

## The idea

```text
Shared Spotify or YouTube playlist
          │
          ▼
Track metadata + artwork
          │
          ▼
YouTube playlist entries or search → candidate scoring → selected video
          │
          ▼
yt-dlp → FFmpeg → ID3 metadata → artwork
          │
          ▼
Configured music library → Apple Music → iPhone
```

Each track is processed independently, so a single failed download never holds up the rest of a playlist.

## What it does

- Accepts public Spotify and YouTube playlist links without requiring Spotify API credentials.
- Opens public Spotify playlists in a local Playwright browser and reads every JavaScript-loaded track page; the browser engine is installed by `composer run setup` (or `npm run install-browser` for an existing checkout).
- Requires YouTube Mixes to be saved as a normal playlist first; generated `RD...` recommendation feeds are not stable playlist sources.
- Downloads exact videos from imported YouTube playlists instead of searching for a second match.
- Detects YouTube video chapters and turns each chapter into an independently tagged track.
- Preserves playlist order and imports track metadata such as artist, album, ISRC, duration, artwork, and track number.
- Searches YouTube using multiple intelligent query variations.
- Scores candidates using artist, title, channel, duration, album, and unwanted-version signals.
- Prefers official audio, Topic channels, VEVO, and close duration matches.
- Avoids live versions, covers, karaoke, nightcore, slowed/reverb edits, remixes, fan edits, and similar false positives.
- Downloads the best available audio with `yt-dlp`.
- Converts to MP3 with FFmpeg while preferring the highest available bitrate.
- Writes professional ID3 metadata and embeds album artwork.
- Generates clean, configurable filenames and folder structures.
- Detects duplicates using source IDs, Spotify Track ID, ISRC, and destination filename.
- Re-syncs previously imported playlists from their shared link and queues only newly added tracks.
- Tracks every stage, retry, score, and failure in the database.
- Copies completed files into an Apple Music-compatible media folder.

## Current interface

The web app is designed as a desktop-quality control center with:

- Overview dashboard
- Playlist import flow
- Live download queue
- Completed downloads
- Playlist detail view
- One-click playlist sync with “already up to date” feedback
- Settings surface
- Queue cancellation and retry actions
- Automatic dashboard refresh

The visual language is dark, focused, and compact: closer to Linear, Spotify Desktop, and Raycast than a generic admin panel.

### Syncing an existing playlist

Open a playlist from **Recent playlists** on the overview screen and select **Sync playlist**. Track Ripper Pro reads the current source playlist, preserves the existing local download state, and queues only tracks that were not already imported. Existing completed, pending, failed, or cancelled tracks are not re-downloaded automatically.

## Technology

### Backend

- Laravel 13
- PHP 8.4 recommended; the current Composer constraint allows PHP 8.3+
- SQLite for development
- MySQL or PostgreSQL-ready data layer
- Laravel queues and jobs
- Laravel cache, events, policies, and scheduled-work foundations

### Frontend

- Vue 3
- TypeScript
- Vite
- Tailwind CSS 4
- Lucide icons

### Media tooling

- `yt-dlp`
- FFmpeg
- FFprobe

The development binaries are kept under `tools/` for a straightforward Windows setup.

## Requirements

- Windows 10 or 11
- Docker Desktop for Windows (recommended)
- PHP 8.4 recommended
- Composer
- Node.js 20+ and npm
- SQLite for local development
- FFmpeg and FFprobe
- yt-dlp
- A writable music-library folder

For Windows, the bundled binaries in `tools/` can be used directly.

## Optional local setup (without Docker)

Docker is the preferred Windows setup. If you need to run the Laravel services directly on the host, from the project directory:

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
npm install
npm run build
```

Start the application:

```powershell
php artisan serve
```

In a second terminal, start the queue worker:

```powershell
php artisan queue:work --tries=3 --timeout=0
```

The **Download queue** screen shows the worker heartbeat. On local Windows installs, **Start worker** can launch the configured queue worker when `TUNE_RIPPER_ALLOW_WEB_WORKER_START=true`. Docker manages the worker as a separate Compose service, so start it with `docker compose up -d worker` instead; the web button is disabled in the Docker environment.

For a full development session with the configured services:

```powershell
composer run dev
```

Then open `http://127.0.0.1:8000`.

## Configuration

The most important settings live in `.env`:

```dotenv
APP_NAME="Track Ripper Pro"
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=sqlite

QUEUE_CONNECTION=database

TUNE_RIPPER_LIBRARY_PATH="C:\\Users\\<username>\\Music\\Apple Music\\Media"
TUNE_RIPPER_TEMP_PATH="C:\\Users\\<username>\\Music\\Track Ripper Pro\\temp"
TUNE_RIPPER_YT_DLP_PATH="tools\\yt-dlp.exe"
TUNE_RIPPER_YT_DLP_BROWSER=firefox
TUNE_RIPPER_YT_DLP_JS_RUNTIME=deno
TUNE_RIPPER_YT_DLP_REMOTE_COMPONENTS=ejs:github
TUNE_RIPPER_FFMPEG_PATH="tools\\ffmpeg.exe"
TUNE_RIPPER_CA_CERT_PATH="tools\\cacert.pem"
```

Never commit credentials, private cookies, or machine-specific secrets.

After changing configuration:

```bash
php artisan config:clear
```

### YouTube authentication on Windows

YouTube may require an authenticated browser session for yt-dlp downloads. Track Ripper Pro does not receive or store your Google password. Instead, yt-dlp reads the YouTube cookies from the selected local browser profile and sends them directly to YouTube.

For the Windows host setup, Firefox is recommended because newer Chrome installations may protect cookies with Windows app-bound encryption that yt-dlp cannot decrypt. Sign into YouTube in Firefox using the same Windows account that runs the Laravel queue worker, then add these settings to `.env`:

```dotenv
TUNE_RIPPER_YT_DLP_BROWSER=firefox
TUNE_RIPPER_YT_DLP_JS_RUNTIME=deno
TUNE_RIPPER_YT_DLP_REMOTE_COMPONENTS=ejs:github
```

If yt-dlp cannot find the Firefox cookie database, specify the profile explicitly using the profile directory shown in Firefox `about:profiles`:

```dotenv
TUNE_RIPPER_YT_DLP_BROWSER="firefox:C:/Users/<username>/AppData/Roaming/Mozilla/Firefox/Profiles/<profile>"
```

Public YouTube playlist metadata will retry without browser cookies when the worker cannot access the profile. Actual downloads still require the worker to be able to read the authenticated browser profile.

Install Deno if it is not already available:

```powershell
winget install --id DenoLand.Deno --exact
deno --version
```

Restart PowerShell after installation so `deno` is available to the worker. If the worker runs as a Windows service under a different account, it will not be able to read your Firefox profile; run the worker under your interactive Windows account or configure an explicit supported cookie file instead. Keep cookie files private and never commit them.

After changing these settings:

```powershell
php artisan config:clear
php artisan queue:restart
php artisan queue:retry all
```

The final command requeues jobs that previously failed. The worker must be running before retrying them.

## Apple Music workflow

Track Ripper Pro writes finished MP3 files into the configured Apple Music media folder. Apple Music for Windows does not automatically turn newly written files into a native playlist, and Track Ripper Pro does not edit Apple Music's private library database.

The modern workflow is:

1. Set the library path to Apple Music's Media folder.
2. Import the playlist in Track Ripper Pro.
3. Let the queue finish.
4. In Apple Music, use the sidebar actions menu and choose **Import**, then select the configured media folder so the files appear in your library.
5. Create a new Apple Music playlist and add the imported songs in the order shown in Track Ripper Pro.
6. Use the Apple Devices app to sync the Apple Music playlist to an iPhone.

When every track in a playlist has either completed or failed, open its playlist details and select **Export .m3u8**. The file contains absolute file references to successfully downloaded tracks in the original Spotify order, so it can be opened from your Downloads folder. Failed tracks are omitted. For Docker, set `TUNE_RIPPER_M3U_LIBRARY_PATH` to the host path used by `APPLE_MUSIC_PATH`; otherwise the export would contain Docker's internal `/music` paths.

Apple Music's current Windows app does not provide a supported local M3U/XML playlist import workflow. An M3U export can be useful for other players, but it will not automatically create a native Apple Music playlist.

### Windows iPhone connection

On Windows, install Apple's **Apple Devices** app from the Microsoft Store before connecting an iPhone:

[Install Apple Devices from the Microsoft Store](https://apps.microsoft.com/detail/9np83lwlpz9k?hl=en-GB&gl=GB)

The modern Windows workflow is:

1. Install and open Apple Devices.
2. Connect the iPhone to the PC with a USB cable.
3. Unlock the iPhone and approve **Trust This Computer** if prompted.
4. Confirm that the iPhone appears in Apple Devices.
5. Open Apple Music and confirm the Track Ripper Pro playlist is present.
6. In Apple Devices, select the iPhone, enable music syncing, choose the playlist, and apply the sync.

Apple Devices replaces the legacy iTunes device-management workflow on Windows.

## Processing pipeline

Every track moves through explicit states:

```text
Pending
  → Spotify metadata
  → Searching
  → Candidate ranking
  → Downloading
  → Converting
  → Tagging
  → Artwork
  → Moving file
  → Completed
```

Failures are retried automatically. Permanent failures remain visible with an error message so they can be investigated or retried manually.

## Testing

Run the complete test suite:

```bash
php artisan test
```

The suite covers the core behavior around:

- Spotify URL parsing
- Playlist importing
- Candidate scoring
- Filename and music-path generation
- Duplicate protection
- Dashboard behavior
- Queue-facing actions

Build the frontend for production:

```bash
npm run build
```

## Project layout

```text
app/
├── Actions/       Application use cases
├── Contracts/     Provider interfaces
├── DTOs/          Typed data transfer objects
├── Enums/         Download lifecycle states
├── Http/          Controllers and form requests
├── Jobs/          Queue-backed processing
├── Models/        Eloquent persistence models
└── Services/      Spotify, YouTube, artwork, metadata, and files

resources/
├── css/           Tailwind entrypoint
├── js/            Vue application
└── views/         Laravel shell page

database/
├── migrations/    Library and queue schema
└── seeders/       Development seed data

tools/
├── ffmpeg.exe
├── ffprobe.exe
└── yt-dlp.exe
```

## Roadmap

- Laravel Horizon dashboard
- Real-time broadcasting for queue updates
- Configurable filename and folder templates in the UI
- FLAC, AAC, WAV, and other output formats
- MusicBrainz and Discogs enrichment
- Lyrics and synchronized lyrics
- Plex and Jellyfin integrations
- Scheduled playlist syncing
- Folder watching
- Artist subscriptions
- Telegram and Discord notifications
- Mobile companion app

## Responsible use

Track Ripper Pro is intended for media you are legally entitled to download, convert, and store. Respect copyright, platform terms, artist rights, and local law.

## License

Track Ripper Pro is open-sourced under the [MIT license](https://opensource.org/licenses/MIT).
