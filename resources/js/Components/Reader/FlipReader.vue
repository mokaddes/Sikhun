<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import { useI18n } from '@/i18n';
import {
    MagnifyingGlassMinusIcon,
    MagnifyingGlassPlusIcon,
    ArrowPathIcon,
    ArrowsPointingOutIcon,
    ArrowsPointingInIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
    Bars3BottomLeftIcon,
    BookOpenIcon,
    DocumentIcon,
    XMarkIcon,
    MagnifyingGlassIcon,
    LockClosedIcon,
    CheckBadgeIcon,
    ShoppingBagIcon,
    CreditCardIcon,
    WalletIcon,
    SparklesIcon,
} from '@heroicons/vue/24/outline';
import $ from 'jquery';

const props = defineProps({
    bookId: { type: Number, required: true },
    totalPages: { type: Number, required: true },
    // null = unrestricted (full access); array = the only pages the student's chapter purchases cover.
    accessiblePages: { type: Array, default: null },
    // Base used to mint page-image URLs, e.g. `/library/${bookId}/read`
    urlPrefix: { type: String, default: null },
    // Pre-signed image URLs for pages, keyed by page number — lets pages paint instantly with 0 round-trips.
    pageUrls: { type: Object, default: () => null },
    // Real page number to open on (resume last read page).
    initialPage: { type: Number, default: null },
    // Book chapters list for sidebar Table of Contents
    chapters: { type: Array, default: () => [] },
    walletBalance: { type: Number, default: 0 },
    hasFullAccess: { type: Boolean, default: false },
    hasPricedChapters: { type: Boolean, default: false },
});

const emit = defineEmits(['page-change']);
const { t, locale } = useI18n();

const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

function toEnglishDigits(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d));
}

function toBengaliDigits(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[0-9]/g, (d) => BN_DIGITS[Number(d)]);
}

function parseChapterNum(val) {
    if (val === null || val === undefined || val === '') return null;
    const eng = toEnglishDigits(String(val));
    const m = eng.match(/\d+/);
    return m ? parseInt(m[0], 10) : null;
}

function formatChapterLabel(chapter) {
    if (!chapter.chapter_number) {
        return locale.value === 'bn' ? 'অনুচ্ছেদ' : 'Section';
    }
    const isBn = locale.value === 'bn' || /[০-৯\u0980-\u09FF]/.test(String(chapter.chapter_number)) || /[০-৯\u0980-\u09FF]/.test(props.book?.title || '');
    if (isBn) {
        return `অধ্যায় ${toBengaliDigits(chapter.chapter_number)}`;
    }
    return `Chapter ${toEnglishDigits(chapter.chapter_number)}`;
}

function formatPageRange(start, end) {
    const s = start || 1;
    const e = end || s;
    const isBn = locale.value === 'bn' || /[০-৯\u0980-\u09FF]/.test(props.book?.title || '');
    if (isBn) {
        return `পৃষ্ঠা ${toBengaliDigits(s)}–${toBengaliDigits(e)}`;
    }
    return `Pages ${s}–${e}`;
}

// Chapter sidebar drawer state
const chapterSidebarOpen = ref(false);
const chapterSearch = ref('');

// Sorted chapters strictly in reading order (1, 2, 3...)
const sortedChapters = computed(() => {
    if (!props.chapters?.length) return [];
    return [...props.chapters].sort((a, b) => {
        const pageA = (a.start_page != null && a.start_page > 0) ? Number(a.start_page) : 999999;
        const pageB = (b.start_page != null && b.start_page > 0) ? Number(b.start_page) : 999999;
        if (pageA !== pageB) return pageA - pageB;

        const numA = parseChapterNum(a.chapter_number) ?? 999999;
        const numB = parseChapterNum(b.chapter_number) ?? 999999;
        if (numA !== numB) return numA - numB;

        const sortA = Number(a.sort_order ?? 0);
        const sortB = Number(b.sort_order ?? 0);
        if (sortA !== sortB) return sortA - sortB;

        return (a.id || 0) - (b.id || 0);
    });
});

const filteredChapters = computed(() => {
    if (!sortedChapters.value.length) return [];
    if (!chapterSearch.value.trim()) return sortedChapters.value;

    const rawQ = chapterSearch.value.toLowerCase().trim();
    const engQ = toEnglishDigits(rawQ);
    const bnQ = toBengaliDigits(rawQ);

    return sortedChapters.value.filter((c) => {
        const title = (c.title || '').toLowerCase();
        const numStr = String(c.chapter_number || '');
        const numEng = toEnglishDigits(numStr);
        const numBn = toBengaliDigits(numStr);

        return (
            title.includes(rawQ) ||
            title.includes(engQ) ||
            title.includes(bnQ) ||
            numStr.includes(rawQ) ||
            numEng.includes(engQ) ||
            numBn.includes(bnQ) ||
            `অধ্যায় ${numBn}`.toLowerCase().includes(rawQ) ||
            `chapter ${numEng}`.toLowerCase().includes(rawQ)
        );
    });
});

const userSelectedChapterId = ref(null);

// Determine the single active chapter based on visible spread and user selection
const currentChapterId = computed(() => {
    if (!sortedChapters.value.length) return null;

    // Currently visible pages on screen (in 2-page spread: [leftPage, rightPage])
    const visiblePages = currentView.value.length ? currentView.value : [currentPage.value];

    // 1. If user explicitly clicked a chapter and that chapter has any page visible on screen:
    if (userSelectedChapterId.value) {
        const selected = sortedChapters.value.find((c) => c.id === userSelectedChapterId.value);
        if (selected) {
            const start = Number(selected.start_page) || 1;
            const end = Number(selected.end_page) || props.totalPages;
            if (visiblePages.some((p) => p >= start && p <= end)) {
                return selected.id;
            }
        }
    }

    // 2. If a new chapter begins on this visible spread (e.g. right page 187 starts Chapter 6),
    // prioritize the chapter starting on this spread!
    const startingChapter = sortedChapters.value.find((c) => {
        return c.start_page && visiblePages.includes(Number(c.start_page));
    });
    if (startingChapter) {
        return startingChapter.id;
    }

    // 3. Otherwise, check visible pages from right-to-left:
    for (let i = visiblePages.length - 1; i >= 0; i--) {
        const p = visiblePages[i];
        const match = sortedChapters.value.find((c) => {
            const start = Number(c.start_page) || 1;
            const end = Number(c.end_page) || props.totalPages;
            return p >= start && p <= end;
        });
        if (match) {
            return match.id;
        }
    }

    return sortedChapters.value[0]?.id ?? null;
});

function isCurrentChapter(chapter) {
    return chapter.id === currentChapterId.value;
}

const isPageAccessible = (page) => {
    if (!props.accessiblePages?.length) return true;
    return props.accessiblePages.includes(Number(page));
};

const findChapterForPage = (page) => {
    const p = Number(page);
    return (props.chapters || []).find((c) => p >= (c.start_page || 1) && p <= (c.end_page || props.totalPages)) || null;
};

