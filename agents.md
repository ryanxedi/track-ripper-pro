# Track Ripper Pro

## Project

Build a modern Laravel 13 application that lets users supply Spotify playlist, album, and future single-track URLs, then downloads the highest-quality audio for each song into a local music library with professional metadata, artwork, duplicate protection, and clean filenames. The finished product must feel like a polished desktop application rather than a proof of concept.

## Technology Stack

- Backend: Laravel 13, PHP 8.4+, SQLite in development, MySQL/PostgreSQL in production, Laravel Queues, Horizon, Scheduler, Cache, Events, Policies, and Broadcasting where useful.
- Frontend: Vue 3, Vite, TypeScript, Tailwind CSS, shadcn-vue, and Lucide icons.
- Visual direction: Linear, Spotify Desktop, and Raycast. Avoid generic admin dashboards.

## Core Workflow

1. Accept a Spotify URL and read its playlist or album tracks.
2. Retrieve Spotify metadata and cache API responses where sensible.
3. Search YouTube using multiple intelligent query combinations.
4. Score multiple candidates and select the best match, recording the score and reasons.
5. Queue every track independently; use yt-dlp and FFmpeg to download and convert to MP3.
6. Prefer 320kbps and the highest available bitrate without unnecessary recompression.
7. Apply complete ID3 metadata and embed album artwork.
8. Generate safe, configurable filenames and folder paths, then move files into the configured library.
9. Track completed downloads and prevent duplicates unless the user explicitly overrides protection.

## Architecture

Use clean architecture and keep controllers thin. Separate responsibilities into Services, Actions, Jobs, DTOs, Models, Policies, Events, and Listeners. Business logic belongs in services, long-running work belongs in queued jobs, and dependency injection plus strong typing should be used throughout.

Create a `DownloadProvider` interface so providers can be added later. Implement YouTube first; keep SoundCloud, Bandcamp, and Local Library extensible future providers.

## Spotify Integration

Use the Spotify Web API. Store Spotify Track ID, name, artists, album, album artist, track number, disc number, release date, duration, genres when available, ISRC, explicit flag, artwork URLs, and source URLs.

## YouTube Candidate Ranking

Search combinations such as Artist + Title, Official Audio, Topic, Album, and Lyrics. Score candidates using official artist channels, Topic, VEVO, duration proximity, artist/title/album matches, and penalties for live, cover, karaoke, nightcore, bass boosted, slowed, reverb, remix, chipmunk, 8D, and fan-edit results. Select the highest score and expose the reasoning to users.

## Metadata and Files

Populate Title, Artist, Album, Album Artist, Track Number, Disc Number, Year, Genre, Composer when available, Comment, ISRC, Spotify URL, copyright when available, and embedded artwork. Support configurable templates such as:

- `{artist} - {title}.mp3`
- `{album}/{track:02} - {title}.mp3`
- `{artist}/{album}/{track:02} {title}.mp3`

Remove illegal filename characters and support Windows, Linux, and macOS. Detect duplicates by Spotify Track ID, ISRC, filename, and eventually audio fingerprint. Allow explicit override.

## Queue Pipeline

Each track progresses through: Pending → Spotify Metadata → Searching → Candidate Ranking → Downloading → Converting → Tagging → Artwork → Moving File → Completed. Failures retry automatically; permanent failures must show detailed errors in the UI.

## User Interface

Pages: Dashboard, Import Playlist, Playlist Details, Download Queue, Completed Downloads, Settings, and Logs.

The Dashboard should show tracks downloaded today, current downloads, queue length, failures, recent playlists, download speed, and storage used. Playlist views should show artwork, track lists, status badges, progress bars, per-track retry, bulk retry, cancellation, status filtering, and search. The queue must live-update with status icons, progress, ETA, and speed.

Settings should cover Spotify credentials, library and temporary folders, concurrency, audio quality, filename and folder templates, artwork size, retry count, FFmpeg and yt-dlp locations, and theme.

## Logging and Security

Record every stage in the database: Spotify requests, search queries, candidate scores, chosen video, download/conversion durations, metadata writes, errors, and retries. Validate all input, never execute shell commands with unsanitised input, escape paths correctly, and avoid exposing filesystem locations unnecessarily.

## Extensibility

Keep the architecture ready for Plex, Jellyfin, MusicBrainz, Discogs, lyrics and synchronized lyrics, FLAC/AAC/WAV output, automatic syncing, scheduled imports, folder watching, RSS playlists, artist subscriptions, Telegram/Discord notifications, and a mobile app.

## Coding Standards

Follow Laravel conventions. Prefer expressive code over clever code. Keep methods small, avoid duplicated logic, use reusable services and dependency injection, and prioritise maintainability over speed. Build incrementally in small, reviewable commits. Do not use placeholder code where complete implementations are practical.

Before implementing each major subsystem, briefly explain the proposed approach and trade-offs. Avoid unnecessary dependencies when Laravel or the existing stack provides a robust solution.

## Testing

Create feature and unit tests for Spotify parsing, playlist importing, YouTube candidate scoring, metadata generation, filename generation, duplicate detection, queue processing, settings, and services. Aim for high automated test coverage.

## User Experience

The application should feel premium: subtle animations, real-time progress, clear actionable errors, and an interface requiring almost no documentation.
