<script setup>
import { ref, computed, watch } from 'vue';
import { Head, router, Link } from '@inertiajs/vue3';
import StudentLayout from '@/Components/Layout/StudentLayout.vue';
import Pagination from '@/Components/UI/Pagination.vue';
import { renderMath } from '@/Utils/renderMath';
import axios from 'axios';
import {
    AcademicCapIcon,
    BookOpenIcon,
    SparklesIcon,
    BoltIcon,
    FunnelIcon,
    MagnifyingGlassIcon,
    CheckCircleIcon,
    XCircleIcon,
    LockClosedIcon,
    ClockIcon,
    TrophyIcon,
    ArrowPathIcon,
    ChevronDownIcon,
    LightBulbIcon,
    BriefcaseIcon,
    XMarkIcon,
    ArrowRightIcon,
    RectangleStackIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    questions: Object,
    subjects: Array,
    exams: Array,
    filters: Object,
    typeCounts: { type: Object, default: () => ({ mcq: 0, cq: 0 }) },
    hasCqInSector: { type: Boolean, default: false },
    isPaid: Boolean,
    studentType: String,
    lockedToGoal: Boolean,
    studentGoal: String,
    activeSector: { type: String, default: 'admission' },
    sectorCounts: { type: Object, default: () => ({ admission: 0, job: 0, hsc: 0, ssc: 0 }) },
    isUnavailable: { type: Boolean, default: false },
});

const BN_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
function toBnDigits(num) {
    if (num === null || num === undefined) return '';
    return String(num).replace(/[0-9]/g, (d) => BN_DIGITS[Number(d)]);
}

// Sector Configuration
const sectors = [
    {
        key: 'admission',
        title: 'বিশ্ববিদ্যালয় ভর্তি প্রশ্নব্যাংক',
        sub: 'ঢাবি, রাবি, চবি, বুয়েট, মেডিকেল ও গুচ্ছ ভর্তি পরীক্ষার পূর্ণাঙ্গ প্রশ্ন সমাধান',
        shortTitle: 'ভর্তি পরীক্ষা',
        badge: 'ভর্তি প্রস্তুতি',
        icon: AcademicCapIcon,
        color: 'from-orange-500 to-amber-600',
    },
    {
        key: 'job',
        title: 'বিসিএস ও সরকারি চাকরি প্রশ্নব্যাংক',
        sub: 'বিসিএস প্রিলিমিনারি, সমন্বিত সরকারি ব্যাংক, বিভিন্ন মন্ত্রণালয় ও বিপিএসসি বিগত প্রশ্ন',
        shortTitle: 'বিসিএস ও চাকরি',
        badge: 'চাকরি প্রস্তুতি',
        icon: BriefcaseIcon,
        color: 'from-blue-600 to-indigo-600',
    },
    {
        key: 'hsc',
        title: 'উচ্চ মাধ্যমিক (HSC) প্রশ্নব্যাংক',
        sub: 'এইচএসসি বিজ্ঞান, মানবিক ও ব্যবসায় শিক্ষা বোর্ড প্রশ্ন ও শীর্ষ কলেজ টেস্ট পেপার',
        shortTitle: 'এইচএসসি (HSC)',
        badge: 'HSC প্রস্তুতি',
        icon: BookOpenIcon,
        color: 'from-emerald-600 to-teal-600',
    },
    {
        key: 'ssc',
        title: 'মাধ্যমিক (SSC) প্রশ্নব্যাংক',
        sub: 'এসএসসি সকল শিক্ষা বোর্ডের বিগত বছরের প্রশ্ন ও অধ্যায়ভিত্তিক অনুশীলন',
        shortTitle: 'এসএসসি (SSC)',
        badge: 'SSC প্রস্তুতি',
        icon: BookOpenIcon,
        color: 'from-purple-600 to-pink-600',
    },
    {
        key: 'university',
        title: 'বিশ্ববিদ্যালয় অ্যাকাডেমিক প্রশ্নব্যাংক',
        sub: 'স্নাতক ও সেমিস্টার ভিত্তিক অ্যাকাডেমিক প্রশ্ন ও অনুশীলন',
        shortTitle: 'বিশ্ববিদ্যালয় অ্যাকাডেমিক',
        badge: 'University',
        icon: AcademicCapIcon,
        color: 'from-violet-600 to-indigo-600',
    },
];

const activeSectors = computed(() => {
    const list = sectors.filter((s) => (props.sectorCounts?.[s.key] ?? 0) > 0);
    return list.length ? list : sectors.filter((s) => ['admission', 'job', 'hsc'].includes(s.key));
});

const currentSector = ref(props.activeSector || 'admission');
watch(() => props.activeSector, (val) => {
    if (val) currentSector.value = val;
});

const activeSectorData = computed(() => {
    return sectors.find((s) => s.key === currentSector.value) || sectors[0];
});

const isSectorUnavailable = computed(() => Boolean(props.isUnavailable));

// State for active practice interaction
const selectedAnswers = ref({}); // { [questionId]: 'A' }
const aiExplanations = ref({});  // { [questionId]: { text: '...', loading: false, show: true } }
const cqStates = ref({}); // { [questionId]: { show: bool, loading: bool, altLoading: bool, error: string, parts: [], explanation: string, alternative_answers: [], activeVersion: number } }
const searchInput = ref(props.filters?.search || '');
const activeMode = ref(props.filters?.mode || 'all'); // 'all', 'subject', 'exam'
const activeType = ref(props.filters?.type || 'all'); // 'all', 'mcq', 'cq'
const selectedSubjectId = ref(props.filters?.subject_id || '');
const selectedOriginTag = ref(props.filters?.origin_tag || '');

watch(() => props.filters, (f) => {
    if (!f) return;
    activeMode.value = f.mode || 'all';
    activeType.value = f.type || 'all';
    selectedSubjectId.value = f.subject_id || '';
    selectedOriginTag.value = f.origin_tag || '';
    searchInput.value = f.search || '';
}, { deep: true });

const showCqFilter = computed(() => Boolean(props.hasCqInSector) || (props.typeCounts?.cq ?? 0) > 0);

const subjectSearch = ref('');
const examSearch = ref('');
const showMobileDrawer = ref(false);

const filteredSubjects = computed(() => {
    if (!subjectSearch.value.trim()) return props.subjects || [];
    const q = subjectSearch.value.toLowerCase().trim();
    return (props.subjects || []).filter((s) =>
        (s.name_bn && s.name_bn.toLowerCase().includes(q)) ||
        (s.name_en && s.name_en.toLowerCase().includes(q))
    );
});

const filteredExams = computed(() => {
    if (!examSearch.value.trim()) return props.exams || [];
    const q = examSearch.value.toLowerCase().trim();
    return (props.exams || []).filter((e) =>
        (e.exam_name && e.exam_name.toLowerCase().includes(q)) ||
        (e.origin_tag && e.origin_tag.toLowerCase().includes(q)) ||
        (e.institution && e.institution.toLowerCase().includes(q))
    );
});

const selectedSubject = computed(() => {
    if (!selectedSubjectId.value) return null;
    return (props.subjects || []).find((s) => String(s.id) === String(selectedSubjectId.value));
});

const selectedExam = computed(() => {
    if (!selectedOriginTag.value) return null;
    return (props.exams || []).find((e) => e.origin_tag === selectedOriginTag.value);
});

const hasActiveFilters = computed(() => {
    return !!(selectedSubjectId.value || selectedOriginTag.value || searchInput.value || activeType.value !== 'all');
});

// Test Generator Modal State
const showTestModal = ref(false);
const testForm = ref({
    subject_id: '',
    origin_tag: '',
    question_count: 20,
    duration_minutes: 20,
    negative_marking: true,
});
const generatingTest = ref(false);
const testError = ref('');

// Switch sector
function setSector(secKey) {
    if (currentSector.value === secKey) return;
    currentSector.value = secKey;
    selectedSubjectId.value = '';
    selectedOriginTag.value = '';
    searchInput.value = '';
    activeType.value = 'all';
    router.get(
        '/question-bank',
        { sector: secKey },
        { preserveState: true, replace: true }
    );
}

function setType(qType) {
    activeType.value = qType;
    if (qType !== 'all' && Number(props.typeCounts?.[qType] || 0) === 0) {
        selectedSubjectId.value = '';
        selectedOriginTag.value = '';
    }
    applyFilter();
}

function selectSubject(id) {
    selectedSubjectId.value = String(selectedSubjectId.value) === String(id) ? '' : id;
    applyFilter();
}

