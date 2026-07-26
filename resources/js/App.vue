<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Activity, AlertCircle, Archive, ArrowDownToLine, Clock3, Disc3, Download, LayoutDashboard, ListMusic, Music2, RefreshCw, Settings2, Sparkles, X, ChevronRight } from 'lucide-vue-next';

type QueueItem = { id: number; title: string; artist: string; status: string; progress: number; score: number | null };
type FailedItem = { id: number; title: string; artist: string; error_message: string | null; retry_count: number; updated_at: string | null };
type Dashboard = { stats: { downloaded_today: number; current_downloads: number; queue_length: number; failed_downloads: number }; queue: QueueItem[]; failed: FailedItem[]; completed: Array<{ id: number; title: string; artist: string; completed_at: string | null }>; recent_playlists: Array<{ id: number; name: string; owner_name: string | null; artwork_url: string | null; track_count: number }> };
type PlaylistDetail = { id: number; name: string; owner_name: string | null; artwork_url: string | null; track_count: number; last_synced_at: string | null; tracks: Array<{ id: number; title: string; artists: string[]; album: string | null; download: { id: number; status: string; progress: number; file_path: string | null } | null }> };
type View = 'overview' | 'import' | 'queue' | 'completed' | 'settings';

const dashboard = ref<Dashboard>({ stats: { downloaded_today: 0, current_downloads: 0, queue_length: 0, failed_downloads: 0 }, queue: [], failed: [], completed: [], recent_playlists: [] });
const activeView = ref<View>('overview');
const loading = ref(true);
const importing = ref(false);
const showImport = ref(false);
const playlistUrl = ref('');
const importError = ref('');
const importSuccess = ref('');
const actionError = ref('');
const liveError = ref('');
const syncSuccess = ref('');
const selectedPlaylist = ref<PlaylistDetail | null>(null);
const playlistLoading = ref(false);
const syncingPlaylistId = ref<number | null>(null);
const retryingFailedPlaylistId = ref<number | null>(null);
const lastUpdated = ref<Date | null>(null);
const refreshing = ref(false);
const retryingDownloadId = ref<number | null>(null);
const exportingPlaylist = ref(false);
let timer: number | undefined;

const statusLabel = (status: string) => status.replaceAll('_', ' ');
const activeQueue = computed(() => dashboard.value.queue.slice(0, 5));
const queueLiveLabel = computed(() => dashboard.value.stats.queue_length ? 'Live · updating every 1.2s' : 'Live · watching for new work');
const playlistExportReady = computed(() => selectedPlaylist.value !== null && selectedPlaylist.value.tracks.length > 0 && selectedPlaylist.value.tracks.every((track) => ['completed', 'failed'].includes(track.download?.status ?? 'pending')));
const playlistHasFailedTracks = computed(() => selectedPlaylist.value?.tracks.some((track) => track.download?.status === 'failed') ?? false);
const pageHeading = computed(() => ({ overview: 'Good evening.', import: 'Import playlist', queue: 'Download queue', completed: 'Completed downloads', settings: 'Settings' })[activeView.value]);
const pageDescription = computed(() => ({ overview: 'Your music pipeline, at a glance.', import: 'Bring in a shared Spotify playlist and start the download pipeline.', queue: 'Monitor every track as it moves through the download pipeline.', completed: 'Your finished music files, ready for Apple Music.', settings: 'Configure the library and download engine.' })[activeView.value]);

function navClass(view: View) {
    return activeView.value === view
        ? 'flex w-full items-center gap-3 rounded-xl bg-white/[0.08] px-3 py-2.5 text-left text-white'
        : 'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-zinc-400 transition hover:bg-white/[0.05] hover:text-white';
}

function openView(view: View) {
    activeView.value = view;
    showImport.value = view === 'import';
    actionError.value = '';
    syncSuccess.value = '';
}