// Chapter Locker Modal State
const lockerOpen = ref(false);
const lockerChapter = ref(null);
const lockerTargetPage = ref(null);
const lockerPurchasing = ref(false);
const lockerError = ref('');
const lockerSuccess = ref('');

// Multi-chapter selection in Locker
const lockerSelectionMode = ref(false);
const lockerSelectedChapterIds = ref([]);

const lockedChapters = computed(() => {
    return (props.chapters || []).filter((c) => c.is_locked);
});

const multiTotalPrice = computed(() => {
    return lockedChapters.value
        .filter((c) => lockerSelectedChapterIds.value.includes(c.id))
        .reduce((sum, c) => sum + Number(c.price || 0), 0);
});

function openChapterLocker(chapter, targetPage = null) {
    lockerChapter.value = chapter;
    lockerTargetPage.value = targetPage || chapter.start_page;
    lockerError.value = '';
    lockerSuccess.value = '';
    lockerSelectionMode.value = false;
    lockerSelectedChapterIds.value = [chapter.id];
    lockerOpen.value = true;
}

function closeChapterLocker() {
    lockerOpen.value = false;
    lockerChapter.value = null;
    lockerTargetPage.value = null;
    lockerError.value = '';
    lockerSuccess.value = '';
}

async function purchaseLockerChapter(paymentMethod = 'wallet') {
    if (!lockerChapter.value) return;
    lockerPurchasing.value = true;
    lockerError.value = '';
    lockerSuccess.value = '';

    try {
        const res = await axios.post(`/library/${props.bookId}/chapters/${lockerChapter.value.id}/purchase`, {
            payment_method: paymentMethod,
        });

        if (res.data?.redirect_url) {
            window.location.href = res.data.redirect_url;
            return;
        }

        lockerSuccess.value = locale.value === 'bn' ? 'অধ্যায়টি সফলভাবে আনলক করা হয়েছে!' : 'Chapter unlocked successfully!';

        router.reload({
            only: ['accessiblePages', 'chapters', 'walletBalance'],
            onSuccess: () => {
                setTimeout(() => {
                    const jumpTo = lockerTargetPage.value || lockerChapter.value?.start_page;
                    closeChapterLocker();
                    if (jumpTo) {
                        goToRealPage(jumpTo);
                    }
                }, 600);
            },
        });
    } catch (e) {
        lockerError.value = e.response?.data?.message || (locale.value === 'bn' ? 'ক্রয় সম্পন্ন করা সম্ভব হয়নি।' : 'Purchase failed.');
    } finally {
        lockerPurchasing.value = false;
    }
}

async function purchaseMultiChapters(paymentMethod = 'wallet') {
    if (!lockerSelectedChapterIds.value.length) return;
    lockerPurchasing.value = true;
    lockerError.value = '';
    lockerSuccess.value = '';

    try {
        const res = await axios.post(`/library/${props.bookId}/chapters/purchase`, {
            chapter_ids: lockerSelectedChapterIds.value,
            payment_method: paymentMethod,
        });

        if (res.data?.redirect_url) {
            window.location.href = res.data.redirect_url;
            return;
        }

        lockerSuccess.value = locale.value === 'bn' ? `${lockerSelectedChapterIds.value.length}টি অধ্যায় সফলভাবে আনলক করা হয়েছে!` : `${lockerSelectedChapterIds.value.length} chapters unlocked!`;

        router.reload({
            only: ['accessiblePages', 'chapters', 'walletBalance'],
            onSuccess: () => {
                setTimeout(() => {
                    const jumpTo = lockerTargetPage.value || lockerChapter.value?.start_page;
                    closeChapterLocker();
                    if (jumpTo) {
                        goToRealPage(jumpTo);
                    }
                }, 700);
            },
        });
    } catch (e) {
        lockerError.value = e.response?.data?.message || (locale.value === 'bn' ? 'ক্রয় সম্পন্ন করা সম্ভব হয়নি।' : 'Purchase failed.');
    } finally {
        lockerPurchasing.value = false;
    }
}

function selectChapter(chapter) {
    if (chapter.is_locked) {
        openChapterLocker(chapter);
        return;
    }
    if (chapter.id) {
        userSelectedChapterId.value = chapter.id;
    }
    if (chapter.start_page) {
        const sp = Number(chapter.start_page);
        ensureUrl(sp);
        if (sp + 1 <= props.totalPages) ensureUrl(sp + 1);

        if (ready.value && bookEl.value) {
            try {
                $(bookEl.value).turn('stop');
            } catch (e) {}
        }
        goToRealPage(sp);
    }
    if (window.innerWidth < 768) {
        chapterSidebarOpen.value = false;
    }
}

const PAGE_ASPECT = 1.414; // Standard A4 portrait aspect ratio

const rootEl = ref(null);
const bookEl = ref(null);
const initializing = ref(true);
const initError = ref(false);
const ready = ref(false);
const isFullscreen = ref(false);

// Smooth CSS Zoom & Pan state
const zoomLevel = ref(1.0);
const ZOOM_LEVELS = [1.0, 1.4, 1.8, 2.2];
const pan = ref({ x: 0, y: 0 });
const isDragging = ref(false);
let dragStart = { x: 0, y: 0 };
let panStart = { x: 0, y: 0 };

const viewModeOverride = ref(
    typeof window !== 'undefined' ? localStorage.getItem('sikhun_reader_mode') : null
);

const size = ref(computeSize());
const loaded = {};
const pageImageUrls = {};
const memoryCache = new Set();
let inflight = new Set();
let prewarmTimer = null;

const currentPos = ref(1);
const currentPage = ref(1);
const currentView = ref([]);
const jumpTarget = ref('');

const realPages = computed(() => {
    if (props.accessiblePages?.length) {
        return [...props.accessiblePages].sort((a, b) => a - b);
    }
    return Array.from({ length: Math.max(props.totalPages || 1, 1) }, (_, i) => i + 1);
});

const isDouble = computed(() => size.value.double);

const indicatorText = computed(() => {
    const total = props.totalPages;
    if (isDouble.value && currentView.value.length > 1) {
        return t('reader.pages_of', {
            start: currentView.value[0],
            end: currentView.value[currentView.value.length - 1],
            total,
        });
    }
    return t('reader.page_of', { current: currentPage.value, total });
});

const bookStyle = computed(() => {
    const { pageW, pageH, double } = size.value;
    const width = double ? pageW * 2 : pageW;
    return {
        width: `${width}px`,
        height: `${pageH}px`,
        left: `${-width / 2}px`,
        top: `${-pageH / 2}px`,
    };
});

const containerStyle = computed(() => {
    if (zoomLevel.value <= 1.0) {
        return {
            transform: 'none',
            transition: isDragging.value ? 'none' : 'transform 0.22s cubic-bezier(0.2, 0, 0, 1)',
        };
    }
    return {
        transform: `translate(${pan.value.x}px, ${pan.value.y}px) scale(${zoomLevel.value})`,
        transformOrigin: 'center center',
        transition: isDragging.value ? 'none' : 'transform 0.22s cubic-bezier(0.2, 0, 0, 1)',
        cursor: isDragging.value ? 'grabbing' : 'grab',
    };
});