function selectExam(tag) {
    selectedOriginTag.value = selectedOriginTag.value === tag ? '' : tag;
    applyFilter();
}

function setMode(mode) {
    activeMode.value = mode;
    applyFilter();
}

function applyFilter() {
    router.get(
        '/question-bank',
        {
            sector: currentSector.value,
            mode: activeMode.value !== 'all' ? activeMode.value : undefined,
            type: activeType.value !== 'all' ? activeType.value : undefined,
            subject_id: selectedSubjectId.value || undefined,
            origin_tag: selectedOriginTag.value || undefined,
            search: searchInput.value ? searchInput.value.trim() : undefined,
        },
        { preserveState: true, replace: true, preserveScroll: true }
    );
}

function resetFilters() {
    selectedSubjectId.value = '';
    selectedOriginTag.value = '';
    searchInput.value = '';
    activeMode.value = 'all';
    activeType.value = 'all';
    applyFilter();
}

// Creative Question (CQ) helpers
function cqPartsFor(q) {
    return cqStates.value[q.id]?.parts || q.options || [];
}

function cqHasSavedAnswers(q) {
    if (cqStates.value[q.id]?.hasSaved !== undefined) {
        return cqStates.value[q.id].hasSaved;
    }
    if (q.has_saved_answers !== undefined) {
        return Boolean(q.has_saved_answers);
    }
    const parts = q.options || [];
    return parts.some((p) => Boolean(p.has_answer || p.answer)) || Boolean(q.explanation);
}

function cqAlternativesFor(q) {
    return cqStates.value[q.id]?.alternative_answers ?? q.alternative_answers ?? [];
}

function cqPartAnswer(q, part) {
    const state = cqStates.value[q.id];
    const ver = state?.activeVersion ?? -1;
    if (ver >= 0) {
        const alts = cqAlternativesFor(q);
        if (alts[ver]?.answers?.[part.key]) {
            return alts[ver].answers[part.key];
        }
    }
    return part.answer || null;
}

function toggleSavedCqAnswer(q) {
    if (!cqStates.value[q.id]) {
        cqStates.value[q.id] = {
            show: true,
            loading: false,
            altLoading: false,
            error: '',
            parts: q.options || [],
            explanation: q.explanation || '',
            alternative_answers: q.alternative_answers || [],
            activeVersion: -1,
            hasSaved: cqHasSavedAnswers(q),
        };
    } else {
        cqStates.value[q.id].show = !cqStates.value[q.id].show;
    }
}

async function requestCqAnswer(q, regenerate = false) {
    if (regenerate && !props.isPaid) return;

    if (!cqStates.value[q.id]) {
        cqStates.value[q.id] = {
            show: true,
            loading: !regenerate,
            altLoading: regenerate,
            error: '',
            parts: q.options || [],
            explanation: q.explanation || '',
            alternative_answers: q.alternative_answers || [],
            activeVersion: -1,
            hasSaved: cqHasSavedAnswers(q),
        };
    } else {
        cqStates.value[q.id].show = true;
        cqStates.value[q.id].error = '';
        if (regenerate) cqStates.value[q.id].altLoading = true;
        else cqStates.value[q.id].loading = true;
    }

    try {
        const res = await axios.post(`/question-bank/${q.id}/cq-answer`, { regenerate });
        if (res.data.success) {
            cqStates.value[q.id].parts = res.data.parts || [];
            cqStates.value[q.id].explanation = res.data.explanation || '';
            cqStates.value[q.id].alternative_answers = res.data.alternative_answers || [];
            cqStates.value[q.id].hasSaved = true;
            if (regenerate && cqStates.value[q.id].alternative_answers.length > 0) {
                cqStates.value[q.id].activeVersion = cqStates.value[q.id].alternative_answers.length - 1;
            }
        } else {
            cqStates.value[q.id].error = res.data.message || 'উত্তর তৈরি করা যায়নি।';
        }
    } catch (e) {
        cqStates.value[q.id].error = e.response?.data?.message || 'AI উত্তর তৈরিতে সাময়িক সমস্যা হয়েছে।';
    } finally {
        cqStates.value[q.id].loading = false;
        cqStates.value[q.id].altLoading = false;
    }
}

// Option selection & immediate feedback
function selectOption(qId, key) {
    if (selectedAnswers.value[qId]) return;
    selectedAnswers.value[qId] = key;
}

// AI Explainer
async function requestAiExplain(q) {
    if (aiExplanations.value[q.id]?.text) {
        aiExplanations.value[q.id].show = !aiExplanations.value[q.id].show;
        return;
    }

    aiExplanations.value[q.id] = { text: '', loading: true, show: true };

    try {
        const response = await axios.post(`/question-bank/${q.id}/ai-explain`);
        if (response.data.success && response.data.explanation) {
            aiExplanations.value[q.id].text = response.data.explanation;
        } else {
            aiExplanations.value[q.id].text = q.explanation || 'ব্যাখ্যা বর্তমানে উপলব্ধ নেই।';
        }
    } catch (e) {
        aiExplanations.value[q.id].text = q.explanation || 'AI ব্যাখ্যা তৈরিতে সাময়িক বিঘ্ন ঘটেছে। দয়া করে কিছুক্ষণ পর আবার চেষ্টা করুন।';
    } finally {
        aiExplanations.value[q.id].loading = false;
    }
}

// Generate Custom Test
async function handleGenerateTest() {
    if (!props.isPaid) return;

    generatingTest.value = true;
    testError.value = '';

    try {
        const res = await axios.post('/question-bank/generate-test', {
            ...testForm.value,
            sector: currentSector.value,
        });
        if (res.data.success && res.data.redirect_url) {
            window.location.href = res.data.redirect_url;
        }
    } catch (err) {
        testError.value = err.response?.data?.message || 'মক টেস্ট তৈরি করতে সমস্যা হয়েছে। আবার চেষ্টা করুন।';
    } finally {
        generatingTest.value = false;
    }
}
</script>

