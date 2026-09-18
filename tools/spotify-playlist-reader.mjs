import { chromium } from 'playwright';

const playlistUrl = process.argv[2];

if (!playlistUrl || !/^https:\/\/open\.spotify\.com\/playlist\/[A-Za-z0-9]+/.test(playlistUrl)) {
    throw new Error('A public Spotify playlist URL is required.');
}

const tracksByPosition = new Map();
let playlist = null;
let expectedTrackCount = null;

function playlistCandidate(value) {
    if (!value || typeof value !== 'object') return null;

    if (value.content?.items) {
        return value;
    }

    for (const child of Object.values(value)) {
        if (child && typeof child === 'object') {
            const candidate = playlistCandidate(child);
            if (candidate) return candidate;
        }
    }

    return null;
}

function offsetFromResponse(response) {
    try {
        const body = JSON.parse(response.request().postData() ?? '{}');
        return Number(body.variables?.offset ?? 0);
    } catch {
        try {
            const variables = new URL(response.url()).searchParams.get('variables');
            return Number(JSON.parse(variables ?? '{}').offset ?? 0);
        } catch {
            return 0;
        }
    }
}

function ingest(candidate, offset = 0) {
    if (!candidate) return;

    playlist ??= candidate;
    expectedTrackCount ??= Number(candidate.content?.totalCount ?? candidate.content?.total ?? 0) || null;

    for (const [index, entry] of (candidate.content?.items ?? []).entries()) {
        const track = entry?.itemV2?.data;
        if (!track?.uri?.startsWith('spotify:track:')) continue;

        tracksByPosition.set(offset + index, track);
    }
}

function sourceUrls(sources) {
    return (sources ?? []).flatMap((source) => source?.url ? [{ url: source.url }] : []);
}

function artistList(artists) {
    return (artists?.items ?? []).flatMap((artist) => {
        const name = artist?.profile?.name ?? artist?.name;
        return name ? [{ name }] : [];
    });
}

function normalizeTrack(track) {
    const album = track.albumOfTrack ?? {};

    return {
        id: track.uri.split(':').at(-1),
        name: track.name,
        artists: artistList(track.artists),
        album: {
            name: album.name ?? null,
            artists: artistList(album.artists),
            images: sourceUrls(album.coverArt?.sources),
            release_date: album.date?.isoString ?? null,
        },
        track_number: track.trackNumber ?? null,
        disc_number: track.discNumber ?? null,
        duration_ms: track.trackDuration?.totalMilliseconds ?? track.duration?.totalMilliseconds ?? null,
        explicit: track.contentRating?.label === 'EXPLICIT',
        external_ids: {},
    };
}

const browser = await chromium.launch({
    headless: true,
    executablePath: chromium.executablePath(),
});

try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });

    page.on('response', async (response) => {
        if (!response.url().includes('api-partner.spotify.com/pathfinder')) return;

        try {
            ingest(playlistCandidate(await response.json()), offsetFromResponse(response));
        } catch {
            // Not every GraphQL response contains playlist data.
        }
    });

    await page.goto(playlistUrl, { waitUntil: 'domcontentloaded', timeout: 45_000 });
    await page.waitForTimeout(3_000);

    const initialStateLocator = page.locator('#initialState');
    const initialState = (await initialStateLocator.count()) > 0 ? await initialStateLocator.textContent() : null;
    if (initialState) {
        const state = JSON.parse(Buffer.from(initialState.trim(), 'base64').toString('utf8'));
        const id = playlistUrl.match(/playlist\/([A-Za-z0-9]+)/)?.[1];
        ingest(state.entities?.items?.[`spotify:playlist:${id}`]);
    }

    if (!playlist) throw new Error('Spotify did not load the public playlist.');

    let unchangedPasses = 0;
    for (let pass = 0; pass < 60 && unchangedPasses < 8; pass++) {
        if (expectedTrackCount && tracksByPosition.size >= expectedTrackCount) break;

        const before = tracksByPosition.size;
        await page.evaluate(() => {
            const scrollable = [document.scrollingElement, ...document.querySelectorAll('*')]
                .filter((element) => {
                    if (!element || element.scrollHeight <= element.clientHeight + 100) return false;

                    return ['auto', 'scroll'].includes(getComputedStyle(element).overflowY);
                });

            for (const element of scrollable) element.scrollBy(0, Math.max(window.innerHeight, 900));
        });
        await page.waitForTimeout(400);
        unchangedPasses = tracksByPosition.size === before ? unchangedPasses + 1 : 0;
    }

    if (expectedTrackCount && tracksByPosition.size < expectedTrackCount) {
        throw new Error(`Spotify loaded ${tracksByPosition.size} of ${expectedTrackCount} tracks.`);
    }

    const owner = playlist.ownerV2?.data?.name ?? playlist.owner?.name ?? null;
    const artwork = sourceUrls(playlist.images?.items?.[0]?.sources);
    const tracks = [...tracksByPosition.entries()]
        .sort(([left], [right]) => left - right)
        .map(([, track]) => ({ track: normalizeTrack(track) }));

    console.log(JSON.stringify({
        id: playlistUrl.match(/playlist\/([A-Za-z0-9]+)/)?.[1],
        name: playlist.name ?? 'Spotify Playlist',
        owner: { display_name: owner },
        images: artwork,
        tracks: { items: tracks },
    }));
} finally {
    await browser.close();
}