function computeSize() {
    const viewportW = rootEl.value?.clientWidth ?? 0;
    const containerW = Math.max(viewportW > 0 ? viewportW : window.innerWidth - 32, 280);
    const maxH = Math.max(Math.min(window.innerHeight * 0.76, 880), 380);
    const autoDouble = window.innerWidth >= 768;
    const double = viewModeOverride.value === 'single'
        ? false
        : viewModeOverride.value === 'double'
            ? true
            : autoDouble;

    let pageW = double
        ? Math.min(Math.floor((containerW - 32) / 2), 520)
        : Math.min(containerW - 24, 620);
    let pageH = Math.round(pageW * PAGE_ASPECT);

    if (pageH > maxH) {
        pageH = Math.floor(maxH);
        pageW = Math.round(pageH / PAGE_ASPECT);
    }

    return { pageW, pageH, double };
}

function togglePageMode() {
    const nextMode = size.value.double ? 'single' : 'double';
    viewModeOverride.value = nextMode;
    try {
        localStorage.setItem('sikhun_reader_mode', nextMode);
    } catch {}
    size.value = computeSize();
    if (ready.value) {
        try {
            createTurn();
        } catch (e) {
            console.error('Turn.js mode toggle failed', e);
        }
    }
}

function pageUrl(realPage) {
    return `${props.urlPrefix ?? `/library/${props.bookId}/read`}/page/${realPage}/url`;
}

function goToRealPage(page) {
    const index = realPages.value.indexOf(Number(page));
    if (ready.value && index >= 0 && bookEl.value) {
        try {
            $(bookEl.value).turn('stop');
        } catch (e) {}
        $(bookEl.value).turn('page', index + 1);
    }
}

defineExpose({ goToRealPage });

function resolveInitialPos() {
    const target = Number(props.initialPage);
    if (!target || target < 1) return 1;

    let idx = realPages.value.indexOf(target);
    if (idx === -1) {
        let nearest = realPages.value[0];
        for (const p of realPages.value) {
            if (Math.abs(p - target) < Math.abs(nearest - target)) nearest = p;
        }
        idx = realPages.value.indexOf(nearest);
    }
    return idx >= 0 ? idx + 1 : 1;
}

function buildPages() {
    const book = $(bookEl.value);
    book.empty();
    const loading = t('reader.loading');
    const html = realPages.value
        .map(
            (p) =>
                `<div class="page" data-real="${p}"><div class="turn-page-loader"><div class="loader-spinner"></div><span>${loading}</span></div></div>`
        )
        .join('');
    book.html(html);
    book.off('contextmenu.reader').on('contextmenu.reader', '.page', (e) => e.preventDefault());
}

function applyPageImage(realPage, url) {
    pageImageUrls[realPage] = url;
    let $page = $(bookEl.value).find(`.page[data-real="${realPage}"]`).first();
    if (!$page.length && bookEl.value) {
        const turnData = $(bookEl.value).data();
        if (turnData?.pageObjs) {
            const pos = realPages.value.indexOf(Number(realPage)) + 1;
            if (turnData.pageObjs[pos]) {
                $page = turnData.pageObjs[pos];
            }
        }
    }
    if (!$page.length) return;

    if ($page.attr('data-loaded-url') === url && memoryCache.has(url)) {
        $page.children('.turn-page-loader').remove();
        return;
    }

    // Apply background image immediately so the browser starts progressive painting
    $page.attr('data-loaded-url', url);
    $page.css({
        'background-image': `url("${url}")`,
        'background-size': '100% 100%',
        'background-repeat': 'no-repeat',
        'background-position': 'center',
    });

    if (memoryCache.has(url)) {
        $page.children('.turn-page-loader').remove();
        return;
    }

    const img = new Image();
    img.onload = () => {
        memoryCache.add(url);
        const loader = $page.children('.turn-page-loader');
        if (loader.length) {
            loader.fadeOut(80, function () {
                $(this).remove();
            });
        }
    };
    img.onerror = () => {
        loaded[realPage] = false;
        const loader = $page.children('.turn-page-loader');
        if (loader.length) {
            loader.html(`
                <span class="text-red-500 mb-1">${t('reader.load_failed')}</span>
                <button type="button" class="retry-btn text-xs text-indigo-600 underline hover:text-indigo-800">Retry</button>
            `);
            loader.find('.retry-btn').off('click').on('click', () => {
                delete loaded[realPage];
                delete pageImageUrls[realPage];
                ensureUrl(realPage);
            });
        }
    };
    img.src = url;
}

function ensureUrl(realPage) {
    if (loaded[realPage] || inflight.has(realPage)) return;

    // Pre-signed direct URL from server
    const direct = props.pageUrls?.[realPage];
    if (direct) {
        loaded[realPage] = true;
        applyPageImage(realPage, direct);
        return;
    }

    inflight.add(realPage);
    axios
        .get(pageUrl(realPage))
        .then(({ data }) => {
            loaded[realPage] = true;
            applyPageImage(realPage, data.url);
        })
        .catch(() => {
            const $page = $(bookEl.value).find(`.page[data-real="${realPage}"]`).first();
            const loader = $page.children('.turn-page-loader');
            if (loader.length) {
                loader.html(`
                    <span class="text-red-500 mb-1">${t('reader.load_failed')}</span>
                    <button type="button" class="retry-btn text-xs text-indigo-600 underline hover:text-indigo-800">Retry</button>
                `);
                loader.find('.retry-btn').off('click').on('click', () => {
                    delete loaded[realPage];
                    ensureUrl(realPage);
                });
            }
        })
        .finally(() => {
            inflight.delete(realPage);
        });
}

// Low-overhead pre-load of neighboring pages without flooding the network
function prewarm(realPage) {
    if (loaded[realPage] || inflight.has(realPage)) return;

    const direct = props.pageUrls?.[realPage];
    if (direct) {
        if (!memoryCache.has(direct)) {
            inflight.add(realPage);
            const img = new Image();
            img.onload = () => {
                memoryCache.add(direct);
                inflight.delete(realPage);
                loaded[realPage] = true;
                applyPageImage(realPage, direct);
            };
            img.onerror = () => inflight.delete(realPage);
            img.src = direct;
        } else {
            loaded[realPage] = true;
            applyPageImage(realPage, direct);
        }
        return;
    }

    inflight.add(realPage);
    axios
        .get(pageUrl(realPage))
        .then(({ data }) => {
            if (!memoryCache.has(data.url)) {
                const img = new Image();
                img.onload = () => {
                    memoryCache.add(data.url);
                    inflight.delete(realPage);
                    loaded[realPage] = true;
                    applyPageImage(realPage, data.url);
                };
                img.onerror = () => inflight.delete(realPage);
                img.src = data.url;
            } else {
                inflight.delete(realPage);
                loaded[realPage] = true;
                applyPageImage(realPage, data.url);
            }
        })
        .catch(() => {})
        .finally(() => {
            inflight.delete(realPage);
        });
}

