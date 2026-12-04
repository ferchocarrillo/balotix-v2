import { ref, watch, onUnmounted } from 'vue';

// En Vite, los archivos en /public se sirven en la raíz (/audio/...)
// Si tus archivos están en /public/audio/bingo/bgm/<genero>/<archivo>,
// usa una ruta relativa al archivo actual o '/public/...' según tu setup de Vite.
// Esta forma funciona de manera confiable en Vite:
const rawBgmFiles = import.meta.glob('/public/audio/bingo/bgm/*/*.{mp3,MP3,ogg,OGG,wav,WAV}', {
    eager: true,
});

const buildPlaylistsFromFolders = () => {
    const byFolder = {};

    for (const fullPath of Object.keys(rawBgmFiles)) {
        // fullPath suele venir como "/public/audio/bingo/bgm/jazz/track1.mp3"
        const normalized = fullPath.replace(/^\/public/, '');
        const parts = normalized.split('/').filter(Boolean);
        // parts esperados: ['audio', 'bingo', 'bgm', '<genre>', '<filename>']
        const bgmIndex = parts.indexOf('bgm');
        const rawFolder = bgmIndex >= 0 && parts[bgmIndex + 1] ? parts[bgmIndex + 1] : 'general';
        const fileName = parts[parts.length - 1];

        if (!fileName) continue;

        const folderKey = rawFolder
            .toLowerCase()
            .trim()
            .replace(/\s+/g, '_');

        if (!byFolder[folderKey]) {
            byFolder[folderKey] = [];
        }

        const safeUrl = `/audio/bingo/bgm/${encodeURIComponent(rawFolder)}/${encodeURIComponent(fileName)}`;
        if (!byFolder[folderKey].includes(safeUrl)) {
            byFolder[folderKey].push(safeUrl);
        }
    }

    const folderKeys = Object.keys(byFolder).sort();
    const playlists = { mix: [] };

    for (const key of folderKeys) {
        playlists[key] = byFolder[key];
        playlists.mix.push(...byFolder[key]);
    }

    return { playlists, byFolder };
};

const { playlists: BGM_PLAYLISTS, byFolder: BGM_BY_FOLDER } = buildPlaylistsFromFolders();

const BGM_MUTE_STORAGE_KEY = 'balotix_bgm_muted';
const BGM_GENRE_STORAGE_KEY = 'balotix_bgm_genre';

const BGM_CLIP_DURATION_MS = 90000;
const BGM_FADEOUT_LEAD_MS = 2500;
const BGM_NORMAL_VOL = 0.26;
const BGM_DUCKED_VOL = 0.05;

const unrefVal = (val) => (val && typeof val === 'object' && 'value' in val ? val.value : val);

