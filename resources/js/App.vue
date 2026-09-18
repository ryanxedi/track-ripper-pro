<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { Activity, AlertCircle, Archive, ArrowDownToLine, Clock3, Disc3, Download, LayoutDashboard, Music2, RefreshCw, Settings2, Sparkles, X, ChevronRight } from 'lucide-vue-next';

type QueueItem = { id: number; title: string; artist: string; status: string; progress: number; score: number | null };
type FailedItem = { id: number; title: string; artist: string; error_message: string | null; retry_count: number; updated_at: string | null };
type YouTubeAuth = { ready: boolean; source: string; message: string };
type Dashboard = { stats: { downloaded_today: number; current_downloads: number; queue_length: number; failed_downloads: number }; worker: { running: boolean; last_heartbeat: string | null; can_start: boolean; active_workers: number; desired_workers: number }; youtube_auth: YouTubeAuth; queue: QueueItem[]; failed: FailedItem[]; completed: Array<{ id: number; title: string; artist: string; completed_at: string | null }>; recent_playlists: Array<{ id: number; name: string; owner_name: string | null; artwork_url: string | null; track_count: number }> };
type PlaylistDetail = { id: number; name: string; owner_name: string | null; artwork_url: string | null; track_count: number; last_synced_at: string | null; tracks: Array<{ id: number; title: string; artists: string[]; album: string | null; download: { id: number; status: string; progress: number; file_path: string | null } | null }> };
type View = 'overview' | 'settings';

const dashboard = ref<Dashboard>({ stats: { downloaded_today: 0, current_downloads: 0, queue_length: 0, failed_downloads: 0 }, worker: { running: false, last_heartbeat: null, can_start: false, active_workers: 0, desired_workers: 3 }, youtube_auth: { ready: true, source: '', message: '' }, queue: [], failed: [], completed: [], recent_playlists: [] });
const activeView = ref<View>('overview');
const loading = ref(true);
const importing = ref(false);
const importSection = ref<HTMLElement | null>(null);
const playlistUrl = ref('');
const importError = ref('');
const importSuccess = ref('');
const actionError = ref('');
const actionSuccess = ref('');
const liveError = ref('');
const syncSuccess = ref('');
const selectedPlaylist = ref<PlaylistDetail | null>(null);
const playlistLoading = ref(false);
const syncingPlaylistId = ref<number | null>(null);
const retryingFailedPlaylistId = ref<number | null>(null);
const lastUpdated = ref<Date | null>(null);
const refreshing = ref(false);
const retryingDownloadId = ref<number | null>(null);
const startingWorker = ref(false);
const retryingAllFailed = ref(false);
const showYouTubeAuth = ref(false);
const checkingYouTubeAuth = ref(false);
const exportingPlaylist = ref(false);
let timer: number | undefined;
let youtubeAuthTimer: number | undefined;

const statusLabel = (status: string) => status.replaceAll('_', ' ');
const activeQueue = computed(() => dashboard.value.queue.slice(0, 5));
const activeDownloadCount = computed(() => dashboard.value.queue.filter((item) => item.status !== 'pending').length);
const waitingDownloadCount = computed(() => dashboard.value.queue.filter((item) => item.status === 'pending').length);
const processableTrackCount = computed(() => dashboard.value.completed.length + dashboard.value.failed.length + dashboard.value.queue.length);
const effectiveCompletedTracks = computed(() => dashboard.value.completed.length + dashboard.value.queue.reduce((total, item) => total + (item.progress / 100), 0));
const overallProgress = computed(() => processableTrackCount.value ? Math.round((effectiveCompletedTracks.value / processableTrackCount.value) * 100) : 0);
const overallProgressLabel = computed(() => processableTrackCount.value ? `${overallProgress.value}% through · ${dashboard.value.completed.length} of ${processableTrackCount.value} finished` : 'No tracks waiting');
const queueLiveLabel = computed(() => dashboard.value.stats.queue_length ? 'Live · updating every 1.2s' : 'Live · watching for new work');
const workersToStart = computed(() => Math.max(0, dashboard.value.worker.desired_workers - dashboard.value.worker.active_workers));
const workerStartLabel = computed(() => workersToStart.value === 1 ? 'Start 1 worker' : `Start ${workersToStart.value} workers`);
const playlistExportReady = computed(() => selectedPlaylist.value !== null && selectedPlaylist.value.tracks.length > 0 && selectedPlaylist.value.tracks.every((track) => ['completed', 'failed'].includes(track.download?.status ?? 'pending')));
const playlistHasFailedTracks = computed(() => selectedPlaylist.value?.tracks.some((track) => track.download?.status === 'failed') ?? false);
const pageHeading = computed(() => ({ overview: 'Your music library.', settings: 'Settings' })[activeView.value]);
const pageDescription = computed(() => ({ overview: 'Import, monitor, and find finished downloads in one place.', settings: 'Configure the library and download engine.' })[activeView.value]);