function loadView(view, prefetch = true) {
    if (!Array.isArray(view)) return;
    const seen = new Set();

    // 1. Visible spread has absolute priority — load immediately!
    view.forEach((pos) => {
        if (pos > 0) {
            const real = realPages.value[pos - 1];
            if (real !== undefined) {
                const knownUrl = pageImageUrls[real] || props.pageUrls?.[real];
                if (knownUrl) {
                    applyPageImage(real, knownUrl);
                } else if (!seen.has(real)) {
                    seen.add(real);
                    ensureUrl(real);
                }
            }
        }
    });

    // 2. Prefetch nearby pages only after the user rests on the page (debounced 250ms)
    if (prefetch) {
        window.clearTimeout(prewarmTimer);
        prewarmTimer = window.setTimeout(() => {
            const activePos = view.filter((p) => p > 0);
            const maxPos = Math.max(...activePos, 1);
            const minPos = Math.min(...activePos, 1);

            // Light prefetch: next 2 pages and previous 1 page
            const targets = [
                maxPos + 1,
                maxPos + 2,
                minPos - 1,
            ];

            targets.forEach((pos) => {
                if (pos > 0 && pos <= realPages.value.length) {
                    const real = realPages.value[pos - 1];
                    if (real !== undefined && !seen.has(real)) {
                        seen.add(real);
                        prewarm(real);
                    }
                }
            });
        }, 250);
    }
}

function syncFromView(view) {
    if (!Array.isArray(view) || !view.length) return;
    const valid = view.filter((p) => p > 0);
    if (!valid.length) return;

    const real = valid.map((pos) => realPages.value[pos - 1]).filter((p) => p !== undefined);
    if (!real.length) return;

    currentView.value = real;
    currentPos.value = valid[0];
    currentPage.value = real[0];
    emit('page-change', currentPage.value);
    loadView(view);
}

function handleTurned(e, page, view) {
    syncFromView(view ?? [page]);
}

function createTurn() {
    const el = bookEl.value;
    if (!el) return;
    const { pageH, double } = size.value;
    const { width } = bookStyle.value;
    const $el = $(el);

    try {
        if ($el.turn('is')) $el.turn('destroy');
    } catch (err) {
        console.warn('turn:destroy skipped', err);
    }

    for (const key in loaded) delete loaded[key];
    inflight = new Set();
    buildPages();

    const startPos = Math.max(1, Math.min(currentPos.value || resolveInitialPos(), realPages.value.length));

    $el.turn({
        page: startPos,
        width,
        height: pageH,
        elevation: 50,
        duration: 320, // Snappy, super responsive page flip
        gradients: true,
        autoCenter: true,
        display: double ? 'double' : 'single',
        acceleration: true,
        when: {
            turning: (e, page, view) => {
                if (view) loadView(view);
            },
            turned: handleTurned,
        },
    });

    if ($el.turn('page') !== startPos) {
        $el.turn('page', startPos);
    }

    syncFromView($el.turn('view') ?? [startPos]);
}

async function initTurn() {
    window.jQuery = window.$ = $;
    try {
        await import('@/vendor/turnjs/turn.js');
    } catch (e) {
        if (!window.jQuery && !$.fn.turn) {
            window.jQuery = window.$ = $;
        }
        initializing.value = false;
        initError.value = true;
        console.error('Turn.js failed to initialise', e);
        return;
    }

    await nextTick();
    size.value = computeSize();
    try {
        createTurn();
    } catch (e) {
        console.error('Turn.js failed to create the flipbook', e);
        initError.value = true;
        initializing.value = false;
        return;
    }
    ready.value = true;
    initializing.value = false;
}

function goPrev() {
    if (ready.value && bookEl.value) {
        $(bookEl.value).turn('previous');
    }
}

function goNext() {
    if (ready.value && bookEl.value) {
        $(bookEl.value).turn('next');
    }
}

function jumpTo() {
    const target = parseInt(jumpTarget.value, 10);
    if (Number.isNaN(target)) return;
    const requested = Math.max(1, Math.min(target, props.totalPages));

    if (!isPageAccessible(requested)) {
        const lockedChapter = findChapterForPage(requested);
        if (lockedChapter && lockedChapter.is_locked) {
            openChapterLocker(lockedChapter, requested);
            jumpTarget.value = '';
            return;
        }
    }

    let pos = realPages.value.indexOf(requested);
    if (pos === -1) {
        let nearest = realPages.value[0];
        for (const p of realPages.value) {
            if (Math.abs(p - requested) < Math.abs(nearest - requested)) nearest = p;
        }
        pos = realPages.value.indexOf(nearest);
        jumpTarget.value = String(nearest);
        nextTick(() => turnTo(pos + 1));
        return;
    }
    turnTo(pos + 1);
    jumpTarget.value = '';
}

function turnTo(pos) {
    if (ready.value && bookEl.value) {
        try {
            $(bookEl.value).turn('stop');
        } catch (e) {}
        $(bookEl.value).turn('page', Math.max(1, Math.min(pos, realPages.value.length)));
    }
}

// ----------------- Modern Smooth Zoom & Pan -----------------

function setZoom(next) {
    const clamped = Math.min(Math.max(next, 1.0), 2.5);
    zoomLevel.value = Math.round(clamped * 100) / 100;
    if (zoomLevel.value <= 1.0) {
        pan.value = { x: 0, y: 0 };
    }
}

function zoomIn() {
    const currentIndex = ZOOM_LEVELS.findIndex((z) => z >= zoomLevel.value - 0.05);
    if (currentIndex < ZOOM_LEVELS.length - 1) {
        setZoom(ZOOM_LEVELS[currentIndex + 1]);
    } else {
        setZoom(Math.min(zoomLevel.value + 0.3, 2.5));
    }
}

function zoomOut() {
    const currentIndex = ZOOM_LEVELS.findIndex((z) => z >= zoomLevel.value - 0.05);
    if (currentIndex > 0) {
        setZoom(ZOOM_LEVELS[currentIndex - 1]);
    } else {
        resetZoom();
    }
}

function resetZoom() {
    zoomLevel.value = 1.0;
    pan.value = { x: 0, y: 0 };
}

function toggleZoom(e) {
    if (zoomLevel.value > 1.0) {
        resetZoom();
    } else {
        // Zoom into 1.8x centered towards where the user double-clicked
        if (e && rootEl.value) {
            const rect = rootEl.value.getBoundingClientRect();
            const clickX = e.clientX - rect.left - rect.width / 2;
            const clickY = e.clientY - rect.top - rect.height / 2;
            pan.value = {
                x: Math.round(-clickX * 0.7),
                y: Math.round(-clickY * 0.7),
            };
        }
        zoomLevel.value = 1.8;
    }
}

function onMouseDown(e) {
    if (zoomLevel.value <= 1.0) return;
    if (e.button !== 0) return; // Left click only
    isDragging.value = true;
    dragStart = { x: e.clientX, y: e.clientY };
    panStart = { ...pan.value };
    e.preventDefault();
}

function onMouseMove(e) {
    if (!isDragging.value) return;
    const dx = e.clientX - dragStart.x;
    const dy = e.clientY - dragStart.y;
    pan.value = {
        x: panStart.x + dx,
        y: panStart.y + dy,
    };
}