export function useBingoAudio({ voiceGender, muted, ballType, enableBgm = false }) {
    const isPlaying = ref(false);
    const recentPhrases = ref([]);

    const savedGenre =
        typeof window !== 'undefined'
            ? window.localStorage.getItem(BGM_GENRE_STORAGE_KEY) || 'mix'
            : 'mix';

    const bgmGenre = ref(BGM_PLAYLISTS[savedGenre] ? savedGenre : 'mix');
    const bgmMuted = ref(
        typeof window !== 'undefined'
            ? window.localStorage.getItem(BGM_MUTE_STORAGE_KEY) === '1'
            : false
    );
    const bgmPlaying = ref(false);
    const availableGenres = Object.keys(BGM_PLAYLISTS);

    let queue = [];
    let processing = false;
    let currentAudio = null;
    let currentTimer = null;
    let runId = 0;

    let bgmAudio = null;
    let bgmFadeTimer = null;
    let bgmClipTimeout = null;
    let bgmFadeOutTimeout = null;
    let bgmPlayedHistory = [];
    let lastMixFolder = null;
    let bgmErrorStreak = 0;
    let destroyed = false;
    let roundEnded = false;

    const getLetter = (num) => {
        const n = Number(num);
        if (!n || Number(unrefVal(ballType)) === 90) return '';
        if (n <= 15) return 'b';
        if (n <= 30) return 'i';
        if (n <= 45) return 'n';
        if (n <= 60) return 'g';
        return 'o';
    };

    const getVoiceFolder = () => (unrefVal(voiceGender) === 'male' ? 'male' : 'female');
    const isVoiceMuted = () => Boolean(unrefVal(muted));

    const isBgmStreamActive = () => {
        const flag = Boolean(unrefVal(enableBgm));
        return flag && !destroyed && !roundEnded;
    };

    const isBgmAudible = () => {
        return isBgmStreamActive() && !bgmMuted.value;
    };

    const getDesiredBgmVolume = () => {
        if (!isBgmAudible()) return 0;
        return processing && !isVoiceMuted() ? BGM_DUCKED_VOL : BGM_NORMAL_VOL;
    };

    const clearBgmTimers = () => {
        if (bgmFadeTimer) {
            clearInterval(bgmFadeTimer);
            bgmFadeTimer = null;
        }
        if (bgmClipTimeout) {
            clearTimeout(bgmClipTimeout);
            bgmClipTimeout = null;
        }
        if (bgmFadeOutTimeout) {
            clearTimeout(bgmFadeOutTimeout);
            bgmFadeOutTimeout = null;
        }
    };

    const fadeBgmTo = (targetVol, durationMs = 280) => {
        if (!bgmAudio || destroyed) return;

        if (bgmFadeTimer) {
            clearInterval(bgmFadeTimer);
            bgmFadeTimer = null;
        }

        const audible = isBgmAudible();
        const effectiveTarget = audible ? Math.max(0, Math.min(1, targetVol)) : 0;
        bgmAudio.muted = !audible;

        if (!audible) {
            bgmAudio.volume = 0;
            return;
        }

        const startVol = Number.isFinite(bgmAudio.volume) ? bgmAudio.volume : 0;
        const diff = effectiveTarget - startVol;

        if (Math.abs(diff) < 0.01 || durationMs <= 0) {
            bgmAudio.volume = effectiveTarget;
            return;
        }

        const steps = 10;
        const stepMs = Math.max(20, Math.floor(durationMs / steps));
        let step = 0;

        bgmFadeTimer = setInterval(() => {
            step += 1;
            if (!bgmAudio || destroyed || !isBgmAudible()) {
                clearInterval(bgmFadeTimer);
                bgmFadeTimer = null;
                if (bgmAudio && !isBgmAudible()) {
                    bgmAudio.volume = 0;
                    bgmAudio.muted = true;
                }
                return;
            }

            const next = startVol + diff * (step / steps);
            bgmAudio.volume = Math.max(0, Math.min(1, next));

            if (step >= steps) {
                bgmAudio.volume = effectiveTarget;
                clearInterval(bgmFadeTimer);
                bgmFadeTimer = null;
            }
        }, stepMs);
    };

    const stopBgm = () => {
        clearBgmTimers();
        if (bgmAudio) {
            bgmAudio.onended = null;
            bgmAudio.onerror = null;
            try {
                bgmAudio.pause();
                bgmAudio.currentTime = 0;
                bgmAudio.removeAttribute('src');
                bgmAudio.load();
            } catch {
                // Ignorar errores al detener BGM
            }
            bgmAudio = null;
        }
        bgmPlaying.value = false;
    };

    const scheduleClipWindow = () => {
        if (bgmClipTimeout) {
            clearTimeout(bgmClipTimeout);
            bgmClipTimeout = null;
        }
        if (bgmFadeOutTimeout) {
            clearTimeout(bgmFadeOutTimeout);
            bgmFadeOutTimeout = null;
        }

        bgmFadeOutTimeout = setTimeout(() => {
            fadeBgmTo(0, Math.max(200, BGM_FADEOUT_LEAD_MS - 200));
        }, Math.max(1000, BGM_CLIP_DURATION_MS - BGM_FADEOUT_LEAD_MS));

        bgmClipTimeout = setTimeout(() => {
            if (isBgmStreamActive()) {
                playNextBgmTrack();
            }
        }, BGM_CLIP_DURATION_MS);
    };

    const pickNextBgmTrack = () => {
        const currentGenre = bgmGenre.value;

        if (currentGenre === 'mix') {
            const folders = Object.keys(BGM_BY_FOLDER).filter(
                (f) => Array.isArray(BGM_BY_FOLDER[f]) && BGM_BY_FOLDER[f].length > 0
            );
            if (folders.length === 0) return null;

            const otherFolders =
                folders.length > 1 ? folders.filter((f) => f !== lastMixFolder) : folders;

            const chosenFolder = otherFolders[Math.floor(Math.random() * otherFolders.length)];
            lastMixFolder = chosenFolder;

            const folderTracks = BGM_BY_FOLDER[chosenFolder];
            let candidates = folderTracks.filter((url) => !bgmPlayedHistory.includes(url));
            if (candidates.length === 0) {
                bgmPlayedHistory = bgmPlayedHistory.filter((u) => !folderTracks.includes(u));
                candidates = [...folderTracks];
            }

            const chosen = candidates[Math.floor(Math.random() * candidates.length)];
            bgmPlayedHistory.push(chosen);
            return chosen;
        }

        const list = BGM_PLAYLISTS[currentGenre] || [];
        if (!Array.isArray(list) || list.length === 0) return null;

        let candidates = list.filter((url) => !bgmPlayedHistory.includes(url));
        if (candidates.length === 0) {
            bgmPlayedHistory = [];
            candidates = [...list];
        }

        const chosen = candidates[Math.floor(Math.random() * candidates.length)];
        bgmPlayedHistory.push(chosen);
        return chosen;
    };

    const playNextBgmTrack = () => {
        if (typeof window === 'undefined' || !isBgmStreamActive()) {
            stopBgm();
            return;
        }

        const list = BGM_PLAYLISTS[bgmGenre.value] || BGM_PLAYLISTS.mix;
        if (!list.length || bgmErrorStreak >= list.length) {
            bgmPlaying.value = false;
            return;
        }

        const url = pickNextBgmTrack();
        if (!url) {
            bgmPlaying.value = false;
            return;
        }

        stopBgm();

        try {
            const audio = new Audio();
            bgmAudio = audio;
            audio.preload = 'auto';
            audio.volume = 0;
            audio.muted = !isBgmAudible();

            audio.onended = () => {
                if (destroyed || !isBgmStreamActive()) return;
                bgmErrorStreak = 0;
                playNextBgmTrack();
            };

            audio.onerror = () => {
                if (destroyed) return;
                bgmErrorStreak += 1;
                bgmPlaying.value = false;
                if (isBgmStreamActive() && bgmErrorStreak < list.length) {
                    playNextBgmTrack();
                }
            };

            audio.src = url;

            const playPromise = audio.play();
            if (playPromise && typeof playPromise.then === 'function') {
                playPromise
                    .then(() => {
                        if (destroyed || !isBgmStreamActive() || bgmAudio !== audio) {
                            stopBgm();
                            return;
                        }
                        bgmErrorStreak = 0;
                        bgmPlaying.value = true;
                        fadeBgmTo(getDesiredBgmVolume(), 900);
                        scheduleClipWindow();
                    })
                    .catch(() => {
                        // Probablemente bloqueado por autoplay hasta interacción del usuario
                        if (bgmAudio === audio) {
                            bgmPlaying.value = false;
                        }
                    });
            }
        } catch {
            bgmPlaying.value = false;
        }
    };

    const ensureBgmStarted = () => {
        if (typeof window === 'undefined' || !isBgmStreamActive()) {
            return;
        }

        if (bgmAudio) {
            const audible = isBgmAudible();
            bgmAudio.muted = !audible;

            if (bgmAudio.paused) {
                const playPromise = bgmAudio.play();
                if (playPromise && typeof playPromise.then === 'function') {
                    playPromise
                        .then(() => {
                            if (destroyed || !isBgmStreamActive() || !bgmAudio) {
                                stopBgm();
                                return;
                            }
                            bgmPlaying.value = true;
                            fadeBgmTo(getDesiredBgmVolume(), 400);
                            if (!bgmClipTimeout) {
                                scheduleClipWindow();
                            }
                        })
                        .catch(() => {
                            bgmPlaying.value = false;
                        });
                }
            } else {
                bgmPlaying.value = true;
                fadeBgmTo(getDesiredBgmVolume(), 300);
            }
            return;
        }

        bgmErrorStreak = 0;
        playNextBgmTrack();
    };

    const toggleBgmMute = () => {
        bgmMuted.value = !bgmMuted.value;
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(BGM_MUTE_STORAGE_KEY, bgmMuted.value ? '1' : '0');
        }

        if (!isBgmStreamActive()) {
            if (bgmAudio) {
                bgmAudio.muted = true;
                bgmAudio.volume = 0;
            }
            return;
        }

        if (bgmMuted.value) {
            if (bgmAudio) {
                bgmAudio.muted = true;
                fadeBgmTo(0, 200);
            }
        } else {
            ensureBgmStarted();
        }
    };

    const changeBgmGenre = (newGenre) => {
        const normalized = String(newGenre || 'mix').toLowerCase().trim();
        const targetGenre = BGM_PLAYLISTS[normalized] ? normalized : 'mix';

        bgmGenre.value = targetGenre;
        bgmPlayedHistory = [];
        lastMixFolder = null;
        bgmErrorStreak = 0;

        if (typeof window !== 'undefined') {
            window.localStorage.setItem(BGM_GENRE_STORAGE_KEY, targetGenre);
        }

        if (isBgmStreamActive()) {
            playNextBgmTrack();
        }
    };

    const clearTimer = () => {
        if (currentTimer) {
            clearTimeout(currentTimer);
            currentTimer = null;
        }
    };

    const clearCurrentAudio = () => {
        clearTimer();
        if (currentAudio) {
            currentAudio.oncanplay = null;
            currentAudio.oncanplaythrough = null;
            currentAudio.onended = null;
            currentAudio.onerror = null;
            try {
                currentAudio.pause();
                currentAudio.currentTime = 0;
                currentAudio.removeAttribute('src');
                currentAudio.load();
            } catch {
                // Ignorar errores al detener audio
            }
            currentAudio = null;
        }
    };

    const stopVoiceQueue = ({ restoreBgm = true } = {}) => {
        runId += 1;
        queue = [];
        processing = false;
        isPlaying.value = false;
        clearCurrentAudio();
        if (restoreBgm && isBgmAudible()) {
            fadeBgmTo(BGM_NORMAL_VOL, 450);
        }
    };

    const stopAllAudio = () => {
        stopVoiceQueue({ restoreBgm: false });
        stopBgm();
    };

    const playSingleUrl = (url, token, altUrl = '') => {
        return new Promise((resolve) => {
            if (isVoiceMuted() || destroyed || token !== runId) {
                resolve();
                return;
            }

            let finished = false;

            const done = () => {
                if (finished) return;
                finished = true;
                clearCurrentAudio();
                resolve();
            };

            const tryPlay = (targetUrl, nextAltUrl) => {
                if (isVoiceMuted() || destroyed || token !== runId) {
                    done();
                    return;
                }

                clearCurrentAudio();
                currentTimer = setTimeout(done, 7500);

                try {
                    const audio = new Audio();
                    currentAudio = audio;
                    audio.preload = 'auto';

                    audio.onended = done;
                    audio.onerror = () => {
                        clearCurrentAudio();
                        if (isVoiceMuted() || destroyed || token !== runId) {
                            done();
                            return;
                        }
                        if (nextAltUrl) {
                            tryPlay(nextAltUrl, '');
                        } else {
                            done();
                        }
                    };

                    audio.src = targetUrl;

                    if (isVoiceMuted() || destroyed || token !== runId) {
                        done();
                        return;
                    }

                    const playPromise = audio.play();
                    if (playPromise && typeof playPromise.catch === 'function') {
                        playPromise.catch(() => {
                            if (nextAltUrl) {
                                tryPlay(nextAltUrl, '');
                            } else {
                                done();
                            }
                        });
                    }
                } catch {
                    done();
                }
            };

            tryPlay(url, altUrl);
        });
    };

    const processQueue = async (token) => {
        if (processing) return;
        processing = true;
        isPlaying.value = true;

        if (isBgmAudible()) {
            fadeBgmTo(BGM_DUCKED_VOL, 180);
        }

        try {
            while (queue.length > 0) {
                if (isVoiceMuted() || destroyed || token !== runId) {
                    queue = [];
                    break;
                }

                const item = queue.shift();
                if (!item) continue;

                if (item.kind === 'url') {
                    await playSingleUrl(item.url, token, item.altUrl || '');
                }
            }
        } finally {
            if (token === runId) {
                processing = false;
                isPlaying.value = false;
                if (isBgmAudible()) {
                    fadeBgmTo(BGM_NORMAL_VOL, 550);
                }
            }
        }
    };

    const enqueue = (items, { replace = false } = {}) => {
        if (isVoiceMuted() || destroyed || !Array.isArray(items) || items.length === 0) return;

        if (replace) {
            stopVoiceQueue({ restoreBgm: false });
        }

        const token = runId;
        queue.push(...items);
        processQueue(token);
    };

    const playFx = (fileName) => {
        if (!fileName) return;
        const cleanName = String(fileName).trim().toLowerCase();
        enqueue([{ kind: 'url', url: `/audio/bingo/fx/${cleanName}` }], { replace: true });
    };

    const playPhrase = (fileName) => {
        if (!fileName) return;
        const voice = getVoiceFolder();
        const cleanName = String(fileName).trim().toLowerCase();
        enqueue([{ kind: 'url', url: `/audio/bingo/${voice}/phrases/${cleanName}` }], { replace: true });
    };

    const pickPhraseFromPool = (pool) => {
        if (!Array.isArray(pool) || pool.length === 0) return null;
        const candidates = pool.filter((p) => !recentPhrases.value.includes(p.file));
        const source = candidates.length > 0 ? candidates : pool;
        const chosen = source[Math.floor(Math.random() * source.length)];

        recentPhrases.value = [...recentPhrases.value.slice(-3), chosen.file];
        return chosen;
    };

    const announceBall = (ballNum, { withDrawFx = true, phrase = null } = {}) => {
        if (!ballNum || roundEnded) return;

        if (isBgmStreamActive()) {
            ensureBgmStarted();
        }

        if (isVoiceMuted()) return;

        const voice = getVoiceFolder();
        const letter = getLetter(ballNum);
        const rawNum = String(Number(ballNum));
        const padded = rawNum.padStart(2, '0');
        const items = [];

        if (withDrawFx) {
            items.push({ kind: 'url', url: '/audio/bingo/fx/draw.mp3' });
        }

        if (letter) {
            items.push({ kind: 'url', url: `/audio/bingo/${voice}/letters/${letter}.mp3` });
        }

        items.push({
            kind: 'url',
            url: `/audio/bingo/${voice}/numbers/${padded}.mp3`,
            altUrl: padded !== rawNum ? `/audio/bingo/${voice}/numbers/${rawNum}.mp3` : '',
        });

        if (phrase?.file) {
            items.push({
                kind: 'url',
                url: `/audio/bingo/${voice}/phrases/${String(phrase.file).trim().toLowerCase()}`,
            });
        }

        enqueue(items, { replace: true });
    };

    const playWinnerCelebration = (phrase = null) => {
        roundEnded = true;
        stopBgm();

        if (isVoiceMuted() || destroyed) return;
        const voice = getVoiceFolder();
        const items = [{ kind: 'url', url: '/audio/bingo/fx/winner.mp3' }];

        if (phrase?.file) {
            items.push({
                kind: 'url',
                url: `/audio/bingo/${voice}/phrases/${String(phrase.file).trim().toLowerCase()}`,
            });
        }

        enqueue(items, { replace: true });
    };

    const resetRoundAudio = () => {
        roundEnded = false;
        if (isBgmStreamActive()) {
            ensureBgmStarted();
        }
    };

    if (muted && typeof muted === 'object' && 'value' in muted) {
        watch(muted, (val) => {
            if (val) {
                stopVoiceQueue({ restoreBgm: true });
            } else if (isBgmAudible()) {
                fadeBgmTo(BGM_NORMAL_VOL, 350);
            }
        });
    }

    const unlockAudioOnGesture = () => {
        if (isBgmStreamActive() && (!bgmAudio || bgmAudio.paused)) {
            ensureBgmStarted();
        }
    };

    if (typeof window !== 'undefined') {
        window.addEventListener('pointerdown', unlockAudioOnGesture, { passive: true });
        window.addEventListener('keydown', unlockAudioOnGesture, { passive: true });
    }

    if (enableBgm && typeof enableBgm === 'object' && 'value' in enableBgm) {
        watch(enableBgm, (allowed) => {
            if (!allowed) {
                stopBgm();
            } else {
                roundEnded = false;
                if (isBgmStreamActive()) {
                    ensureBgmStarted();
                }
            }
        });
    }

    onUnmounted(() => {
        destroyed = true;
        stopAllAudio();
        if (typeof window !== 'undefined') {
            window.removeEventListener('pointerdown', unlockAudioOnGesture);
            window.removeEventListener('keydown', unlockAudioOnGesture);
        }
    });

    return {
        isPlaying,
        getLetter,
        playFx,
        playPhrase,
        pickPhraseFromPool,
        announceBall,
        playWinnerCelebration,
        resetRoundAudio,
        stopAllAudio,
        stopBgm,
        bgmGenre,
        bgmMuted,
        bgmPlaying,
        availableGenres,
        toggleBgmMute,
        changeBgmGenre,
        ensureBgmStarted,
    };
}