async function refresh() {
    if (refreshing.value) return;
    refreshing.value = true;
    try {
        const response = await fetch('/api/dashboard', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Dashboard request failed');
        dashboard.value = await response.json();
        lastUpdated.value = new Date();
        liveError.value = '';
    } catch (error) {
        liveError.value = error instanceof Error ? error.message : 'Live queue updates are temporarily unavailable.';
    } finally {
        loading.value = false;
        refreshing.value = false;
        if (timer) window.clearTimeout(timer);
        timer = window.setTimeout(refresh, dashboard.value.stats.queue_length ? 1200 : 5000);
    }
}

async function importPlaylist() {
    importing.value = true;
    importError.value = '';
    importSuccess.value = '';
    try {
        const response = await fetch('/api/imports', { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' }, body: JSON.stringify({ url: playlistUrl.value }) });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Playlist import failed.');
        importSuccess.value = `${body.playlist.name} imported. ${body.added_count ?? body.playlist.track_count} tracks are now entering the queue.`;
        playlistUrl.value = '';
        showImport.value = false;
        await refresh();
    } catch (error) { importError.value = error instanceof Error ? error.message : 'Playlist import failed.'; }
    finally { importing.value = false; }
}

async function queueAction(url: string) {
    actionError.value = '';
    try {
        const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Queue action failed.');
        await refresh();
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Queue action failed.'; }
}

async function retryDownload(id: number): Promise<void> {
    if (retryingDownloadId.value === id) return;
    retryingDownloadId.value = id;
    actionError.value = '';
    try {
        const response = await fetch(`/api/downloads/${id}/retry`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Download could not be retried.');
        await refresh();
        if (selectedPlaylist.value) await openPlaylist(selectedPlaylist.value.id);
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Download could not be retried.'; }
    finally { retryingDownloadId.value = null; }
}

async function openPlaylist(id: number) {
    playlistLoading.value = true;
    try { const response = await fetch(`/api/playlists/${id}`, { headers: { Accept: 'application/json' } }); if (!response.ok) throw new Error('Playlist could not be loaded.'); selectedPlaylist.value = (await response.json()).playlist; }
    catch (error) { actionError.value = error instanceof Error ? error.message : 'Playlist could not be loaded.'; }
    finally { playlistLoading.value = false; }
}

async function syncPlaylist(id: number) {
    syncingPlaylistId.value = id;
    actionError.value = '';
    syncSuccess.value = '';
    try {
        const response = await fetch(`/api/playlists/${id}/sync`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Playlist sync failed.');
        selectedPlaylist.value = body.playlist;
        syncSuccess.value = body.added_count
            ? `${body.added_count} new ${body.added_count === 1 ? 'track was' : 'tracks were'} added and queued.`
            : 'Playlist is already up to date.';
        await refresh();
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Playlist sync failed.'; }
    finally { syncingPlaylistId.value = null; }
}

async function exportPlaylist(): Promise<void> {
    if (!selectedPlaylist.value || !playlistExportReady.value || exportingPlaylist.value) return;

    exportingPlaylist.value = true;
    actionError.value = '';
    try {
        const response = await fetch(`/api/playlists/${selectedPlaylist.value.id}/m3u8`, { headers: { Accept: 'audio/x-mpegurl' } });
        if (!response.ok) throw new Error((await response.text()) || 'Playlist export is not ready.');
        const blob = await response.blob();
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `${selectedPlaylist.value.name.replace(/[^a-z0-9_-]+/gi, '-').replace(/^-|-$/g, '') || 'playlist'}.m3u8`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Playlist export failed.'; }
    finally { exportingPlaylist.value = false; }
}

async function retryFailedPlaylist(): Promise<void> {
    if (!selectedPlaylist.value || !playlistHasFailedTracks.value || retryingFailedPlaylistId.value) return;

    retryingFailedPlaylistId.value = selectedPlaylist.value.id;
    actionError.value = '';
    syncSuccess.value = '';
    try {
        const response = await fetch(`/api/playlists/${selectedPlaylist.value.id}/retry-failed`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Failed tracks could not be queued.');
        syncSuccess.value = body.message;
        await refresh();
        await openPlaylist(selectedPlaylist.value.id);
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Failed tracks could not be queued.'; }
    finally { retryingFailedPlaylistId.value = null; }
}

onMounted(() => { refresh(); });
onUnmounted(() => { if (timer) window.clearTimeout(timer); });
</script>

<template>
    <div class="min-h-screen bg-[radial-gradient(circle_at_top_right,_rgba(81,60,180,0.18),_transparent_34%),#09090b]">
        <aside class="fixed inset-y-0 left-0 hidden w-64 border-r border-white/[0.07] bg-black/20 px-4 py-6 lg:block">
            <div class="mb-10 flex items-center gap-3 px-3"><div class="grid size-9 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-500/20"><Music2 :size="19" /></div><div><p class="font-semibold tracking-tight">Track Ripper</p><p class="text-[11px] text-zinc-500">PRO LIBRARY</p></div></div>
            <nav class="space-y-1 text-sm" aria-label="Primary navigation">
                <button type="button" :class="navClass('overview')" @click="openView('overview')"><LayoutDashboard :size="17" class="text-violet-300" /> Overview</button>
                <button type="button" :class="navClass('import')" @click="openView('import')"><ArrowDownToLine :size="17" /> Import playlist</button>
                <button type="button" :class="navClass('queue')" @click="openView('queue')"><ListMusic :size="17" /> Download queue</button>
                <button type="button" :class="navClass('completed')" @click="openView('completed')"><Archive :size="17" /> Completed</button>
            </nav>
            <div class="absolute inset-x-4 bottom-6"><button type="button" :class="`${navClass('settings')} text-sm text-zinc-500`" @click="openView('settings')"><Settings2 :size="17" /> Settings</button></div>
        </aside>

        <main class="mx-auto min-h-screen max-w-7xl px-5 py-6 lg:ml-64 lg:px-10 lg:py-10">
            <header class="mb-9 flex items-start justify-between"><div><p class="mb-2 text-xs font-medium uppercase tracking-[0.22em] text-violet-300">Library control center</p><h1 class="text-3xl font-semibold tracking-tight text-white">{{ pageHeading }}</h1><p class="mt-2 text-sm text-zinc-500">{{ pageDescription }}</p></div><div class="flex gap-2"><button v-if="activeView !== 'import'" class="rounded-xl bg-violet-500 px-4 py-2.5 text-sm font-medium text-white shadow-lg shadow-violet-500/20 transition hover:bg-violet-400" @click="openView('import')"><ArrowDownToLine :size="16" class="mr-2 inline" />Import playlist</button><button class="rounded-xl border border-white/10 bg-white/[0.04] p-2.5 text-zinc-400 hover:bg-white/[0.08] hover:text-white" title="Refresh dashboard" @click="refresh"><RefreshCw :size="17" :class="loading || refreshing ? 'animate-spin' : ''" /></button></div></header>
            <div v-if="importSuccess" class="mb-5 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">{{ importSuccess }}</div>
            <div v-if="liveError" class="mb-5 rounded-xl border border-amber-400/20 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">{{ liveError }} Retrying automatically.</div>
            <div v-if="activeView === 'import'" class="mb-5 rounded-2xl border border-violet-400/20 bg-violet-400/[0.07] p-5"><div class="mb-4 flex items-start justify-between"><div><h2 class="font-medium text-white">Import a Spotify playlist</h2><p class="mt-1 text-xs text-zinc-400">Use a shared playlist link. No Spotify API credentials are required.</p></div><button type="button" class="text-zinc-500 hover:text-white" aria-label="Close import view" @click="openView('overview')">×</button></div><form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="importPlaylist"><input v-model="playlistUrl" required type="url" placeholder="https://open.spotify.com/playlist/..." class="min-w-0 flex-1 rounded-xl border border-white/10 bg-black/20 px-4 py-3 text-sm text-white outline-none placeholder:text-zinc-600 focus:border-violet-400/60" /><button type="submit" :disabled="importing" class="rounded-xl bg-white px-5 py-3 text-sm font-medium text-zinc-900 disabled:cursor-wait disabled:opacity-60">{{ importing ? 'Reading playlist…' : 'Start import' }}</button></form><p v-if="importError" class="mt-3 text-xs text-rose-300">{{ importError }}</p></div>
            <section v-else-if="activeView === 'queue'" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-center justify-between"><div><h2 class="font-medium text-white">Download queue</h2><p class="mt-1 text-xs text-zinc-500">Every track is processed independently.</p></div><button v-if="dashboard.stats.queue_length" type="button" class="text-xs text-zinc-500 hover:text-rose-300" @click="queueAction('/api/queue/cancel-remaining')">Cancel remaining</button></div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div v-if="!dashboard.queue.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">Your queue is clear.</div><div v-else class="space-y-5"><div v-for="item in dashboard.queue" :key="item.id" class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><div class="mb-2 flex items-center justify-between gap-4"><div class="min-w-0"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><div class="flex shrink-0 items-center gap-3"><span class="text-xs capitalize text-zinc-500">{{ statusLabel(item.status) }}</span><button v-if="item.status === 'pending' || item.status === 'searching'" type="button" class="text-zinc-600 hover:text-rose-300" title="Cancel" @click="queueAction(`/api/downloads/${item.id}/cancel`)"><X :size="14" /></button></div></div><div class="h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400 transition-all" :style="{ width: `${Math.max(item.progress, item.status === 'pending' ? 4 : 0)}%` }"></div></div></div></div><div v-if="dashboard.failed.length" class="mt-8 border-t border-white/[0.07] pt-6"><div class="mb-4"><h3 class="font-medium text-white">Failed downloads</h3><p class="mt-1 text-xs text-zinc-500">Retry an individual track after fixing the underlying issue.</p></div><div class="space-y-3"><div v-for="item in dashboard.failed" :key="item.id" class="flex items-center gap-4 rounded-xl border border-rose-400/10 bg-rose-400/[0.04] p-4"><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p><p v-if="item.error_message" class="mt-1 truncate text-xs text-rose-300" :title="item.error_message">{{ item.error_message }}</p></div><button type="button" class="flex shrink-0 items-center gap-2 rounded-lg border border-violet-400/20 bg-violet-400/10 px-3 py-2 text-xs text-violet-200 transition hover:bg-violet-400/20 disabled:cursor-wait disabled:opacity-60" :disabled="retryingDownloadId === item.id" @click="retryDownload(item.id)"><RefreshCw :size="13" :class="retryingDownloadId === item.id ? 'animate-spin' : ''" />{{ retryingDownloadId === item.id ? 'Retrying…' : 'Retry' }}</button></div></div></div></section>
            <section v-else-if="activeView === 'completed'" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6"><h2 class="font-medium text-white">Completed downloads</h2><p class="mt-1 text-xs text-zinc-500">Finished files in your configured music library.</p></div><div v-if="!dashboard.completed.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">No completed downloads yet.</div><div v-else class="divide-y divide-white/[0.06]"><div v-for="item in dashboard.completed" :key="item.id" class="flex items-center gap-4 py-4"><div class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-400/10 text-emerald-300"><Archive :size="16" /></div><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><span class="text-xs text-zinc-600">Ready</span></div></div></section>
            <section v-else-if="activeView === 'settings'" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6"><h2 class="font-medium text-white">Settings</h2><p class="mt-1 text-xs text-zinc-500">Download preferences for this local library.</p></div><div class="grid gap-4 sm:grid-cols-2"><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Audio quality</p><p class="mt-2 text-sm text-zinc-200">Highest available MP3 bitrate</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Duplicate protection</p><p class="mt-2 text-sm text-emerald-300">Enabled</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Spotify access</p><p class="mt-2 text-sm text-zinc-200">Shared playlist links</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Processing engine</p><p class="mt-2 text-sm text-zinc-200">yt-dlp + FFmpeg</p></div></div></section>
            <template v-if="activeView === 'overview'">
            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="card in [{label:'Downloaded today',value:dashboard.stats.downloaded_today,icon:Download,accent:'text-emerald-300'},{label:'Active downloads',value:dashboard.stats.current_downloads,icon:Activity,accent:'text-violet-300'},{label:'Queue length',value:dashboard.stats.queue_length,icon:Clock3,accent:'text-sky-300'},{label:'Needs attention',value:dashboard.stats.failed_downloads,icon:AlertCircle,accent:'text-amber-300'}]" :key="card.label" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-5"><div class="mb-5 flex items-center justify-between"><span class="text-sm text-zinc-500">{{ card.label }}</span><component :is="card.icon" :size="17" :class="card.accent" /></div><p class="text-3xl font-semibold tracking-tight text-white">{{ card.value }}</p><div class="mt-3 h-1 overflow-hidden rounded-full bg-white/[0.06]"><div class="h-full w-1/3 rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400"></div></div></div>
            </section>

            <section class="mt-8 grid gap-5 xl:grid-cols-[1.45fr_1fr]">
                <div class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-center justify-between"><div><h2 class="font-medium text-white">Live queue</h2><p class="mt-1 text-xs text-zinc-500">{{ queueLiveLabel }}</p></div><div class="flex items-center gap-3"><button v-if="dashboard.stats.queue_length" class="text-xs text-zinc-500 hover:text-rose-300" @click="queueAction('/api/queue/cancel-remaining')">Cancel remaining</button><span class="flex items-center gap-2 text-xs text-emerald-300"><span class="size-1.5 animate-pulse rounded-full bg-emerald-300"></span>{{ dashboard.stats.queue_length ? 'Live' : 'Watching' }}</span></div></div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div v-if="!activeQueue.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">Your queue is clear.</div><div v-else class="space-y-4"><div v-for="item in activeQueue" :key="item.id" class="group"><div class="mb-2 flex items-center justify-between gap-4"><div class="min-w-0"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><div class="flex shrink-0 items-center gap-3"><span class="text-xs capitalize text-zinc-500">{{ statusLabel(item.status) }}</span><button v-if="item.status === 'pending' || item.status === 'searching'" class="text-zinc-600 opacity-0 transition group-hover:opacity-100 hover:text-rose-300" title="Cancel" @click="queueAction(`/api/downloads/${item.id}/cancel`)"><X :size="14" /></button></div></div><div class="h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400 transition-all" :style="{ width: `${Math.max(item.progress, item.status === 'pending' ? 4 : 0)}%` }"></div></div></div></div></div>
                <div class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-center justify-between"><div><h2 class="font-medium text-white">Recent playlists</h2><p class="mt-1 text-xs text-zinc-500">Your latest imports</p></div><Sparkles :size="17" class="text-violet-300" /></div><div v-if="!dashboard.recent_playlists.length" class="text-sm text-zinc-500">No playlists imported yet.</div><div v-else class="space-y-4"><button v-for="playlist in dashboard.recent_playlists" :key="playlist.id" class="group flex w-full items-center gap-3 text-left" @click="openPlaylist(playlist.id)"><div class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg bg-white/[0.08]"><img v-if="playlist.artwork_url" :src="playlist.artwork_url" class="size-full object-cover" /><Disc3 v-else :size="17" class="text-zinc-500" /></div><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ playlist.name }}</p><p class="text-xs text-zinc-500">{{ playlist.track_count }} tracks<span v-if="playlist.owner_name"> · {{ playlist.owner_name }}</span></p></div><ChevronRight :size="15" class="text-zinc-700 transition group-hover:translate-x-0.5 group-hover:text-zinc-300" /></button></div></div>
            </section>
            <section v-if="selectedPlaylist" class="mt-5 rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-5 flex items-start justify-between gap-4"><div><p class="mb-1 text-xs uppercase tracking-[0.18em] text-violet-300">Playlist details</p><h2 class="text-xl font-medium text-white">{{ selectedPlaylist.name }}</h2><p class="mt-1 text-xs text-zinc-500">{{ selectedPlaylist.tracks.length }} tracks<span v-if="selectedPlaylist.owner_name"> · {{ selectedPlaylist.owner_name }}</span></p></div><div class="flex shrink-0 items-center gap-2"><button type="button" class="flex items-center gap-2 rounded-lg border border-emerald-400/20 bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200 transition hover:bg-emerald-400/20 disabled:cursor-not-allowed disabled:opacity-40" :disabled="!playlistExportReady || exportingPlaylist" :title="playlistExportReady ? 'Download an ordered M3U8 playlist file' : 'Available when every track has completed or failed'" @click="exportPlaylist"><Download :size="14" />{{ exportingPlaylist ? 'Preparing…' : 'Export .m3u8' }}</button><button type="button" class="flex items-center gap-2 rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-xs text-amber-200 transition hover:bg-amber-400/20 disabled:cursor-not-allowed disabled:opacity-40" :disabled="!playlistHasFailedTracks || retryingFailedPlaylistId === selectedPlaylist.id" :title="playlistHasFailedTracks ? 'Queue every failed track in this playlist' : 'No failed tracks to retry'" @click="retryFailedPlaylist"><RefreshCw :size="14" :class="retryingFailedPlaylistId === selectedPlaylist.id ? 'animate-spin' : ''" />{{ retryingFailedPlaylistId === selectedPlaylist.id ? 'Retrying…' : 'Retry failed' }}</button><button type="button" class="flex items-center gap-2 rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-xs text-zinc-300 transition hover:bg-white/[0.08] hover:text-white disabled:cursor-wait disabled:opacity-60" :disabled="syncingPlaylistId === selectedPlaylist.id" @click="syncPlaylist(selectedPlaylist.id)"><RefreshCw :size="14" :class="syncingPlaylistId === selectedPlaylist.id ? 'animate-spin' : ''" />{{ syncingPlaylistId === selectedPlaylist.id ? 'Syncing…' : 'Sync playlist' }}</button><button type="button" class="text-zinc-500 hover:text-white" aria-label="Close playlist details" @click="selectedPlaylist = null"><X :size="17" /></button></div></div><div v-if="syncSuccess" class="mb-4 rounded-lg bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200">{{ syncSuccess }}</div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div class="divide-y divide-white/[0.06]"> <div v-for="(track, index) in selectedPlaylist.tracks" :key="track.id" class="flex items-center gap-3 py-3"><span class="w-5 text-right text-xs text-zinc-600">{{ index + 1 }}</span><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ track.title }}</p><p class="truncate text-xs text-zinc-500">{{ track.artists.join(', ') }}<span v-if="track.album"> · {{ track.album }}</span></p></div><span class="rounded-full bg-white/[0.06] px-2.5 py-1 text-[11px] capitalize text-zinc-400">{{ statusLabel(track.download?.status ?? 'pending') }}</span><span v-if="track.download?.status === 'completed'" class="text-xs text-emerald-300">Ready</span><button v-if="track.download?.status === 'failed'" type="button" class="flex items-center gap-1 text-xs text-violet-300 hover:text-violet-200 disabled:cursor-wait disabled:opacity-60" :disabled="retryingDownloadId === track.download.id" @click="retryDownload(track.download.id)"><RefreshCw :size="13" :class="retryingDownloadId === track.download.id ? 'animate-spin' : ''" />Retry</button></div></div></section>
            </template>
            <p v-if="lastUpdated" class="mt-6 text-right text-[11px] text-zinc-600">Last synced {{ lastUpdated.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</p>
        </main>
    </div>
</template>