function onMouseUp() {
    isDragging.value = false;
}

function onTouchStart(e) {
    if (zoomLevel.value <= 1.0 || e.touches.length !== 1) return;
    isDragging.value = true;
    dragStart = { x: e.touches[0].clientX, y: e.touches[0].clientY };
    panStart = { ...pan.value };
}

function onTouchMove(e) {
    if (!isDragging.value || e.touches.length !== 1) return;
    const dx = e.touches[0].clientX - dragStart.x;
    const dy = e.touches[0].clientY - dragStart.y;
    pan.value = {
        x: panStart.x + dx,
        y: panStart.y + dy,
    };
}

function onTouchEnd() {
    isDragging.value = false;
}

function onWheel(e) {
    // Zoom with Ctrl + Wheel or when already zoomed
    if (e.ctrlKey || zoomLevel.value > 1.0) {
        e.preventDefault();
        const delta = e.deltaY < 0 ? 0.15 : -0.15;
        setZoom(zoomLevel.value + delta);
    }
}

function toggleFullscreen() {
    if (!document.fullscreenElement) {
        rootEl.value?.requestFullscreen().catch(() => {});
        isFullscreen.value = true;
    } else {
        document.exitFullscreen().catch(() => {});
        isFullscreen.value = false;
    }
}

function onFullscreenChange() {
    isFullscreen.value = Boolean(document.fullscreenElement);
    onResize();
}

function onKeydown(e) {
    if (e.target.closest('input')) return;
    if (e.key === 'Escape') {
        if (chapterSidebarOpen.value) {
            e.preventDefault();
            chapterSidebarOpen.value = false;
            return;
        }
        if (zoomLevel.value > 1.0) {
            e.preventDefault();
            resetZoom();
        }
        return;
    }
    if (e.key === 'ArrowRight') goNext();
    else if (e.key === 'ArrowLeft') goPrev();
    else if (e.key === 'Home') turnTo(1);
    else if (e.key === 'End') turnTo(realPages.value.length);
}

let resizeTimer = 0;
function onResize() {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(() => {
        const next = computeSize();
        if (next.double !== size.value.double || Math.abs(next.pageW - size.value.pageW) > 4) {
            size.value = next;
            if (!ready.value) return;
            try {
                createTurn();
            } catch (e) {
                console.error('Turn.js resize failed', e);
            }
        }
    }, 200);
}

onMounted(() => {
    const startPos = resolveInitialPos();
    currentPos.value = startPos;
    currentPage.value = realPages.value[startPos - 1] ?? 1;

    initTurn();
    window.addEventListener('keydown', onKeydown);
    window.addEventListener('resize', onResize);
    document.addEventListener('fullscreenchange', onFullscreenChange);
});

onBeforeUnmount(() => {
    window.clearTimeout(resizeTimer);
    window.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onResize);
    document.removeEventListener('fullscreenchange', onFullscreenChange);

    if (bookEl.value && $.fn.turn) {
        try {
            const $el = $(bookEl.value);
            if ($el.turn('is')) $el.turn('destroy');
        } catch (e) {
            /* already torn down */
        }
    }
});
</script>