<template>
    <Head title="প্রশ্নব্যাংক ও অনুশীলন | Sikhun.com" />
    <StudentLayout>
        <!-- Sector Selector Navigation Pills (All Students & Guests) -->
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <nav class="flex flex-wrap items-center gap-2" aria-label="Question Bank Sectors">
                <button
                    v-for="sec in activeSectors"
                    :key="sec.key"
                    @click="setSector(sec.key)"
                    type="button"
                    class="flex items-center gap-2 rounded-2xl px-4 py-2.5 text-xs font-bold transition-all cursor-pointer shadow-xs"
                    :class="[
                        currentSector === sec.key
                            ? 'bg-[var(--primary)] text-white shadow-md shadow-[var(--primary)]/20 ring-2 ring-[var(--primary)]/30'
                            : 'border border-[var(--border)] bg-[var(--surface)] text-[var(--text-muted)] hover:border-[var(--primary)]/40 hover:text-[var(--text)]'
                    ]"
                >
                    <component :is="sec.icon" class="h-4 w-4 shrink-0" />
                    <span>{{ sec.shortTitle }}</span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-mono font-bold"
                        :class="[
                            currentSector === sec.key
                                ? 'bg-white/20 text-white'
                                : (props.sectorCounts?.[sec.key] > 0
                                    ? 'bg-[var(--surface2)] text-[var(--text)]'
                                    : 'bg-amber-500/10 text-amber-600 dark:text-amber-400')
                        ]"
                    >
                        {{ props.sectorCounts?.[sec.key] > 0 ? toBnDigits(props.sectorCounts[sec.key]) : 'শীঘ্রই' }}
                    </span>
                </button>
            </nav>

            <Link
                v-if="props.studentGoal"
                href="/profile/settings"
                class="inline-flex items-center gap-1 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-3 py-1.5 text-xs font-semibold text-[var(--primary)] hover:border-[var(--primary)]/40 transition"
            >
                <span>শিক্ষা লক্ষ্য পরিবর্তন করুন</span>
                <ArrowRightIcon class="h-3.5 w-3.5" />
            </Link>
        </div>

        <!-- Unavailable / Coming Soon state for SSC, HSC, and University students -->
        <div v-if="isSectorUnavailable" class="mb-6 rounded-3xl border border-dashed border-amber-500/30 bg-amber-500/5 p-8 md:p-12 text-center">
            <LockClosedIcon class="mx-auto h-14 w-14 text-amber-500/70" />
            <h3 class="mt-4 font-heading text-xl font-bold text-[var(--text)]">{{ activeSectorData.shortTitle }} প্রশ্নব্যাংক এখনো চালু হয়নি</h3>
            <p class="mt-2 text-sm text-[var(--text-muted)] max-w-lg mx-auto leading-relaxed">
                বর্তমানে শুধুমাত্র বিশ্ববিদ্যালয় ভর্তি ও বিসিএস/চাকরি প্রস্তুতি প্রশ্নব্যাংক চালু রয়েছে। SSC, HSC এবং বিশ্ববিদ্যালয় অ্যাকাডেমিক শিক্ষার্থীদের জন্য প্রশ্নব্যাংক শীঘ্রই যুক্ত করা হবে।
            </p>
            <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                <Link href="/dashboard" class="inline-flex items-center gap-1.5 rounded-xl border border-[var(--border)] bg-[var(--surface)] px-5 py-2.5 text-xs font-bold text-[var(--text)] hover:border-[var(--primary)]/40 transition">
                    ড্যাশবোর্ডে ফিরে যান
                </Link>
                <Link href="/profile/settings" class="inline-flex items-center gap-1.5 rounded-xl bg-[var(--primary)] px-5 py-2.5 text-xs font-bold text-white shadow-md hover:opacity-95 transition">
                    স্টাডি লক্ষ্য পরিবর্তন করুন
                </Link>
            </div>
        </div>

        <template v-else>
        <!-- Top Hero Banner with Sector Badge & Title -->
        <header
            class="relative mb-6 overflow-hidden rounded-3xl bg-gradient-to-r p-6 text-white shadow-xl md:p-8 transition-colors duration-500"
            :class="activeSectorData.color"
        >
            <div class="relative z-10 flex flex-col justify-between gap-4 md:flex-row md:items-center">
                <div>
                    <div class="mb-2 inline-flex items-center gap-2 rounded-full bg-white/20 px-3 py-1 text-xs font-semibold backdrop-blur-md">
                        <component :is="activeSectorData.icon" class="h-4 w-4" />
                        <span>{{ activeSectorData.badge }}</span>
                        <span v-if="props.sectorCounts?.[currentSector] > 0" class="ml-1 opacity-90 font-mono">
                            · {{ toBnDigits(props.sectorCounts[currentSector]) }} টি প্রশ্ন
                        </span>
                    </div>
                    <h1 class="font-heading text-2xl font-black tracking-tight sm:text-3xl">
                        {{ activeSectorData.title }}
                    </h1>
                    <p class="mt-1 text-sm text-white/90 max-w-2xl">
                        {{ activeSectorData.sub }}
                    </p>
                </div>

                <!-- Action Buttons: Generate Mock Test, Flashcards, Mistakes, Circulars -->
                <div class="flex flex-wrap items-center gap-2 sm:gap-3">
                    <Link
                        :href="'/flashcards/create?source_type=question_bank&sector=' + currentSector + (selectedSubjectId ? '&subject_id=' + selectedSubjectId : '') + (selectedOriginTag ? '&origin_tag=' + encodeURIComponent(selectedOriginTag) : '')"
                        class="flex items-center gap-1.5 rounded-2xl bg-white/20 hover:bg-white/30 backdrop-blur-md px-4 py-2.5 font-heading text-xs font-bold text-white transition-all shadow-sm"
                    >
                        <RectangleStackIcon class="h-4 w-4 text-emerald-300" />
                        <span>ফ্ল্যাশকার্ড তৈরি করুন</span>
                    </Link>
                    <Link
                        href="/mistakes"
                        class="flex items-center gap-1.5 rounded-2xl bg-white/20 hover:bg-white/30 backdrop-blur-md px-4 py-2.5 font-heading text-xs font-bold text-white transition-all shadow-sm"
                    >
                        <SparklesIcon class="h-4 w-4 text-amber-300" />
                        <span>ভুল প্রশ্নের খাতা</span>
                    </Link>
                    <Link
                        v-if="currentSector === 'admission'"
                        href="/admission-notice"
                        class="flex items-center gap-1.5 rounded-2xl bg-white/20 hover:bg-white/30 backdrop-blur-md px-4 py-2.5 font-heading text-xs font-bold text-white transition-all shadow-sm"
                    >
                        <span>📢 ভর্তি সার্কুলার</span>
                    </Link>
                    <Link
                        v-if="currentSector === 'job'"
                        href="/job-news"
                        class="flex items-center gap-1.5 rounded-2xl bg-white/20 hover:bg-white/30 backdrop-blur-md px-4 py-2.5 font-heading text-xs font-bold text-white transition-all shadow-sm"
                    >
                        <span>💼 চাকরির খবর</span>
                    </Link>
                    <button
                        type="button"
                        @click="showTestModal = true"
                        class="group flex items-center gap-2 rounded-2xl bg-white px-5 py-2.5 font-heading text-xs font-bold text-gray-900 shadow-lg shadow-black/10 transition-all hover:bg-white/95 hover:shadow-xl active:scale-95 cursor-pointer"
                    >
                        <BoltIcon class="h-4.5 w-4.5 text-amber-500 transition-transform group-hover:rotate-12" />
                        <span>কাস্টম মক টেস্ট</span>
                        <span v-if="!isPaid" class="flex items-center gap-1 rounded-full bg-amber-500/10 px-2 py-0.5 text-[10px] font-bold text-amber-700">
                            <LockClosedIcon class="h-3 w-3" /> Pro
                        </span>
                    </button>
                </div>
            </div>

            <!-- Background decorative elements -->
            <div class="pointer-events-none absolute -right-10 -bottom-10 h-64 w-64 rounded-full bg-white/10 blur-2xl"></div>
            <div class="pointer-events-none absolute -left-10 -top-10 h-64 w-64 rounded-full bg-black/10 blur-2xl"></div>
        </header>

        <!-- Main Content Grid with Dedicated Sidebar -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- ================= LEFT SIDEBAR (Desktop) ================= -->
            <aside class="hidden lg:block lg:col-span-4 xl:col-span-3.5 space-y-5 sticky top-20">
                <!-- Search & Reset Box -->
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-xs">
                    <form @submit.prevent="applyFilter" class="relative">
                        <MagnifyingGlassIcon class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-[var(--text-muted)]" />
                        <input
                            v-model="searchInput"
                            type="text"
                            placeholder="প্রশ্ন বা বিষয় খুঁজুন..."
                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2 pl-9 pr-3 text-xs text-[var(--text)] placeholder-[var(--text-muted)] focus:border-[var(--primary)] focus:outline-none focus:ring-1 focus:ring-[var(--primary)]"
                        />
                    </form>

                    <!-- Active Mode Switcher -->
                    <div class="mt-3 grid grid-cols-3 gap-1 rounded-xl bg-[var(--surface2)] p-1 text-[11px] font-bold">
                        <button
                            type="button"
                            @click="setMode('all')"
                            class="rounded-lg py-1.5 transition text-center cursor-pointer"
                            :class="activeMode === 'all' ? 'bg-[var(--surface)] text-[var(--primary)] shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            সব
                        </button>
                        <button
                            type="button"
                            @click="setMode('subject')"
                            class="rounded-lg py-1.5 transition text-center cursor-pointer"
                            :class="activeMode === 'subject' ? 'bg-[var(--surface)] text-[var(--primary)] shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            বিষয়
                        </button>
                        <button
                            type="button"
                            @click="setMode('exam')"
                            class="rounded-lg py-1.5 transition text-center cursor-pointer"
                            :class="activeMode === 'exam' ? 'bg-[var(--surface)] text-[var(--primary)] shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            পরীক্ষা
                        </button>
                    </div>

                    <!-- Question Type Filter: All / MCQ / CQ (shown when CQ questions exist in this sector) -->
                    <div v-if="showCqFilter" class="mt-2.5 grid grid-cols-3 gap-1 rounded-xl bg-[var(--surface2)] p-1 text-[10px] sm:text-[11px] font-bold">
                        <button
                            type="button"
                            @click="setType('all')"
                            class="rounded-lg py-1.5 px-1 transition text-center cursor-pointer truncate"
                            :class="activeType === 'all' ? 'bg-[var(--primary)] text-white shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            সব ({{ toBnDigits((props.typeCounts?.mcq || 0) + (props.typeCounts?.cq || 0)) }})
                        </button>
                        <button
                            type="button"
                            @click="setType('mcq')"
                            class="rounded-lg py-1.5 px-1 transition text-center cursor-pointer truncate"
                            :class="activeType === 'mcq' ? 'bg-[var(--primary)] text-white shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            MCQ ({{ toBnDigits(props.typeCounts?.mcq || 0) }})
                        </button>
                        <button
                            type="button"
                            @click="setType('cq')"
                            class="rounded-lg py-1.5 px-1 transition text-center cursor-pointer truncate"
                            :class="activeType === 'cq' ? 'bg-emerald-600 text-white shadow-xs' : 'text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            সৃজনশীল ({{ toBnDigits(props.typeCounts?.cq || 0) }})
                        </button>
                    </div>

                    <!-- Clear filters button if active -->
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        @click="resetFilters"
                        class="mt-3 flex w-full items-center justify-center gap-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 py-1.5 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-500/20 transition cursor-pointer"
                    >
                        <XMarkIcon class="h-3.5 w-3.5" />
                        <span>ফিল্টার মুছুন</span>
                    </button>
                </div>

                <!-- Subjects Sidebar Box -->
                <div v-if="subjects?.length" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-xs">
                    <div class="flex items-center justify-between mb-2.5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                            <BookOpenIcon class="h-3.5 w-3.5 text-[var(--primary)]" />
                            <span>বিষয়সমূহ ({{ toBnDigits(subjects.length) }})</span>
                        </h2>
                        <button
                            v-if="selectedSubjectId"
                            @click="selectSubject('')"
                            type="button"
                            class="text-[11px] font-semibold text-[var(--primary)] hover:underline cursor-pointer"
                        >
                            সকল বিষয়
                        </button>
                    </div>

                    <!-- Subject Search if more than 6 -->
                    <div v-if="subjects.length > 6" class="mb-2">
                        <input
                            v-model="subjectSearch"
                            type="text"
                            placeholder="বিষয় ফিল্টার..."
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] text-[var(--text)] placeholder-[var(--text-muted)] focus:outline-none focus:border-[var(--primary)]"
                        />
                    </div>

                    <div class="max-h-56 overflow-y-auto space-y-1 pr-1 custom-scrollbar">
                        <button
                            @click="selectSubject('')"
                            type="button"
                            class="w-full flex items-center justify-between rounded-xl px-2.5 py-1.5 text-xs font-semibold transition cursor-pointer text-left"
                            :class="!selectedSubjectId ? 'bg-[var(--primary)] text-white font-bold shadow-xs' : 'text-[var(--text)] hover:bg-[var(--surface2)]'"
                        >
                            <span>সকল বিষয়</span>
                            <span class="text-[10px] opacity-75 font-mono">ALL</span>
                        </button>
                        <button
                            v-for="sub in filteredSubjects"
                            :key="sub.id"
                            @click="selectSubject(sub.id)"
                            type="button"
                            class="w-full flex items-center justify-between rounded-xl px-2.5 py-1.5 text-xs transition cursor-pointer text-left"
                            :class="selectedSubjectId == sub.id ? 'bg-[var(--primary)] text-white font-bold shadow-xs' : 'text-[var(--text)] hover:bg-[var(--surface2)]'"
                        >
                            <span class="truncate mr-2">{{ sub.name_bn }}</span>
                            <span
                                class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-mono font-bold"
                                :class="selectedSubjectId == sub.id ? 'bg-white/25 text-white' : 'bg-[var(--surface2)] text-[var(--text-muted)]'"
                            >
                                {{ toBnDigits(sub.questions_count || 0) }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Exams Sidebar Box (No more horizontal pill wall!) -->
                <div v-if="exams?.length" class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-xs">
                    <div class="flex items-center justify-between mb-2.5">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-[var(--text-muted)] flex items-center gap-1.5">
                            <TrophyIcon class="h-3.5 w-3.5 text-amber-500" />
                            <span>পরীক্ষাসমূহ ({{ toBnDigits(exams.length) }})</span>
                        </h2>
                        <button
                            v-if="selectedOriginTag"
                            @click="selectExam('')"
                            type="button"
                            class="text-[11px] font-semibold text-[var(--primary)] hover:underline cursor-pointer"
                        >
                            সকল পরীক্ষা
                        </button>
                    </div>

                    <!-- Exam Search Input -->
                    <div class="mb-2">
                        <input
                            v-model="examSearch"
                            type="text"
                            placeholder="পরীক্ষা বা সাল খুঁজুন..."
                            class="w-full rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 text-[11px] text-[var(--text)] placeholder-[var(--text-muted)] focus:outline-none focus:border-[var(--primary)]"
                        />
                    </div>

                    <div class="max-h-72 overflow-y-auto space-y-1.5 pr-1 custom-scrollbar">
                        <button
                            @click="selectExam('')"
                            type="button"
                            class="w-full flex items-center justify-between rounded-xl px-2.5 py-2 text-xs font-semibold transition cursor-pointer text-left"
                            :class="!selectedOriginTag ? 'bg-[var(--primary)] text-white font-bold shadow-xs' : 'text-[var(--text)] hover:bg-[var(--surface2)]'"
                        >
                            <span>সকল পরীক্ষা</span>
                            <span class="text-[10px] opacity-75 font-mono">ALL</span>
                        </button>

                        <button
                            v-for="ex in filteredExams"
                            :key="ex.origin_tag"
                            @click="selectExam(ex.origin_tag)"
                            type="button"
                            class="w-full flex flex-col items-start rounded-xl px-2.5 py-2 text-xs transition cursor-pointer text-left border"
                            :class="selectedOriginTag === ex.origin_tag ? 'border-[var(--primary)] bg-[var(--primary)]/10 text-[var(--primary)] font-bold' : 'border-transparent text-[var(--text)] hover:bg-[var(--surface2)]'"
                        >
                            <div class="flex items-center justify-between w-full gap-2">
                                <span class="truncate font-semibold">{{ ex.exam_name || ex.origin_tag }}</span>
                                <span class="shrink-0 rounded-md bg-[var(--surface2)] px-1.5 py-0.5 text-[10px] font-mono text-[var(--text-muted)]">
                                    {{ toBnDigits(ex.count || 0) }} টি
                                </span>
                            </div>
                            <div v-if="ex.institution || ex.year" class="mt-0.5 text-[10px] text-[var(--text-muted)] truncate flex items-center gap-1.5">
                                <span v-if="ex.institution">{{ ex.institution }}</span>
                                <span v-if="ex.year">({{ toBnDigits(ex.year) }})</span>
                            </div>
                        </button>
                    </div>
                </div>
            </aside>

            <!-- ================= RIGHT MAIN CONTENT ================= -->
            <main class="lg:col-span-8 xl:col-span-8.5 space-y-5">
                <!-- Top Toolbar: Dropdown Selects for Subject and Exam + Mobile Trigger -->
                <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[280px]">
                        <!-- Subject Dropdown -->
                        <div class="relative min-w-[150px] flex-1 sm:max-w-[220px]">
                            <select
                                :value="selectedSubjectId"
                                @change="selectSubject($event.target.value)"
                                class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2 pl-3 pr-8 text-xs font-semibold text-[var(--text)] focus:border-[var(--primary)] focus:outline-none cursor-pointer"
                            >
                                <option value="">সকল বিষয় (Subjects)</option>
                                <option v-for="sub in subjects" :key="sub.id" :value="sub.id">
                                    {{ sub.name_bn }} ({{ toBnDigits(sub.questions_count || 0) }})
                                </option>
                            </select>
                        </div>

                        <!-- Exam Dropdown -->
                        <div class="relative min-w-[150px] flex-1 sm:max-w-[260px]">
                            <select
                                :value="selectedOriginTag"
                                @change="selectExam($event.target.value)"
                                class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-2 pl-3 pr-8 text-xs font-semibold text-[var(--text)] focus:border-[var(--primary)] focus:outline-none cursor-pointer"
                            >
                                <option value="">সকল পরীক্ষা (Exams)</option>
                                <option v-for="ex in exams" :key="ex.origin_tag" :value="ex.origin_tag">
                                    {{ ex.exam_name || ex.origin_tag }} ({{ toBnDigits(ex.count || 0) }})
                                </option>
                            </select>
                        </div>

                        <!-- Mobile Filters Trigger Button -->
                        <button
                            type="button"
                            @click="showMobileDrawer = true"
                            class="lg:hidden flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[var(--border)] bg-[var(--surface2)] text-xs font-bold text-[var(--text)] cursor-pointer"
                        >
                            <FunnelIcon class="w-4 h-4 text-[var(--primary)]" />
                            <span>ফিল্টার</span>
                            <span v-if="hasActiveFilters" class="w-2 h-2 rounded-full bg-[var(--primary)]"></span>
                        </button>
                    </div>

                    <!-- Search Input (Right aligned) -->
                    <form @submit.prevent="applyFilter" class="relative w-full sm:w-60">
                        <MagnifyingGlassIcon class="pointer-events-none absolute left-3 top-1/2 h-3.5 w-3.5 -translate-y-1/2 text-[var(--text-muted)]" />
                        <input
                            v-model="searchInput"
                            type="text"
                            placeholder="প্রশ্ন খুঁজুন..."
                            class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] py-1.5 pl-8 pr-3 text-xs text-[var(--text)] placeholder-[var(--text-muted)] focus:border-[var(--primary)] focus:outline-none"
                        />
                    </form>
                    <!-- Top Question Type Pill Strip (also accessible on mobile/desktop top bar) -->
                    <div v-if="showCqFilter" class="w-full pt-2 border-t border-[var(--border)] flex flex-wrap items-center gap-2 text-xs">
                        <span class="font-bold text-[var(--text-muted)]">প্রশ্নের ধরন:</span>
                        <button
                            type="button"
                            @click="setType('all')"
                            class="px-3 py-1 rounded-lg font-bold transition cursor-pointer"
                            :class="activeType === 'all' ? 'bg-[var(--primary)] text-white' : 'bg-[var(--surface2)] text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            সব ({{ toBnDigits((props.typeCounts?.mcq || 0) + (props.typeCounts?.cq || 0)) }})
                        </button>
                        <button
                            type="button"
                            @click="setType('mcq')"
                            class="px-3 py-1 rounded-lg font-bold transition cursor-pointer"
                            :class="activeType === 'mcq' ? 'bg-[var(--primary)] text-white' : 'bg-[var(--surface2)] text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            MCQ ({{ toBnDigits(props.typeCounts?.mcq || 0) }})
                        </button>
                        <button
                            type="button"
                            @click="setType('cq')"
                            class="px-3 py-1 rounded-lg font-bold transition cursor-pointer"
                            :class="activeType === 'cq' ? 'bg-emerald-600 text-white' : 'bg-[var(--surface2)] text-[var(--text-muted)] hover:text-[var(--text)]'"
                        >
                            সৃজনশীল / CQ ({{ toBnDigits(props.typeCounts?.cq || 0) }})
                        </button>
                    </div>
                </div>

                <!-- Active Filter Badges Strip -->
                <div v-if="hasActiveFilters" class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="text-[var(--text-muted)] font-medium">সক্রিয় ফিল্টার:</span>
                    <span v-if="selectedSubject" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[var(--primary)]/10 text-[var(--primary)] font-semibold">
                        <span>বিষয়: {{ selectedSubject.name_bn }}</span>
                        <button @click="selectSubject('')" class="hover:opacity-75 cursor-pointer">✕</button>
                    </span>
                    <span v-if="selectedExam" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400 font-semibold">
                        <span>পরীক্ষা: {{ selectedExam.exam_name || selectedExam.origin_tag }}</span>
                        <button @click="selectExam('')" class="hover:opacity-75 cursor-pointer">✕</button>
                    </span>
                    <span v-if="searchInput" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[var(--surface2)] text-[var(--text)] font-semibold">
                        <span>খোঁজা হচ্ছে: "{{ searchInput }}"</span>
                        <button @click="searchInput = ''; applyFilter();" class="hover:opacity-75 cursor-pointer">✕</button>
                    </span>
                    <button
                        @click="resetFilters"
                        class="text-[var(--text-muted)] hover:text-rose-500 transition text-[11px] font-bold cursor-pointer underline mr-auto"
                    >
                        সব মুছুন
                    </button>
                    <Link
                        v-if="selectedSubjectId || selectedOriginTag"
                        :href="'/flashcards/create?source_type=question_bank&sector=' + currentSector + (selectedSubjectId ? '&subject_id=' + selectedSubjectId : '') + (selectedOriginTag ? '&origin_tag=' + encodeURIComponent(selectedOriginTag) : '')"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 text-xs font-bold hover:bg-emerald-500/20 transition"
                    >
                        <RectangleStackIcon class="w-3.5 h-3.5" />
                        <span>এই ফিল্টারে ফ্ল্যাশকার্ড বানান</span>
                    </Link>
                </div>

                <!-- Empty State for HSC / SSC (Coming Soon notification) -->
                <div
                    v-if="(props.sectorCounts?.[currentSector] ?? 0) === 0"
                    class="rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-8 text-center shadow-sm space-y-4"
                >
                    <div class="w-16 h-16 rounded-2xl bg-amber-500/15 text-amber-500 mx-auto flex items-center justify-center text-3xl">
                        ⏳
                    </div>
                    <div>
                        <h2 class="font-heading text-xl font-bold text-[var(--text)]">
                            {{ activeSectorData.title }} দ্রুত যুক্ত করা হচ্ছে
                        </h2>
                        <p class="text-xs sm:text-sm text-[var(--text-muted)] max-w-lg mx-auto mt-1 leading-relaxed">
                            বর্তমানে শিখুনে বিশ্ববিদ্যালয় ভর্তি, বিসিএস ও চাকরি এবং এইচএসসি (HSC) প্রশ্নব্যাংক সক্রিয় রয়েছে। এসএসসি প্রশ্নব্যাংক প্রস্তুত করার কাজ চলছে।
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                        <button
                            type="button"
                            @click="setSector('hsc')"
                            class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition shadow-sm cursor-pointer flex items-center gap-1.5"
                        >
                            <BookOpenIcon class="w-4 h-4" />
                            <span>এইচএসসি (HSC) প্রশ্নব্যাংক দেখুন ({{ toBnDigits(props.sectorCounts?.hsc || 0) }})</span>
                        </button>
                        <button
                            type="button"
                            @click="setSector('admission')"
                            class="px-4 py-2.5 rounded-xl bg-orange-500 hover:bg-orange-600 text-white text-xs font-bold transition shadow-sm cursor-pointer flex items-center gap-1.5"
                        >
                            <AcademicCapIcon class="w-4 h-4" />
                            <span>বিশ্ববিদ্যালয় ভর্তি প্রশ্নব্যাংক দেখুন ({{ toBnDigits(props.sectorCounts?.admission || 0) }})</span>
                        </button>
                        <button
                            type="button"
                            @click="setSector('job')"
                            class="px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold transition shadow-sm cursor-pointer flex items-center gap-1.5"
                        >
                            <BriefcaseIcon class="w-4 h-4" />
                            <span>বিসিএস ও চাকরি প্রশ্নব্যাংক দেখুন ({{ toBnDigits(props.sectorCounts?.job || 0) }})</span>
                        </button>
                    </div>
                </div>

                <!-- Empty State if filter yields no questions -->
                <div
                    v-else-if="!questions?.data?.length"
                    class="rounded-3xl border border-dashed border-[var(--border)] bg-[var(--surface)] p-12 text-center"
                >
                    <BookOpenIcon class="h-12 w-12 text-[var(--text-muted)] mx-auto mb-3 opacity-40" />
                    <h2 class="font-heading text-base font-bold text-[var(--text)]">কোনো প্রশ্ন পাওয়া যায়নি</h2>
                    <p class="text-xs text-[var(--text-muted)] mt-1 max-w-sm mx-auto">
                        আপনার নির্বাচিত বিষয় বা পরীক্ষার কোনো প্রশ্ন এই মুহূর্তে পাওয়া যায়নি। ফিল্টার পরিবর্তন করে আবার চেষ্টা করুন।
                    </p>
                    <button
                        type="button"
                        @click="resetFilters"
                        class="mt-4 px-4 py-2 rounded-xl bg-[var(--primary)] text-white text-xs font-bold hover:opacity-90 transition cursor-pointer"
                    >
                        সকল প্রশ্ন দেখুন
                    </button>
                </div>

                <!-- Questions Stream List -->
                <div v-else class="space-y-4">
                    <article
                        v-for="(q, idx) in questions.data"
                        :key="q.id"
                        class="card rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-5 md:p-6 shadow-sm transition hover:shadow-md"
                    >
                        <!-- Question Header Strip -->
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-[var(--border)] pb-3 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-lg bg-[var(--primary)]/10 px-2.5 py-1 font-mono font-bold text-[var(--primary)]">
                                    #{{ toBnDigits((questions.current_page - 1) * questions.per_page + idx + 1) }}
                                </span>
                                <span
                                    v-if="q.question_type === 'cq'"
                                    class="rounded-lg bg-emerald-500/15 px-2.5 py-1 font-bold text-emerald-700 dark:text-emerald-300 border border-emerald-500/25"
                                >
                                    সৃজনশীল (CQ)
                                </span>
                                <span v-if="q.exam_name || q.origin_tag" class="rounded-lg border border-[var(--border)] bg-[var(--surface2)] px-2.5 py-1 font-medium text-[var(--text-muted)]">
                                    {{ q.exam_name || q.origin_tag }}
                                </span>
                                <span v-if="q.subject?.name_bn" class="rounded-lg bg-orange-500/10 px-2.5 py-1 font-medium text-orange-600 dark:text-orange-400">
                                    {{ q.subject.name_bn }}
                                </span>
                                <span v-if="q.topic_name" class="rounded-lg bg-cyan-500/10 px-2.5 py-1 font-medium text-cyan-600 dark:text-cyan-400">
                                    {{ q.topic_name }}
                                </span>
                            </div>

                            <div class="text-[11px] text-[var(--text-muted)] font-mono">
                                <template v-if="q.question_type === 'cq'">মান: ১০.০০ | ক, খ ফ্রি · গ, ঘ প্রো</template>
                                <template v-else>মান: ১.০০ | নেগেটিভ: {{ q.negative_marks ? toBnDigits(q.negative_marks) : '০.২৫' }}</template>
                            </div>
                        </div>

                        <!-- ================= CREATIVE QUESTION (CQ) VIEW ================= -->
                        <template v-if="q.question_type === 'cq'">
                            <!-- Stimulus Box -->
                            <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface2)]/70 p-4 mb-4">
                                <div class="text-[11px] font-extrabold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1.5">
                                    উদ্দীপক (Stimulus)
                                </div>
                                <div
                                    class="font-heading text-sm sm:text-base font-medium text-[var(--text)] leading-relaxed whitespace-pre-line"
                                    v-html="renderMath(q.question_text)"
                                ></div>
                            </div>

                            <!-- 4 Sub-questions (ক, খ, গ, ঘ) -->
                            <div class="space-y-2.5 mb-4">
                                <div
                                    v-for="part in cqPartsFor(q)"
                                    :key="part.key"
                                    class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-3.5"
                                >
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="flex items-start gap-2.5 text-sm font-semibold text-[var(--text)] leading-relaxed">
                                            <span
                                                class="grid h-6 w-6 shrink-0 place-items-center rounded-lg font-bold text-xs mt-0.5"
                                                :class="part.is_pro ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'"
                                            >
                                                {{ part.key }}
                                            </span>
                                            <div v-html="renderMath(part.question)"></div>
                                        </div>
                                        <span class="shrink-0 rounded-md bg-[var(--surface2)] px-2 py-0.5 text-[11px] font-mono font-bold text-[var(--text-muted)]">
                                            {{ toBnDigits(part.marks) }}
                                        </span>
                                    </div>

                                    <!-- Expanded Part Answer -->
                                    <div v-if="cqStates[q.id]?.show" class="mt-3 pt-3 border-t border-dashed border-[var(--border)]">
                                        <!-- Pro Locked Message for গ / ঘ when user is not paid -->
                                        <div
                                            v-if="part.locked"
                                            class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-amber-500/10 border border-amber-500/25 px-3.5 py-2.5 text-xs"
                                        >
                                            <span class="flex items-center gap-1.5 font-semibold text-amber-800 dark:text-amber-300">
                                                <LockClosedIcon class="h-4 w-4 shrink-0" />
                                                <span>{{ part.key === 'গ' ? 'গ (প্রয়োগমূলক)' : 'ঘ (উচ্চতর দক্ষতা)' }} উত্তরটি প্রো (Pro) প্ল্যানে আনলক করুন।</span>
                                            </span>
                                            <Link
                                                href="/plans"
                                                class="rounded-lg bg-amber-500 px-3 py-1 font-extrabold text-white hover:bg-amber-600 transition"
                                            >
                                                আপগ্রেড করুন
                                            </Link>
                                        </div>

                                        <!-- Answer Content (ক & খ free, গ & ঘ for Pro) -->
                                        <div
                                            v-else-if="cqPartAnswer(q, part)"
                                            class="rounded-xl bg-emerald-500/5 border border-emerald-500/20 p-3 text-xs sm:text-sm text-[var(--text)] leading-relaxed whitespace-pre-line"
                                        >
                                            <span class="inline-block font-extrabold text-emerald-700 dark:text-emerald-300 mb-1">
                                                {{ part.key }}-নং প্রশ্নের উত্তর:
                                            </span>
                                            <div v-html="renderMath(cqPartAnswer(q, part))"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Alternative Version Switcher (when Pro user generated alternative answers) -->
                            <div
                                v-if="cqStates[q.id]?.show && isPaid && cqAlternativesFor(q).length > 0"
                                class="mb-3 flex flex-wrap items-center gap-1.5 text-xs"
                            >
                                <span class="font-bold text-[var(--text-muted)]">উত্তর ভার্সন:</span>
                                <button
                                    type="button"
                                    @click="cqStates[q.id].activeVersion = -1"
                                    class="px-2.5 py-1 rounded-lg font-bold border transition cursor-pointer"
                                    :class="cqStates[q.id].activeVersion === -1 ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-[var(--surface2)] text-[var(--text)] border-[var(--border)]'"
                                >
                                    মূল উত্তর
                                </button>
                                <button
                                    v-for="(alt, ai) in cqAlternativesFor(q)"
                                    :key="ai"
                                    type="button"
                                    @click="cqStates[q.id].activeVersion = ai"
                                    class="px-2.5 py-1 rounded-lg font-bold border transition cursor-pointer"
                                    :class="cqStates[q.id].activeVersion === ai ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-[var(--surface2)] text-[var(--text)] border-[var(--border)]'"
                                >
                                    বিকল্প উত্তর {{ toBnDigits(ai + 1) }}
                                </button>
                            </div>

                            <!-- Fallback combined model explanation if present for Pro -->
                            <div
                                v-if="cqStates[q.id]?.show && (cqStates[q.id]?.explanation || q.explanation) && isPaid && !cqPartsFor(q).some(p => p.answer)"
                                class="mb-4 rounded-2xl border border-emerald-500/25 bg-emerald-500/5 p-3.5 text-xs sm:text-sm leading-relaxed whitespace-pre-line"
                                v-html="renderMath(cqStates[q.id]?.explanation || q.explanation)"
                            ></div>

                            <div v-if="cqStates[q.id]?.error" class="mb-3 rounded-xl bg-rose-500/10 px-3 py-2 text-xs text-rose-600 dark:text-rose-400 font-semibold">
                                {{ cqStates[q.id].error }}
                            </div>

                            <!-- CQ Footer Actions: Saved Free View vs AI Generate Button + Pro Try Another Answer -->
                            <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[var(--border)] text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <!-- Drive / DB-cached answer exists -> instant Show Answer button -->
                                    <button
                                        v-if="cqHasSavedAnswers(q)"
                                        type="button"
                                        @click="toggleSavedCqAnswer(q)"
                                        class="flex items-center gap-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3.5 py-1.5 font-bold text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300 transition cursor-pointer"
                                    >
                                        <BookOpenIcon class="h-4 w-4" />
                                        <span>{{ cqStates[q.id]?.show ? 'উত্তর লুকান' : 'উত্তর দেখুন (ক, খ ফ্রি)' }}</span>
                                    </button>

                                    <!-- No Drive/DB answer yet -> On-demand AI Answer button -->
                                    <button
                                        v-else
                                        type="button"
                                        :disabled="cqStates[q.id]?.loading"
                                        @click="requestCqAnswer(q, false)"
                                        class="flex items-center gap-1.5 rounded-xl border border-indigo-500/30 bg-indigo-500/10 px-3.5 py-1.5 font-bold text-indigo-700 hover:bg-indigo-500/20 dark:text-indigo-300 transition cursor-pointer"
                                    >
                                        <SparklesIcon class="h-4 w-4" />
                                        <span>{{ cqStates[q.id]?.loading ? 'AI উত্তর তৈরি হচ্ছে...' : 'AI দিয়ে উত্তর দেখুন' }}</span>
                                        <ArrowPathIcon v-if="cqStates[q.id]?.loading" class="h-3.5 w-3.5 animate-spin" />
                                    </button>

                                    <!-- Try Another Answer: Pro Feature -->
                                    <button
                                        v-if="isPaid"
                                        type="button"
                                        :disabled="cqStates[q.id]?.altLoading"
                                        @click="requestCqAnswer(q, true)"
                                        class="flex items-center gap-1.5 rounded-xl border border-amber-500/30 bg-amber-500/10 px-3.5 py-1.5 font-bold text-amber-700 hover:bg-amber-500/20 dark:text-amber-300 transition cursor-pointer"
                                    >
                                        <ArrowPathIcon class="h-3.5 w-3.5" :class="{ 'animate-spin': cqStates[q.id]?.altLoading }" />
                                        <span>{{ cqStates[q.id]?.altLoading ? 'বিকল্প উত্তর তৈরি হচ্ছে...' : 'অন্য উত্তর দেখুন (Try Another)' }}</span>
                                    </button>
                                    <Link
                                        v-else
                                        href="/plans"
                                        class="flex items-center gap-1.5 rounded-xl border border-amber-500/25 bg-amber-500/10 px-3 py-1.5 font-bold text-amber-700 dark:text-amber-300 hover:bg-amber-500/20 transition"
                                    >
                                        <LockClosedIcon class="h-3.5 w-3.5" />
                                        <span>অন্য উত্তর দেখুন (Pro)</span>
                                    </Link>
                                </div>

                                <span v-if="q.year" class="text-[11px] text-[var(--text-muted)] font-mono">
                                    বছর: {{ toBnDigits(q.year) }}
                                </span>
                            </div>
                        </template>

                        <!-- ================= MCQ VIEW (EXISTING) ================= -->
                        <template v-else>
                        <!-- Question Text (KaTeX Math rendering) -->
                        <div
                            class="font-heading text-base font-semibold text-[var(--text)] leading-relaxed sm:text-lg mb-4"
                            v-html="renderMath(q.question_text)"
                        ></div>

                        <!-- MCQ Options (Interactive) -->
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 mb-4">
                            <button
                                v-for="opt in q.options"
                                :key="opt.key"
                                @click="selectOption(q.id, opt.key)"
                                type="button"
                                class="flex items-center gap-3 rounded-2xl border p-3.5 text-left text-sm transition-all cursor-pointer"
                                :class="[
                                    selectedAnswers[q.id]
                                        ? (opt.key === q.correct_option
                                            ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-900 dark:text-emerald-200 font-semibold ring-2 ring-emerald-500/20'
                                            : (selectedAnswers[q.id] === opt.key
                                                ? 'border-rose-500 bg-rose-50 dark:bg-rose-950/40 text-rose-900 dark:text-rose-200 font-semibold'
                                                : 'border-[var(--border)] bg-[var(--surface2)]/40 text-[var(--text-muted)] opacity-60'))
                                        : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text)] hover:border-[var(--primary)] hover:bg-[var(--primary)]/5 active:scale-[0.99]'
                                ]"
                            >
                                <span
                                    class="grid h-7 w-7 shrink-0 place-items-center rounded-xl font-mono text-xs font-bold"
                                    :class="[
                                        selectedAnswers[q.id]
                                            ? (opt.key === q.correct_option
                                                ? 'bg-emerald-600 text-white'
                                                : (selectedAnswers[q.id] === opt.key ? 'bg-rose-600 text-white' : 'bg-[var(--border)] text-[var(--text-muted)]'))
                                            : 'bg-[var(--surface)] border border-[var(--border)] text-[var(--text-muted)]'
                                    ]"
                                >
                                    {{ opt.key }}
                                </span>
                                <div class="flex-1" v-html="renderMath(opt.text)"></div>

                                <span v-if="selectedAnswers[q.id]">
                                    <CheckCircleIcon v-if="opt.key === q.correct_option" class="h-5 w-5 text-emerald-600 shrink-0" />
                                    <XCircleIcon v-else-if="selectedAnswers[q.id] === opt.key" class="h-5 w-5 text-rose-600 shrink-0" />
                                </span>
                            </button>
                        </div>

                        <!-- Footer Strip: AI Explainer Button & Reveal -->
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-[var(--border)] text-xs">
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="requestAiExplain(q)"
                                    class="flex items-center gap-1.5 rounded-xl border border-indigo-500/20 bg-indigo-500/10 px-3.5 py-1.5 font-bold text-indigo-600 hover:bg-indigo-500/20 dark:text-indigo-400 transition cursor-pointer"
                                >
                                    <SparklesIcon class="h-4 w-4" />
                                    <span>{{ aiExplanations[q.id]?.show ? 'ব্যাখ্যা লুকান' : 'AI দিয়ে ব্যাখ্যা দেখুন' }}</span>
                                    <ArrowPathIcon v-if="aiExplanations[q.id]?.loading" class="h-3.5 w-3.5 animate-spin" />
                                </button>

                                <span v-if="selectedAnswers[q.id]" class="text-xs font-semibold">
                                    <span v-if="selectedAnswers[q.id] === q.correct_option" class="text-emerald-600 dark:text-emerald-400">
                                        ✓ সঠিক উত্তর!
                                    </span>
                                    <span v-else class="text-rose-600 dark:text-rose-400">
                                        ✗ সঠিক উত্তর: <strong>{{ q.correct_option }}</strong>
                                    </span>
                                </span>
                            </div>

                            <span v-if="q.year" class="text-[11px] text-[var(--text-muted)] font-mono">
                                বছর: {{ toBnDigits(q.year) }}
                            </span>
                        </div>

                        <!-- Expandable AI Explanation Box -->
                        <div
                            v-if="aiExplanations[q.id]?.show"
                            class="mt-4 rounded-2xl border border-indigo-500/30 bg-indigo-50/50 p-4 dark:bg-indigo-950/20 text-xs sm:text-sm leading-relaxed"
                        >
                            <div class="mb-1.5 flex items-center gap-1.5 font-bold text-indigo-700 dark:text-indigo-300">
                                <LightBulbIcon class="h-4 w-4 shrink-0" />
                                <span>AI সমাধান ও ব্যাখ্যা:</span>
                            </div>
                            <div
                                v-if="aiExplanations[q.id]?.text"
                                class="text-[var(--text)] prose prose-sm dark:prose-invert max-w-none"
                                v-html="renderMath(aiExplanations[q.id].text)"
                            ></div>
                            <div v-else class="flex items-center gap-2 text-[var(--text-muted)] py-2">
                                <ArrowPathIcon class="h-4 w-4 animate-spin text-indigo-500" />
                                <span>AI ব্যাখ্যা তৈরি হচ্ছে...</span>
                            </div>
                        </div>
                        </template>
                    </article>

                    <!-- Pagination -->
                    <div class="mt-8">
                        <Pagination :links="questions.links" />
                    </div>
                </div>
            </main>
        </div>

        <!-- Mobile Filters Modal Drawer -->
        <transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showMobileDrawer"
                class="fixed inset-0 z-50 flex justify-end bg-black/60 backdrop-blur-xs lg:hidden"
                @click.self="showMobileDrawer = false"
            >
                <div class="w-full max-w-md bg-[var(--surface)] h-full overflow-y-auto p-6 shadow-2xl flex flex-col justify-between">
                    <div class="space-y-5">
                        <div class="flex items-center justify-between border-b border-[var(--border)] pb-3">
                            <h3 class="font-heading text-lg font-bold text-[var(--text)] flex items-center gap-2">
                                <FunnelIcon class="w-5 h-5 text-[var(--primary)]" />
                                <span>ফিল্টার ও নেভিগেশন</span>
                            </h3>
                            <button @click="showMobileDrawer = false" class="text-[var(--text-muted)] p-1 hover:text-[var(--text)]">
                                ✕
                            </button>
                        </div>

                        <!-- Sector selection -->
                        <div>
                            <label class="block text-xs font-bold text-[var(--text-muted)] mb-2 uppercase">সেক্টর নির্বাচন</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="sec in activeSectors"
                                    :key="sec.key"
                                    @click="setSector(sec.key); showMobileDrawer = false;"
                                    type="button"
                                    class="p-2.5 rounded-xl border text-xs font-bold text-left transition"
                                    :class="currentSector === sec.key ? 'border-[var(--primary)] bg-[var(--primary)] text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text)]'"
                                >
                                    <div>{{ sec.shortTitle }}</div>
                                    <div class="text-[10px] opacity-75 font-mono">
                                        {{ props.sectorCounts?.[sec.key] > 0 ? toBnDigits(props.sectorCounts[sec.key]) : 'শীঘ্রই' }}
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Question Type selection (Mobile) -->
                        <div v-if="showCqFilter">
                            <label class="block text-xs font-bold text-[var(--text-muted)] mb-2 uppercase">প্রশ্নের ধরন</label>
                            <div class="grid grid-cols-3 gap-1.5">
                                <button
                                    type="button"
                                    @click="setType('all'); showMobileDrawer = false;"
                                    class="p-2 rounded-xl border text-[11px] font-bold text-center transition"
                                    :class="activeType === 'all' ? 'border-[var(--primary)] bg-[var(--primary)] text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text)]'"
                                >
                                    সব ({{ toBnDigits((props.typeCounts?.mcq || 0) + (props.typeCounts?.cq || 0)) }})
                                </button>
                                <button
                                    type="button"
                                    @click="setType('mcq'); showMobileDrawer = false;"
                                    class="p-2 rounded-xl border text-[11px] font-bold text-center transition"
                                    :class="activeType === 'mcq' ? 'border-[var(--primary)] bg-[var(--primary)] text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text)]'"
                                >
                                    MCQ ({{ toBnDigits(props.typeCounts?.mcq || 0) }})
                                </button>
                                <button
                                    type="button"
                                    @click="setType('cq'); showMobileDrawer = false;"
                                    class="p-2 rounded-xl border text-[11px] font-bold text-center transition"
                                    :class="activeType === 'cq' ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text)]'"
                                >
                                    সৃজনশীল ({{ toBnDigits(props.typeCounts?.cq || 0) }})
                                </button>
                            </div>
                        </div>

                        <!-- Subject Dropdown -->
                        <div>
                            <label class="block text-xs font-bold text-[var(--text-muted)] mb-1 uppercase">বিষয় নির্বাচন</label>
                            <select
                                :value="selectedSubjectId"
                                @change="selectSubject($event.target.value); showMobileDrawer = false;"
                                class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-2.5 text-xs font-semibold text-[var(--text)]"
                            >
                                <option value="">সকল বিষয়</option>
                                <option v-for="sub in subjects" :key="sub.id" :value="sub.id">
                                    {{ sub.name_bn }} ({{ toBnDigits(sub.questions_count || 0) }})
                                </option>
                            </select>
                        </div>

                        <!-- Exam Dropdown -->
                        <div>
                            <label class="block text-xs font-bold text-[var(--text-muted)] mb-1 uppercase">নির্দিষ্ট পরীক্ষা নির্বাচন</label>
                            <select
                                :value="selectedOriginTag"
                                @change="selectExam($event.target.value); showMobileDrawer = false;"
                                class="w-full rounded-xl border border-[var(--border)] bg-[var(--surface2)] p-2.5 text-xs font-semibold text-[var(--text)]"
                            >
                                <option value="">সকল পরীক্ষা</option>
                                <option v-for="ex in exams" :key="ex.origin_tag" :value="ex.origin_tag">
                                    {{ ex.exam_name || ex.origin_tag }} ({{ toBnDigits(ex.count || 0) }})
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="pt-6 border-t border-[var(--border)] flex gap-2">
                        <button
                            type="button"
                            @click="resetFilters(); showMobileDrawer = false;"
                            class="flex-1 py-2.5 rounded-xl border border-[var(--border)] text-xs font-bold text-[var(--text-muted)]"
                        >
                            রিসেট
                        </button>
                        <button
                            type="button"
                            @click="showMobileDrawer = false"
                            class="flex-1 py-2.5 rounded-xl bg-[var(--primary)] text-white text-xs font-bold"
                        >
                            ফলাফল দেখুন
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- Custom Mock Test Modal -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="showTestModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
                @click.self="showTestModal = false"
            >
                <div class="w-full max-w-lg rounded-3xl border border-[var(--border)] bg-[var(--surface)] p-6 shadow-2xl">
                    <!-- Non-Paid User Upgrade Prompt -->
                    <div v-if="!isPaid" class="text-center py-4">
                        <div class="mx-auto mb-4 grid h-14 w-14 place-items-center rounded-2xl bg-amber-500/15 text-amber-500">
                            <LockClosedIcon class="h-7 w-7" />
                        </div>
                        <h3 class="font-heading text-xl font-bold text-[var(--text)]">কাস্টম মক টেস্ট প্রো ফিচার</h3>
                        <p class="mt-2 text-xs sm:text-sm text-[var(--text-muted)] leading-relaxed">
                            কাস্টম মক টেস্ট তৈরি করে রিয়েল-টাইম নেগেটিভ মার্কিং সহ প্র্যাকটিস করতে আপনার অ্যাকাউন্টে সাবস্ক্রিপশন প্রয়োজন।
                        </p>
                        <div class="mt-6 flex flex-col gap-2">
                            <Link href="/subscription" class="btn btn-primary w-full py-3">
                                <BoltIcon class="h-4.5 w-4.5" />
                                <span>প্ল্যান দেখুন ও এখনই আপগ্রেড করুন</span>
                            </Link>
                            <button @click="showTestModal = false" class="btn btn-outline w-full py-2.5">
                                পরে করব
                            </button>
                        </div>
                    </div>

                    <!-- Paid User: Generator Form -->
                    <div v-else>
                        <div class="mb-4 flex items-center justify-between border-b border-[var(--border)] pb-3">
                            <h3 class="flex items-center gap-2 font-heading text-lg font-bold text-[var(--text)]">
                                <BoltIcon class="h-5 w-5 text-amber-500" />
                                <span>কাস্টম মক টেস্ট তৈরি করুন</span>
                            </h3>
                            <button @click="showTestModal = false" class="text-[var(--text-muted)] hover:text-[var(--text)]">
                                ✕
                            </button>
                        </div>

                        <p class="mb-4 text-xs text-[var(--text-muted)]">
                            প্রশ্নব্যাংকের প্রশ্ন নিয়ে একটি নির্দিষ্ট সময় ও নেগেটিভ মার্কিং সহ লাইভ পরীক্ষা তৈরি করুন।
                        </p>

                        <form @submit.prevent="handleGenerateTest" class="space-y-4 text-sm">
                            <!-- Subject Selection -->
                            <div>
                                <label class="mb-1 block font-medium text-xs">বিষয় নির্বাচন করুন</label>
                                <select v-model="testForm.subject_id" class="input w-full">
                                    <option value="">সকল বিষয় (সম্পূর্ণ সিলেবাস)</option>
                                    <option v-for="sub in subjects" :key="sub.id" :value="sub.id">
                                        {{ sub.name_bn }}
                                    </option>
                                </select>
                            </div>

                            <!-- Exam Selection -->
                            <div>
                                <label class="mb-1 block font-medium text-xs">নির্দিষ্ট পরীক্ষার প্রশ্ন (ঐচ্ছিক)</label>
                                <select v-model="testForm.origin_tag" class="input w-full">
                                    <option value="">সকল পরীক্ষা থেকে প্রশ্ন নিন</option>
                                    <option v-for="ex in exams" :key="ex.origin_tag" :value="ex.origin_tag">
                                        {{ ex.exam_name || ex.origin_tag }}
                                    </option>
                                </select>
                            </div>

                            <!-- Question Count & Duration -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1 block font-medium text-xs">প্রশ্ন সংখ্যা</label>
                                    <select v-model="testForm.question_count" class="input w-full">
                                        <option :value="10">১০ টি প্রশ্ন</option>
                                        <option :value="20">২০ টি প্রশ্ন</option>
                                        <option :value="30">৩০ টি প্রশ্ন</option>
                                        <option :value="50">৫০ টি প্রশ্ন</option>
                                        <option :value="100">১০০ টি প্রশ্ন</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block font-medium text-xs">পরীক্ষার সময়</label>
                                    <select v-model="testForm.duration_minutes" class="input w-full">
                                        <option :value="10">১০ মিনিট</option>
                                        <option :value="15">১৫ মিনিট</option>
                                        <option :value="20">২০ মিনিট</option>
                                        <option :value="45">৪৫ মিনিট</option>
                                        <option :value="60">৬০ মিনিট</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Negative Marking Toggle -->
                            <label class="flex cursor-pointer items-center gap-2 pt-1 text-xs">
                                <input v-model="testForm.negative_marking" type="checkbox" class="h-4 w-4 rounded accent-[var(--primary)]" />
                                <span>নেগেটিভ মার্কিং সক্রিয় থাকবে (ভুল উত্তরের জন্য ০.২৫ কাটা যাবে)</span>
                            </label>

                            <div v-if="testError" class="rounded-xl bg-rose-500/10 p-3 text-xs text-rose-500 font-medium">
                                {{ testError }}
                            </div>

                            <div class="mt-6 flex items-center justify-end gap-2 border-t border-[var(--border)] pt-4">
                                <button type="button" @click="showTestModal = false" class="btn btn-outline text-xs px-4 py-2">
                                    বাতিল
                                </button>
                                <button type="submit" :disabled="generatingTest" class="btn btn-primary text-xs px-5 py-2 font-bold">
                                    <ArrowPathIcon v-if="generatingTest" class="h-4 w-4 animate-spin" />
                                    <span>{{ generatingTest ? 'তৈরি হচ্ছে...' : 'মক টেস্ট শুরু করুন' }}</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </transition>
        </template>
    </StudentLayout>
</template>