function downloadProgressLabel(item: QueueItem): string {
    return item.status === 'downloading' ? `${Math.round(item.progress)}% downloaded` : statusLabel(item.status);
}

function navClass(view: View) {
    return activeView.value === view
        ? 'flex w-full items-center gap-3 rounded-xl bg-white/[0.08] px-3 py-2.5 text-left text-white'
        : 'flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-zinc-400 transition hover:bg-white/[0.05] hover:text-white';
}

function openView(view: View) {
    activeView.value = view;
    actionError.value = '';
    actionSuccess.value = '';
    syncSuccess.value = '';
}

function scrollToImport(): void {
    if (activeView.value !== 'overview') activeView.value = 'overview';
    nextTick(() => importSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
}

function scrollToCompleted(): void {
    document.getElementById('completed-downloads')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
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

async function startWorker(): Promise<void> {
    if (startingWorker.value || workersToStart.value === 0 || !dashboard.value.worker.can_start) return;

    startingWorker.value = true;
    actionError.value = '';
    try {
        const response = await fetch('/api/worker/start', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'The queue worker could not be started.');
        actionError.value = '';
        await new Promise((resolve) => window.setTimeout(resolve, 1000));
        await refresh();
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'The queue worker could not be started.'; }
    finally { startingWorker.value = false; }
}

async function checkYouTubeAuth(): Promise<void> {
    if (checkingYouTubeAuth.value) return;

    checkingYouTubeAuth.value = true;
    try {
        const response = await fetch('/api/youtube-auth/status?refresh=1', { headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('YouTube sign-in could not be checked.');
        const body = await response.json();
        dashboard.value.youtube_auth = body.youtube_auth;
        if (body.youtube_auth.ready) showYouTubeAuth.value = false;
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'YouTube sign-in could not be checked.'; }
    finally { checkingYouTubeAuth.value = false; }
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

async function retryAllFailed(): Promise<void> {
    if (retryingAllFailed.value || !dashboard.value.failed.length) return;

    retryingAllFailed.value = true;
    actionError.value = '';
    actionSuccess.value = '';
    try {
        const response = await fetch('/api/queue/retry-failed', { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' } });
        const body = await response.json();
        if (!response.ok) throw new Error(body.message ?? 'Failed downloads could not be retried.');
        actionSuccess.value = body.message;
        await refresh();
    } catch (error) { actionError.value = error instanceof Error ? error.message : 'Failed downloads could not be retried.'; }
    finally { retryingAllFailed.value = false; }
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

watch(showYouTubeAuth, (visible) => {
    if (youtubeAuthTimer) window.clearInterval(youtubeAuthTimer);
    if (visible) {
        checkYouTubeAuth();
        youtubeAuthTimer = window.setInterval(checkYouTubeAuth, 30000);
    }
});

onMounted(() => { refresh(); checkYouTubeAuth(); });
onUnmounted(() => {
    if (timer) window.clearTimeout(timer);
    if (youtubeAuthTimer) window.clearInterval(youtubeAuthTimer);
});
</script>

<template>
    <div class="min-h-screen bg-[radial-gradient(circle_at_top_right,_rgba(81,60,180,0.18),_transparent_34%),#09090b]">
        <aside class="fixed inset-y-0 left-0 hidden w-64 border-r border-white/[0.07] bg-black/20 px-4 py-6 lg:block">
            <div class="mb-10 flex items-center gap-3 px-3"><div class="grid size-9 place-items-center rounded-xl bg-violet-500 text-white shadow-lg shadow-violet-500/20"><Music2 :size="19" /></div><div><p class="font-semibold tracking-tight">Track Ripper</p><p class="text-[11px] text-zinc-500">PRO LIBRARY</p></div></div>
            <nav class="space-y-1 text-sm" aria-label="Primary navigation">
                <button type="button" :class="navClass('overview')" @click="openView('overview')"><LayoutDashboard :size="17" class="text-violet-300" /> Music workspace</button>
            </nav>
            <div class="absolute inset-x-4 bottom-6"><button type="button" :class="`${navClass('settings')} text-sm text-zinc-500`" @click="openView('settings')"><Settings2 :size="17" /> Settings</button></div>
        </aside>

        <main class="mx-auto min-h-screen max-w-7xl px-5 py-6 lg:ml-64 lg:px-10 lg:py-10">
            <header class="mb-9 flex items-start justify-between"><div><p class="mb-2 text-xs font-medium uppercase tracking-[0.22em] text-violet-300">Library control center</p><h1 class="text-3xl font-semibold tracking-tight text-white">{{ pageHeading }}</h1><p class="mt-2 text-sm text-zinc-500">{{ pageDescription }}</p></div><div class="flex gap-2"><button v-if="activeView === 'overview'" class="rounded-xl bg-violet-500 px-4 py-2.5 text-sm font-medium text-white shadow-lg shadow-violet-500/20 transition hover:bg-violet-400" @click="scrollToImport"><ArrowDownToLine :size="16" class="mr-2 inline" />Import playlist</button><button class="rounded-xl border border-white/10 bg-white/[0.04] p-2.5 text-zinc-400 hover:bg-white/[0.08] hover:text-white" title="Refresh dashboard" @click="refresh"><RefreshCw :size="17" :class="loading || refreshing ? 'animate-spin' : ''" /></button></div></header>
            <div v-if="importSuccess" class="mb-5 rounded-xl border border-emerald-400/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-200">{{ importSuccess }}</div>
            <div v-if="liveError" class="mb-5 rounded-xl border border-amber-400/20 bg-amber-400/10 px-4 py-3 text-sm text-amber-200">{{ liveError }} Retrying automatically.</div>
            <div v-if="activeView === 'overview' && dashboard.worker.can_start" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-white/[0.07] bg-white/[0.035] px-4 py-3 text-xs"><span :class="dashboard.worker.running ? 'text-emerald-300' : 'text-amber-300'">{{ dashboard.worker.active_workers }} of {{ dashboard.worker.desired_workers }} local workers online</span><button v-if="workersToStart" type="button" class="rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-xs text-amber-200 transition hover:bg-amber-400/20 disabled:cursor-wait disabled:opacity-60" :disabled="startingWorker" @click="startWorker">{{ startingWorker ? 'Starting…' : workerStartLabel }}</button></div>
            <div v-if="!dashboard.youtube_auth.ready" class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-400/20 bg-amber-400/10 px-4 py-3 text-sm text-amber-100"><div><p class="font-medium">YouTube sign-in needs attention</p><p class="mt-1 text-xs text-amber-200/80">Using {{ dashboard.youtube_auth.source }}. {{ dashboard.youtube_auth.message }}</p></div><button type="button" class="rounded-lg border border-amber-300/20 bg-amber-300/10 px-3 py-2 text-xs font-medium text-amber-100 hover:bg-amber-300/20" @click="showYouTubeAuth = true">Fix YouTube sign-in</button></div>
            <div v-if="activeView === 'overview'" ref="importSection" class="mb-5 rounded-2xl border border-violet-400/20 bg-violet-400/[0.07] p-5"><div class="mb-4 flex items-start justify-between"><div><h2 class="font-medium text-white">Import a playlist</h2><p class="mt-1 text-xs text-zinc-400">Use a shared Spotify or YouTube playlist link. No Spotify API credentials are required.</p></div></div><form class="flex flex-col gap-3 sm:flex-row" @submit.prevent="importPlaylist"><input v-model="playlistUrl" required type="url" placeholder="Spotify or YouTube playlist URL" class="min-w-0 flex-1 rounded-xl border border-white/10 bg-black/20 px-4 py-3 text-sm text-white outline-none placeholder:text-zinc-600 focus:border-violet-400/60" /><button type="submit" :disabled="importing" class="rounded-xl bg-white px-5 py-3 text-sm font-medium text-zinc-900 disabled:cursor-wait disabled:opacity-60">{{ importing ? 'Reading playlist…' : 'Start import' }}</button></form><p v-if="importError" class="mt-3 text-xs text-rose-300">{{ importError }}</p></div>
            <section v-if="activeView === 'overview'" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-start justify-between gap-4"><div><h2 class="font-medium text-white">Download queue</h2><p class="mt-1 text-xs text-zinc-500">{{ overallProgressLabel }} · {{ activeDownloadCount }} in progress · {{ waitingDownloadCount }} waiting</p><div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-gradient-to-r from-emerald-400 via-violet-500 to-fuchsia-400 transition-[width] duration-700" :style="{ width: `${overallProgress}%` }"></div></div></div><div class="flex flex-wrap justify-end gap-3"><span class="flex items-center gap-2 text-xs" :class="dashboard.worker.running ? 'text-emerald-300' : 'text-amber-300'"><span class="size-1.5 rounded-full" :class="dashboard.worker.running ? 'bg-emerald-300 animate-pulse' : 'bg-amber-300'"></span>{{ dashboard.worker.running ? 'Worker online' : 'Worker offline' }}</span><button v-if="dashboard.completed.length" type="button" class="text-xs text-emerald-300 hover:text-emerald-200" @click="scrollToCompleted">View {{ dashboard.completed.length }} completed</button><button v-if="dashboard.failed.length" type="button" class="inline-flex min-w-[9.5rem] items-center justify-center gap-1.5 whitespace-nowrap rounded-lg border border-violet-400/20 bg-violet-400/10 px-4 py-2 text-xs text-violet-200 transition hover:bg-violet-400/20 disabled:cursor-wait disabled:opacity-60" :disabled="retryingAllFailed" @click="retryAllFailed"><RefreshCw :size="13" :class="retryingAllFailed ? 'animate-spin' : ''" /> {{ retryingAllFailed ? 'Adding…' : `Retry ${dashboard.failed.length} failed` }}</button><button v-if="!dashboard.worker.running && dashboard.worker.can_start" type="button" class="rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-xs text-amber-200 transition hover:bg-amber-400/20 disabled:cursor-wait disabled:opacity-60" :disabled="startingWorker" @click="startWorker">{{ startingWorker ? 'Starting…' : 'Start worker' }}</button><button v-if="dashboard.stats.queue_length" type="button" class="text-xs text-zinc-500 hover:text-rose-300" @click="queueAction('/api/queue/cancel-remaining')">Cancel remaining</button></div></div><div v-if="actionSuccess" class="mb-4 rounded-lg bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200">{{ actionSuccess }}</div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div v-if="!dashboard.worker.running && dashboard.stats.queue_length" class="mb-4 rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-xs text-amber-200">The queue has work waiting, but no worker heartbeat has been received.</div><div v-if="!dashboard.queue.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">Your queue is clear.</div><div v-else class="space-y-5"><div v-for="item in dashboard.queue" :key="item.id" class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><div class="mb-2 flex items-center justify-between gap-4"><div class="min-w-0"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><div class="flex shrink-0 items-center gap-3"><span class="text-xs capitalize text-zinc-500">{{ downloadProgressLabel(item) }}</span><button v-if="item.status === 'pending' || item.status === 'searching'" type="button" class="text-zinc-600 hover:text-rose-300" title="Cancel" @click="queueAction(`/api/downloads/${item.id}/cancel`)"><X :size="14" /></button></div></div><div class="h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400 transition-[width] duration-500" :style="{ width: `${item.progress}%` }"></div></div></div></div><div v-if="dashboard.failed.length" class="mt-8 border-t border-white/[0.07] pt-6"><div class="mb-4"><h3 class="font-medium text-white">Failed downloads</h3><p class="mt-1 text-xs text-zinc-500">Retry an individual track after fixing the underlying issue.</p></div><div class="space-y-3"><div v-for="item in dashboard.failed" :key="item.id" class="flex items-center gap-4 rounded-xl border border-rose-400/10 bg-rose-400/[0.04] p-4"><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p><p v-if="item.error_message" class="mt-1 truncate text-xs text-rose-300" :title="item.error_message">{{ item.error_message }}</p></div><button type="button" class="flex shrink-0 items-center gap-2 rounded-lg border border-violet-400/20 bg-violet-400/10 px-3 py-2 text-xs text-violet-200 transition hover:bg-violet-400/20 disabled:cursor-wait disabled:opacity-60" :disabled="retryingDownloadId === item.id" @click="retryDownload(item.id)"><RefreshCw :size="13" :class="retryingDownloadId === item.id ? 'animate-spin' : ''" />{{ retryingDownloadId === item.id ? 'Retrying…' : 'Retry' }}</button></div></div></div></section>
            <section id="completed-downloads" v-if="activeView === 'overview'" class="mt-5 rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6"><h2 class="font-medium text-white">Completed downloads</h2><p class="mt-1 text-xs text-zinc-500">Finished files in your configured music library.</p></div><div v-if="!dashboard.completed.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">No completed downloads yet.</div><div v-else class="divide-y divide-white/[0.06]"><div v-for="item in dashboard.completed" :key="item.id" class="flex items-center gap-4 py-4"><div class="grid size-9 shrink-0 place-items-center rounded-lg bg-emerald-400/10 text-emerald-300"><Archive :size="16" /></div><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><span class="text-xs text-zinc-600">Ready</span></div></div></section>
            <section v-if="activeView === 'settings'" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6"><h2 class="font-medium text-white">Settings</h2><p class="mt-1 text-xs text-zinc-500">Download preferences for this local library.</p></div><div class="grid gap-4 sm:grid-cols-2"><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Audio quality</p><p class="mt-2 text-sm text-zinc-200">Highest available MP3 bitrate</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Duplicate protection</p><p class="mt-2 text-sm text-emerald-300">Enabled</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Spotify access</p><p class="mt-2 text-sm text-zinc-200">Shared playlist links</p></div><div class="rounded-xl border border-white/[0.06] bg-black/10 p-4"><p class="text-xs uppercase tracking-[0.16em] text-zinc-600">Processing engine</p><p class="mt-2 text-sm text-zinc-200">yt-dlp + FFmpeg</p></div></div></section>
            <template v-if="activeView === 'overview'">
            <section class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="card in [{label:'Downloaded today',value:dashboard.stats.downloaded_today,icon:Download,accent:'text-emerald-300'},{label:'Active downloads',value:dashboard.stats.current_downloads,icon:Activity,accent:'text-violet-300'},{label:'Queue length',value:dashboard.stats.queue_length,icon:Clock3,accent:'text-sky-300'},{label:'Needs attention',value:dashboard.stats.failed_downloads,icon:AlertCircle,accent:'text-amber-300'}]" :key="card.label" class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-5"><div class="mb-5 flex items-center justify-between"><span class="text-sm text-zinc-500">{{ card.label }}</span><component :is="card.icon" :size="17" :class="card.accent" /></div><p class="text-3xl font-semibold tracking-tight text-white">{{ card.value }}</p><div class="mt-3 h-1 overflow-hidden rounded-full bg-white/[0.06]"><div class="h-full w-1/3 rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400"></div></div></div>
            </section>

            <section class="mt-8 grid gap-5 xl:grid-cols-[1.45fr_1fr]">
                <div class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-center justify-between"><div><h2 class="font-medium text-white">Live queue</h2><p class="mt-1 text-xs text-zinc-500">{{ queueLiveLabel }}</p></div><div class="flex items-center gap-3"><button v-if="dashboard.stats.queue_length" class="text-xs text-zinc-500 hover:text-rose-300" @click="queueAction('/api/queue/cancel-remaining')">Cancel remaining</button><span class="flex items-center gap-2 text-xs text-emerald-300"><span class="size-1.5 animate-pulse rounded-full bg-emerald-300"></span>{{ dashboard.stats.queue_length ? 'Live' : 'Watching' }}</span></div></div><div v-if="actionSuccess" class="mb-4 rounded-lg bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200">{{ actionSuccess }}</div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div v-if="!activeQueue.length" class="grid place-items-center rounded-xl border border-dashed border-white/10 py-14 text-sm text-zinc-500">Your queue is clear.</div><div v-else class="space-y-4"><div v-for="item in activeQueue" :key="item.id" class="group"><div class="mb-2 flex items-center justify-between gap-4"><div class="min-w-0"><p class="truncate text-sm text-zinc-200">{{ item.title }}</p><p class="truncate text-xs text-zinc-500">{{ item.artist }}</p></div><div class="flex shrink-0 items-center gap-3"><span class="text-xs capitalize text-zinc-500">{{ downloadProgressLabel(item) }}</span><button v-if="item.status === 'pending' || item.status === 'searching'" class="text-zinc-600 opacity-0 transition group-hover:opacity-100 hover:text-rose-300" title="Cancel" @click="queueAction(`/api/downloads/${item.id}/cancel`)"><X :size="14" /></button></div></div><div class="h-1.5 overflow-hidden rounded-full bg-white/[0.07]"><div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400 transition-[width] duration-500" :style="{ width: `${item.progress}%` }"></div></div></div></div></div>
                <div class="rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-6 flex items-center justify-between"><div><h2 class="font-medium text-white">Recent playlists</h2><p class="mt-1 text-xs text-zinc-500">Your latest imports</p></div><Sparkles :size="17" class="text-violet-300" /></div><div v-if="!dashboard.recent_playlists.length" class="text-sm text-zinc-500">No playlists imported yet.</div><div v-else class="space-y-4"><button v-for="playlist in dashboard.recent_playlists" :key="playlist.id" class="group flex w-full items-center gap-3 text-left" @click="openPlaylist(playlist.id)"><div class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-lg bg-white/[0.08]"><img v-if="playlist.artwork_url" :src="playlist.artwork_url" class="size-full object-cover" /><Disc3 v-else :size="17" class="text-zinc-500" /></div><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ playlist.name }}</p><p class="text-xs text-zinc-500">{{ playlist.track_count }} tracks<span v-if="playlist.owner_name"> · {{ playlist.owner_name }}</span></p></div><ChevronRight :size="15" class="text-zinc-700 transition group-hover:translate-x-0.5 group-hover:text-zinc-300" /></button></div></div>
            </section>
            <section v-if="selectedPlaylist" class="mt-5 rounded-2xl border border-white/[0.07] bg-white/[0.035] p-6"><div class="mb-5 flex items-start justify-between gap-4"><div><p class="mb-1 text-xs uppercase tracking-[0.18em] text-violet-300">Playlist details</p><h2 class="text-xl font-medium text-white">{{ selectedPlaylist.name }}</h2><p class="mt-1 text-xs text-zinc-500">{{ selectedPlaylist.tracks.length }} tracks<span v-if="selectedPlaylist.owner_name"> · {{ selectedPlaylist.owner_name }}</span></p></div><div class="flex shrink-0 items-center gap-2"><button type="button" class="flex items-center gap-2 rounded-lg border border-emerald-400/20 bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200 transition hover:bg-emerald-400/20 disabled:cursor-not-allowed disabled:opacity-40" :disabled="!playlistExportReady || exportingPlaylist" :title="playlistExportReady ? 'Download an ordered M3U8 playlist file' : 'Available when every track has completed or failed'" @click="exportPlaylist"><Download :size="14" />{{ exportingPlaylist ? 'Preparing…' : 'Export .m3u8' }}</button><button type="button" class="flex items-center gap-2 rounded-lg border border-amber-400/20 bg-amber-400/10 px-3 py-2 text-xs text-amber-200 transition hover:bg-amber-400/20 disabled:cursor-not-allowed disabled:opacity-40" :disabled="!playlistHasFailedTracks || retryingFailedPlaylistId === selectedPlaylist.id" :title="playlistHasFailedTracks ? 'Queue every failed track in this playlist' : 'No failed tracks to retry'" @click="retryFailedPlaylist"><RefreshCw :size="14" :class="retryingFailedPlaylistId === selectedPlaylist.id ? 'animate-spin' : ''" />{{ retryingFailedPlaylistId === selectedPlaylist.id ? 'Retrying…' : 'Retry failed' }}</button><button type="button" class="flex items-center gap-2 rounded-lg border border-white/10 bg-white/[0.04] px-3 py-2 text-xs text-zinc-300 transition hover:bg-white/[0.08] hover:text-white disabled:cursor-wait disabled:opacity-60" :disabled="syncingPlaylistId === selectedPlaylist.id" @click="syncPlaylist(selectedPlaylist.id)"><RefreshCw :size="14" :class="syncingPlaylistId === selectedPlaylist.id ? 'animate-spin' : ''" />{{ syncingPlaylistId === selectedPlaylist.id ? 'Syncing…' : 'Sync playlist' }}</button><button type="button" class="text-zinc-500 hover:text-white" aria-label="Close playlist details" @click="selectedPlaylist = null"><X :size="17" /></button></div></div><div v-if="syncSuccess" class="mb-4 rounded-lg bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200">{{ syncSuccess }}</div><div v-if="actionSuccess" class="mb-4 rounded-lg bg-emerald-400/10 px-3 py-2 text-xs text-emerald-200">{{ actionSuccess }}</div><div v-if="actionError" class="mb-4 rounded-lg bg-rose-400/10 px-3 py-2 text-xs text-rose-300">{{ actionError }}</div><div class="divide-y divide-white/[0.06]"> <div v-for="(track, index) in selectedPlaylist.tracks" :key="track.id" class="flex items-center gap-3 py-3"><span class="w-5 text-right text-xs text-zinc-600">{{ index + 1 }}</span><div class="min-w-0 flex-1"><p class="truncate text-sm text-zinc-200">{{ track.title }}</p><p class="truncate text-xs text-zinc-500">{{ track.artists.join(', ') }}<span v-if="track.album"> · {{ track.album }}</span></p></div><span class="rounded-full bg-white/[0.06] px-2.5 py-1 text-[11px] capitalize text-zinc-400">{{ statusLabel(track.download?.status ?? 'pending') }}</span><span v-if="track.download?.status === 'completed'" class="text-xs text-emerald-300">Ready</span><button v-if="track.download?.status === 'failed'" type="button" class="flex items-center gap-1 text-xs text-violet-300 hover:text-violet-200 disabled:cursor-wait disabled:opacity-60" :disabled="retryingDownloadId === track.download.id" @click="retryDownload(track.download.id)"><RefreshCw :size="13" :class="retryingDownloadId === track.download.id ? 'animate-spin' : ''" />Retry</button></div></div></section>
            </template>
            <p v-if="lastUpdated" class="mt-6 text-right text-[11px] text-zinc-600">Last synced {{ lastUpdated.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</p>
            <div v-if="showYouTubeAuth" class="fixed inset-0 z-50 grid place-items-center bg-black/70 p-5" role="dialog" aria-modal="true" aria-labelledby="youtube-auth-title"><div class="w-full max-w-md rounded-2xl border border-white/10 bg-zinc-950 p-6 shadow-2xl"><div class="flex items-start justify-between gap-4"><div><p class="text-xs font-medium uppercase tracking-[0.18em] text-violet-300">YouTube access</p><h2 id="youtube-auth-title" class="mt-2 text-lg font-medium text-white">Sign in to {{ dashboard.youtube_auth.source }}</h2></div><button type="button" class="text-zinc-500 hover:text-white" aria-label="Close YouTube sign-in" @click="showYouTubeAuth = false"><X :size="18" /></button></div><p class="mt-4 text-sm leading-6 text-zinc-400">Open YouTube in the configured browser, sign in with your normal account, then return here. No YouTube Premium is needed.</p><p class="mt-3 text-xs leading-5 text-zinc-500">If Firefox cookies keep expiring, export a fresh YouTube-only cookie file to <span class="text-zinc-300">storage/app/youtube-cookies.txt</span>; this stays on your computer.</p><div class="mt-6 flex flex-wrap justify-end gap-3"><a href="https://www.youtube.com/signin" target="_blank" rel="noreferrer" class="rounded-lg bg-white px-4 py-2.5 text-sm font-medium text-zinc-900 hover:bg-zinc-200">Open YouTube sign-in</a><button type="button" :disabled="checkingYouTubeAuth" class="inline-flex items-center gap-2 rounded-lg border border-violet-400/20 bg-violet-400/10 px-4 py-2.5 text-sm font-medium text-violet-100 hover:bg-violet-400/20 disabled:cursor-wait disabled:opacity-60" @click="checkYouTubeAuth"><RefreshCw :size="15" :class="checkingYouTubeAuth ? 'animate-spin' : ''" />{{ checkingYouTubeAuth ? 'Checking…' : 'I’ve signed in — check' }}</button></div></div></div>
        </main>
    </div>
</template>