<template>
    <div
        ref="rootEl"
        class="flipbook-viewport turn-reader relative select-none rounded-2xl bg-slate-100 dark:bg-neutral-900 border border-slate-200/90 dark:border-neutral-800 shadow-xl overflow-hidden flex flex-col justify-center items-center transition-colors duration-200"
        :class="{ 'is-zoomed': zoomLevel > 1.0, 'is-fullscreen': isFullscreen }"
        :style="{ height: isFullscreen ? '100vh' : `${size.pageH + 40}px` }"
        @mousedown="onMouseDown"
        @mousemove="onMouseMove"
        @mouseup="onMouseUp"
        @mouseleave="onMouseUp"
        @touchstart.passive="onTouchStart"
        @touchmove.passive="onTouchMove"
        @touchend.passive="onTouchEnd"
        @wheel.passive="onWheel"
        @dblclick="toggleZoom"
    >
        <!-- Floating Chapter Sidebar Toggle Button (Top-Left) -->
        <div v-if="chapters?.length" class="absolute top-3 left-3 z-30 flex items-center">
            <button
                type="button"
                class="flex items-center gap-2 bg-white/95 dark:bg-black/75 backdrop-blur-md px-3.5 py-1.5 rounded-full border border-slate-200/90 dark:border-white/10 shadow-md text-slate-800 dark:text-white text-xs font-semibold hover:bg-slate-50 dark:hover:bg-neutral-800 transition-all hover:scale-105 active:scale-95"
                :class="{ 'ring-2 ring-[var(--primary)] text-[var(--primary)]': chapterSidebarOpen }"
                title="Chapters / সূচিপত্র"
                aria-label="Toggle Chapter Sidebar"
                @click.stop="chapterSidebarOpen = !chapterSidebarOpen"
            >
                <Bars3BottomLeftIcon class="w-4 h-4 text-[var(--primary)]" />
                <span>Chapter</span>
                <span class="rounded-full bg-[var(--primary)]/15 text-[var(--primary)] px-1.5 py-0.2 text-[10px] font-bold">
                    {{ chapters.length }}
                </span>
            </button>
        </div>

        <!-- Backdrop overlay when Chapter Sidebar is open -->
        <div
            v-if="chapterSidebarOpen"
            class="absolute inset-0 z-35 bg-black/40 backdrop-blur-[2px] transition-opacity"
            @click.stop="chapterSidebarOpen = false"
        ></div>

        <!-- Slide-out Chapter Sidebar Drawer -->
        <aside
            v-if="chapters?.length"
            class="absolute inset-y-0 left-0 z-40 w-72 sm:w-84 max-w-[85vw] bg-white/95 dark:bg-neutral-900/95 backdrop-blur-xl border-r border-slate-200 dark:border-neutral-800 shadow-2xl flex flex-col transition-transform duration-300 ease-in-out text-left"
            :class="chapterSidebarOpen ? 'translate-x-0' : '-translate-x-full pointer-events-none'"
            @click.stop
        >
            <!-- Drawer Header -->
            <div class="p-4 border-b border-slate-200/80 dark:border-neutral-800 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-[var(--primary)]/15 text-[var(--primary)] flex items-center justify-center font-bold">
                        <BookOpenIcon class="w-4 h-4" />
                    </div>
                    <div>
                        <h3 class="font-heading font-bold text-sm text-slate-900 dark:text-white">Chapters / সূচিপত্র</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ chapters.length }} chapters found</p>
                    </div>
                </div>
                <button
                    type="button"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-neutral-800 transition-colors"
                    title="Close"
                    @click="chapterSidebarOpen = false"
                >
                    <XMarkIcon class="w-5 h-5" />
                </button>
            </div>

            <!-- Chapter Search -->
            <div v-if="chapters.length > 5" class="p-3 border-b border-slate-200/60 dark:border-neutral-800/60">
                <div class="relative">
                    <MagnifyingGlassIcon class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" />
                    <input
                        v-model="chapterSearch"
                        type="text"
                        placeholder="Search chapter..."
                        class="w-full pl-9 pr-3 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-neutral-800 bg-slate-50 dark:bg-neutral-800/80 text-slate-800 dark:text-white focus:outline-none focus:border-[var(--primary)]"
                    />
                </div>
            </div>

            <!-- Chapter List -->
            <div class="flex-1 overflow-y-auto p-3 space-y-1.5 custom-scrollbar">
                <div
                    v-for="c in filteredChapters"
                    :key="c.id || c.start_page"
                    class="group p-2.5 rounded-xl border transition-all text-left cursor-pointer flex flex-col gap-1"
                    :class="isCurrentChapter(c)
                        ? 'border-[var(--primary)] bg-[var(--primary)]/10 text-[var(--primary)] shadow-xs'
                        : 'border-transparent hover:border-slate-200 dark:hover:border-neutral-800 hover:bg-slate-100/70 dark:hover:bg-neutral-800/60 text-slate-700 dark:text-slate-200'"
                    @click="selectChapter(c)"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-bold tracking-wider px-1.5 py-0.5 rounded-md"
                            :class="isCurrentChapter(c) ? 'bg-[var(--primary)] text-white' : 'bg-slate-200/80 dark:bg-neutral-800 text-slate-600 dark:text-slate-400'">
                            {{ formatChapterLabel(c) }}
                        </span>

                        <div class="flex items-center gap-1.5">
                            <span v-if="c.is_locked" class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-600 dark:text-amber-400 bg-amber-500/15 px-1.5 py-0.5 rounded-md">
                                <LockClosedIcon class="w-3 h-3" />
                                <span>৳{{ c.price }}</span>
                            </span>
                            <span v-else-if="c.is_free" class="inline-flex items-center text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 bg-emerald-500/15 px-1.5 py-0.5 rounded-md">
                                {{ locale === 'bn' ? 'ফ্রি' : 'Free' }}
                            </span>
                            <span v-else-if="c.is_owned" class="inline-flex items-center gap-0.5 text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 bg-emerald-500/15 px-1.5 py-0.5 rounded-md">
                                <CheckBadgeIcon class="w-3 h-3" />
                                {{ locale === 'bn' ? 'সংগৃহীত' : 'Owned' }}
                            </span>

                            <span v-if="isCurrentChapter(c)" class="text-[10px] font-semibold text-[var(--primary)] flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-[var(--primary)] animate-pulse"></span>
                                {{ locale === 'bn' ? 'চলমান' : 'Reading' }}
                            </span>
                        </div>
                    </div>

                    <div class="font-medium text-xs leading-snug line-clamp-2">
                        {{ c.title }}
                    </div>

                    <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono">
                        {{ formatPageRange(c.start_page, c.end_page) }}
                    </div>
                </div>

                <div v-if="!filteredChapters.length" class="text-center py-8 text-xs text-slate-400">
                    No matching chapters found.
                </div>
            </div>
        </aside>

        <!-- Floating Header Controls (Zoom + Fullscreen) -->
        <div class="absolute top-3 right-3 z-30 flex items-center gap-1.5 bg-white/90 dark:bg-black/70 backdrop-blur-md px-3 py-1.5 rounded-full border border-slate-200/90 dark:border-white/10 shadow-md text-slate-700 dark:text-white">
            <span v-if="zoomLevel > 1.0" class="text-xs font-semibold text-slate-800 dark:text-white/90 mr-1">
                {{ Math.round(zoomLevel * 100) }}%
            </span>

            <button
                v-if="zoomLevel > 1.0"
                type="button"
                class="zoom-btn"
                title="Reset Zoom (ESC)"
                aria-label="Reset Zoom"
                @click.stop="resetZoom"
            >
                <ArrowPathIcon class="w-4 h-4" />
            </button>

            <button
                type="button"
                class="zoom-btn"
                :disabled="zoomLevel <= 1.0"
                title="Zoom Out"
                aria-label="Zoom Out"
                @click.stop="zoomOut"
            >
                <MagnifyingGlassMinusIcon class="w-4 h-4" />
            </button>

            <button
                type="button"
                class="zoom-btn"
                :disabled="zoomLevel >= 2.5"
                title="Zoom In"
                aria-label="Zoom In"
                @click.stop="zoomIn"
            >
                <MagnifyingGlassPlusIcon class="w-4 h-4" />
            </button>

            <div class="w-px h-4 bg-slate-300 dark:bg-white/20 mx-1"></div>

            <button
                type="button"
                class="zoom-btn flex items-center gap-1 !w-auto px-2"
                :title="isDouble
                    ? (locale === 'bn' ? 'একক পৃষ্ঠা মোড' : 'Switch to Single Page')
                    : (locale === 'bn' ? 'দুই পৃষ্ঠা মোড' : 'Switch to Double Page')"
                :aria-label="isDouble ? 'Single Page Mode' : 'Double Page Mode'"
                @click.stop="togglePageMode"
            >
                <DocumentIcon v-if="isDouble" class="w-4 h-4" />
                <BookOpenIcon v-else class="w-4 h-4" />
                <span class="hidden sm:inline text-[11px] font-semibold">
                    {{ isDouble ? (locale === 'bn' ? '১ পৃষ্ঠা' : '1 Page') : (locale === 'bn' ? '২ পৃষ্ঠা' : '2 Pages') }}
                </span>
            </button>

            <div class="w-px h-4 bg-slate-300 dark:bg-white/20 mx-1"></div>

            <button
                type="button"
                class="zoom-btn"
                :title="isFullscreen ? 'Exit Fullscreen' : 'Fullscreen'"
                :aria-label="isFullscreen ? 'Exit Fullscreen' : 'Fullscreen'"
                @click.stop="toggleFullscreen"
            >
                <ArrowsPointingInIcon v-if="isFullscreen" class="w-4 h-4" />
                <ArrowsPointingOutIcon v-else class="w-4 h-4" />
            </button>
        </div>

        <div v-if="initError" class="absolute inset-0 z-20 flex flex-col items-center justify-center text-sm text-red-500 gap-2">
            <span>{{ t('reader.load_failed') }}</span>
            <button type="button" @click="initTurn" class="px-3 py-1 bg-slate-200 dark:bg-white/10 hover:bg-slate-300 dark:hover:bg-white/20 rounded text-xs text-slate-800 dark:text-white">
                Retry
            </button>
        </div>

        <div v-else-if="!realPages.length" class="absolute inset-0 z-20 flex items-center justify-center text-sm text-slate-500 dark:text-white/60">
            {{ t('reader.load_failed') }}
        </div>

        <template v-else>
            <div
                v-if="initializing"
                class="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 bg-white/80 dark:bg-neutral-900/90 text-sm text-slate-700 dark:text-white/80"
            >
                <div class="w-8 h-8 border-2 border-indigo-500 border-t-transparent rounded-full animate-spin"></div>
                <span>{{ t('reader.loading') }}</span>
            </div>

            <!-- Book Container with dynamic CSS Pan & Zoom -->
            <div class="container" :style="containerStyle">
                <div ref="bookEl" class="flipbook" :style="bookStyle"></div>
            </div>
        </template>
    </div>

    <!-- Bottom Navigation Bar -->
    <div class="mt-5 flex items-center justify-center gap-4 text-sm">
        <button
            type="button"
            class="reader-ctrl"
            :aria-label="t('reader.prev')"
            :disabled="!ready || currentPos <= 1"
            @click="goPrev"
        >
            <ChevronLeftIcon class="w-5 h-5" />
        </button>

        <div class="flex items-center gap-2 text-[var(--text-muted)] bg-[var(--surface)] border border-[var(--border)] px-3 py-1.5 rounded-xl shadow-sm">
            <input
                type="number"
                min="1"
                :max="totalPages"
                v-model.number="jumpTarget"
                :placeholder="String(currentPage)"
                :disabled="!ready"
                @keydown.enter="jumpTo"
                class="w-14 rounded-md border border-[var(--border)] bg-[var(--surface2)] px-2 py-0.5 text-center text-sm font-semibold outline-none focus:border-[var(--primary)] disabled:opacity-50"
            />
            <span class="font-medium text-xs sm:text-sm">{{ indicatorText }}</span>
        </div>

        <button
            type="button"
            class="reader-ctrl"
            :aria-label="t('reader.next')"
            :disabled="!ready || currentPos >= realPages.length"
            @click="goNext"
        >
            <ChevronRightIcon class="w-5 h-5" />
        </button>
    </div>

    <!-- Chapter Locker Modal -->
    <Teleport to="body">
        <div
            v-if="lockerOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm animate-fade-in"
            @click.self="closeChapterLocker"
        >
            <div class="relative w-full max-w-lg rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-2xl text-[var(--text)] overflow-hidden">
                <!-- Close button -->
                <button
                    type="button"
                    @click="closeChapterLocker"
                    class="absolute top-4 right-4 rounded-lg p-1.5 text-[var(--text-muted)] hover:bg-[var(--surface2)] hover:text-[var(--text)] transition cursor-pointer"
                >
                    <XMarkIcon class="w-5 h-5" />
                </button>

                <!-- Header -->
                <div class="flex items-center gap-3">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-500">
                        <LockClosedIcon class="w-6 h-6" />
                    </div>
                    <div>
                        <h3 class="font-heading text-lg font-bold">
                            {{ locale === 'bn' ? 'প্রিমিয়াম অধ্যায় (লক করা)' : 'Premium Chapter (Locked)' }}
                        </h3>
                        <p class="text-xs text-[var(--text-muted)]">
                            {{ locale === 'bn' ? 'এই অধ্যায়টি পড়তে হলে আনলক করতে হবে' : 'Unlock this chapter to continue reading' }}
                        </p>
                    </div>
                </div>

                <!-- Target Chapter Box -->
                <div v-if="lockerChapter" class="mt-4 rounded-xl border border-amber-500/20 bg-amber-500/5 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="inline-block rounded-md bg-amber-500/20 px-2 py-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400">
                                {{ formatChapterLabel(lockerChapter) }}
                            </span>
                            <h4 class="mt-1 font-heading text-base font-bold text-[var(--text)]">
                                {{ lockerChapter.title }}
                            </h4>
                            <div class="mt-1 text-xs text-[var(--text-muted)]">
                                {{ t('book_show.pages') }} {{ lockerChapter.start_page }} – {{ lockerChapter.end_page }}
                                <span v-if="lockerTargetPage" class="ml-1 text-amber-600 dark:text-amber-400 font-medium">
                                    ({{ locale === 'bn' ? `আপনি পৃষ্ঠা ${lockerTargetPage} পড়তে চেয়েছেন` : `Requested page ${lockerTargetPage}` }})
                                </span>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="text-xs text-[var(--text-muted)]">{{ locale === 'bn' ? 'অধ্যায়ের মূল্য' : 'Price' }}</div>
                            <div class="text-xl font-extrabold text-amber-500">
                                ৳{{ lockerChapter.price }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Alert messages -->
                <div v-if="lockerError" class="mt-3 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-600 dark:text-rose-400">
                    {{ lockerError }}
                </div>
                <div v-if="lockerSuccess" class="mt-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-xs text-emerald-600 dark:text-emerald-400">
                    {{ lockerSuccess }}
                </div>

                <!-- Single vs Multi-Selection Mode -->
                <div v-if="!lockerSelectionMode" class="mt-5 space-y-3">
                    <div class="flex flex-col gap-2.5">
                        <!-- Wallet Purchase Button -->
                        <button
                            v-if="walletBalance >= (lockerChapter?.price || 0)"
                            type="button"
                            :disabled="lockerPurchasing"
                            @click="purchaseLockerChapter('wallet')"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[var(--primary)] py-3 px-4 text-sm font-bold text-white shadow-lg shadow-orange-500/20 hover:bg-[var(--primary-hover)] transition disabled:opacity-50 cursor-pointer"
                        >
                            <WalletIcon class="w-4 h-4" />
                            <span>{{ lockerPurchasing ? (locale === 'bn' ? 'আনলক করা হচ্ছে...' : 'Unlocking...') : (locale === 'bn' ? `ওয়ালেট দিয়ে এখনই আনলক করুন (৳${lockerChapter?.price})` : `Unlock with Wallet (৳${lockerChapter?.price})`) }}</span>
                        </button>

                        <a
                            v-else
                            href="/wallet"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 py-3 px-4 text-sm font-bold text-amber-600 dark:text-amber-400 hover:bg-amber-500/20 transition cursor-pointer"
                        >
                            <WalletIcon class="w-4 h-4" />
                            <span>{{ locale === 'bn' ? `ওয়ালেট রিচার্জ করে কিনুন (ব্যালেন্স: ৳${walletBalance.toFixed(2)})` : `Recharge Wallet to Buy (Balance: ৳${walletBalance.toFixed(2)})` }}</span>
                        </a>

                        <!-- Online Payment Button -->
                        <button
                            type="button"
                            :disabled="lockerPurchasing"
                            @click="purchaseLockerChapter('zinipay')"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2.5 px-4 text-xs font-semibold text-[var(--text)] hover:border-[var(--primary)] transition disabled:opacity-50 cursor-pointer"
                        >
                            <CreditCardIcon class="w-4 h-4" />
                            <span>{{ locale === 'bn' ? 'অনলাইন পে (বিকাশ / নগদ / কার্ড)' : 'Pay Online (bKash / Nagad / Card)' }}</span>
                        </button>
                    </div>

                    <!-- Multi-chapter toggle -->
                    <div v-if="lockedChapters.length > 1" class="pt-2 border-t border-[var(--border)]">
                        <button
                            type="button"
                            @click="lockerSelectionMode = true"
                            class="w-full py-2 text-center text-xs font-semibold text-[var(--primary)] hover:underline flex items-center justify-center gap-1 cursor-pointer"
                        >
                            <ShoppingBagIcon class="w-4 h-4" />
                            <span>{{ locale === 'bn' ? `একাধিক অধ্যায় একসাথে নির্বাচন করে কিনুন (${lockedChapters.length}টি প্রিমিয়াম অধ্যায়) →` : `Select Multiple Chapters to Buy (${lockedChapters.length} available) →` }}</span>
                        </button>
                    </div>
                </div>

                <!-- Multi-Chapter Selection Mode -->
                <div v-else class="mt-4 space-y-3">
                    <div class="flex items-center justify-between text-xs text-[var(--text-muted)] pb-2 border-b border-[var(--border)]">
                        <span class="font-bold text-[var(--text)]">{{ locale === 'bn' ? 'অধ্যায় নির্বাচন (Chapter Selection)' : 'Select Chapters' }}</span>
                        <button
                            type="button"
                            @click="lockerSelectionMode = false"
                            class="text-[var(--primary)] hover:underline cursor-pointer"
                        >
                            ← {{ locale === 'bn' ? 'একক অধ্যায়ে ফিরুন' : 'Back to Single' }}
                        </button>
                    </div>

                    <div class="max-h-52 overflow-y-auto space-y-1.5 custom-scrollbar pr-1">
                        <label
                            v-for="lc in lockedChapters"
                            :key="lc.id"
                            class="flex items-center justify-between gap-2 p-2 rounded-lg border border-[var(--border)] hover:bg-[var(--surface2)] cursor-pointer text-xs transition"
                            :class="lockerSelectedChapterIds.includes(lc.id) ? 'bg-[var(--primary)]/10 border-[var(--primary)]/40' : ''"
                        >
                            <div class="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    :value="lc.id"
                                    v-model="lockerSelectedChapterIds"
                                    class="rounded text-orange-500 focus:ring-orange-500 cursor-pointer"
                                />
                                <span class="font-medium text-[var(--text)]">{{ lc.chapter_number ? `${lc.chapter_number}. ` : '' }}{{ lc.title }}</span>
                            </div>
                            <span class="font-bold text-amber-500 shrink-0">৳{{ lc.price }}</span>
                        </label>
                    </div>

                    <div class="p-3 rounded-xl bg-[var(--surface2)] flex items-center justify-between text-xs">
                        <span>{{ locale === 'bn' ? `${lockerSelectedChapterIds.length}টি অধ্যায় নির্বাচিত` : `${lockerSelectedChapterIds.length} chapters selected` }}</span>
                        <span class="text-sm font-extrabold text-[var(--text)]">
                            {{ locale === 'bn' ? 'মোট:' : 'Total:' }} ৳{{ multiTotalPrice }}
                        </span>
                    </div>

                    <div class="flex flex-col gap-2">
                        <button
                            v-if="walletBalance >= multiTotalPrice"
                            type="button"
                            :disabled="lockerPurchasing || !lockerSelectedChapterIds.length"
                            @click="purchaseMultiChapters('wallet')"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[var(--primary)] py-3 px-4 text-sm font-bold text-white shadow-lg shadow-orange-500/20 hover:bg-[var(--primary-hover)] transition disabled:opacity-50 cursor-pointer"
                        >
                            <WalletIcon class="w-4 h-4" />
                            <span>{{ lockerPurchasing ? (locale === 'bn' ? 'কেনা হচ্ছে...' : 'Processing...') : (locale === 'bn' ? `ওয়ালেট দিয়ে একবারে কিনুন (৳${multiTotalPrice})` : `Buy Selected with Wallet (৳${multiTotalPrice})`) }}</span>
                        </button>
                        <button
                            type="button"
                            :disabled="lockerPurchasing || !lockerSelectedChapterIds.length"
                            @click="purchaseMultiChapters('zinipay')"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2.5 px-4 text-xs font-semibold text-[var(--text)] hover:border-[var(--primary)] transition disabled:opacity-50 cursor-pointer"
                        >
                            <CreditCardIcon class="w-4 h-4" />
                            <span>{{ locale === 'bn' ? `অনলাইনে কিনুন (৳${multiTotalPrice})` : `Pay Online (৳${multiTotalPrice})` }}</span>
                        </button>
                    </div>
                </div>

                <!-- Footer: Back to free reading -->
                <div class="mt-4 pt-3 border-t border-[var(--border)] text-center">
                    <button
                        type="button"
                        @click="closeChapterLocker"
                        class="text-xs font-medium text-[var(--text-muted)] hover:text-[var(--text)] transition cursor-pointer"
                    >
                        {{ locale === 'bn' ? 'ফ্রি অধ্যায়গুলোতে ফিরে যান' : 'Back to free reading' }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.reader-ctrl {
    width: 2.75rem;
    height: 2.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background: color-mix(in srgb, var(--primary) 12%, transparent);
    color: var(--primary);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
    transition: all 0.15s ease;
}
.reader-ctrl:hover:not(:disabled) {
    background: color-mix(in srgb, var(--primary) 24%, transparent);
    transform: scale(1.05);
}
.reader-ctrl:disabled {
    opacity: 0.3;
    cursor: not-allowed;
}

.zoom-btn {
    width: 2rem;
    height: 2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    color: currentColor;
    background: transparent;
    transition: all 0.15s ease;
}
.zoom-btn:hover:not(:disabled) {
    background: rgba(100, 116, 139, 0.18);
    transform: scale(1.08);
}
.zoom-btn:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
</style>

<style>
/* Unscoped Turn.js container & page layout */
.turn-reader.flipbook-viewport {
    width: 100%;
}

.turn-reader.is-fullscreen {
    position: fixed !important;
    inset: 0 !important;
    z-index: 9999 !important;
    border-radius: 0 !important;
    background: #0f172a !important;
}

.turn-reader .container {
    position: absolute;
    top: 50%;
    left: 50%;
    margin: auto;
    will-change: transform;
}

.turn-reader .flipbook {
    position: absolute;
    box-shadow: 0 18px 45px -12px rgba(15, 23, 42, 0.25);
}

.turn-reader .page {
    background-color: #ffffff;
    background-repeat: no-repeat;
    background-size: 100% 100%;
    background-position: center;
    box-shadow: 0 4px 18px -2px rgba(15, 23, 42, 0.1);
    overflow: hidden;
}

/* Subtle book spine crease fold shadow in double-page mode */
.turn-reader .turn-page.odd {
    box-shadow: inset 16px 0 20px -12px rgba(15, 23, 42, 0.12);
}
.turn-reader .turn-page.even {
    box-shadow: inset -16px 0 20px -12px rgba(15, 23, 42, 0.12);
}

.turn-reader .page img,
.turn-reader .page {
    -webkit-touch-callout: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    -ms-user-select: none;
    user-select: none;
}

.turn-reader .page .turn-page-loader {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: #f8fafc;
    color: #64748b;
    font-size: 13px;
    text-align: center;
    padding: 1rem;
    gap: 8px;
    z-index: 5;
}

.turn-reader .loader-spinner {
    width: 24px;
    height: 24px;
    border: 3px solid #e2e8f0;
    border-top-color: #6366f1;
    border-radius: 50%;
    animation: turn-spin 0.8s linear infinite;
}

@keyframes turn-spin {
    to {
        transform: rotate(360deg);
    }
}
</style>
