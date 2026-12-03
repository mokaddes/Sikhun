<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Components/Layout/AdminLayout.vue';
import { useI18n } from '@/i18n';

const props = defineProps({
    student: Object,
    plans: Array,
    allBooks: { type: Array, default: () => [] },
    access: Object,
    planUsage: Object,
    activityHistory: {
        type: Object,
        default: () => ({
            counts: { exams: 0, flashcards: 0, chats: 0, ai_logs: 0, essays: 0, reading_sessions: 0, total: 0 },
            exams: [],
            flashcards: [],
            chats: [],
            ai_logs: [],
            essays: [],
            reading_sessions: [],
        }),
    },
});
const { t } = useI18n();

const historyFilter = ref('all');

function quotaTone(q) {
    if (q.unlimited_via_grant) return 'ok';
    if (!q.limit || q.remaining <= 0) return 'empty';
    if (q.remaining / q.limit <= 0.25) return 'warn';
    return 'ok';
}

function formatDate(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString();
}

function formatDateTime(iso) {
    if (!iso) return '—';
    return new Date(iso).toLocaleString();
}

function formatDuration(seconds) {
    const s = Number(seconds || 0);
    if (s <= 0) return '—';
    const mins = Math.floor(s / 60);
    const rem = s % 60;
    return mins > 0 ? `${mins}m ${rem}s` : `${rem}s`;
}

const activeTab = ref('overview');

// Edit Profile
const editForm = useForm({
    name: props.student.name ?? '',
    email: props.student.email ?? '',
    phone: props.student.phone ?? '',
    type: props.student.type ?? 'hsc',
    status: props.student.status ?? 'active',
});
function submitEdit() {
    editForm.put(`/admin/students/${props.student.id}`, { preserveScroll: true });
}

// Email Verify / Soft Delete / Restore
function verifyEmail() {
    router.post(`/admin/students/${props.student.id}/verify-email`, {}, { preserveScroll: true });
}
function deleteStudent() {
    if (!confirm(`Soft-delete ${props.student.name}? The student can log back in to recover their account for 30 days.`)) return;
    router.delete(`/admin/students/${props.student.id}`);
}
function restoreStudent() {
    router.post(`/admin/students/${props.student.id}/restore`, {}, { preserveScroll: true });
}

// Wallet
const walletForm = useForm({ type: 'credit', amount: '', notes: '' });
function submitWallet() {
    walletForm.post(`/admin/students/${props.student.id}/wallet-adjust`, {
        preserveScroll: true,
        onSuccess: () => walletForm.reset('amount', 'notes'),
    });
}

// Subscription
const subForm = useForm({ plan_id: props.plans[0]?.id ?? null, months: 1 });
function submitSubscription() {
    subForm.post(`/admin/students/${props.student.id}/assign-subscription`, { preserveScroll: true });
}

// Free Access Grant
const accessForm = useForm({ name: '', notes: '', duration_days: 30 });
function submitAccess() {
    accessForm.post(`/admin/students/${props.student.id}/grant-access`, {
        preserveScroll: true,
        onSuccess: () => accessForm.reset('name', 'notes'),
    });
}

// Personal Offer (Notification + Push + Email)
const offerForm = useForm({
    title: '',
    body: '',
    action_url: '/subscription/plans',
    send_push: true,
    send_email: Boolean(props.student.email),
});
function setOfferChannelPreset(mode) {
    if (mode === 'both') {
        offerForm.send_push = true;
        offerForm.send_email = Boolean(props.student.email);
    } else if (mode === 'push') {
        offerForm.send_push = true;
        offerForm.send_email = false;
    } else if (mode === 'email') {
        offerForm.send_push = false;
        offerForm.send_email = Boolean(props.student.email);
    }
}
function submitOffer() {
    if (!offerForm.send_push && !offerForm.send_email) return;
    offerForm.post(`/admin/students/${props.student.id}/send-offer`, {
        preserveScroll: true,
        onSuccess: () => offerForm.reset('title', 'body'),
    });
}

// Bookshelf Add / Remove
const shelfForm = useForm({ book_id: props.allBooks[0]?.id ?? null });
function addBookToShelf() {
    if (!shelfForm.book_id) return;
    shelfForm.post(`/admin/students/${props.student.id}/bookshelf`, { preserveScroll: true });
}
function removeBookFromShelf(bookId) {
    if (!confirm('Remove this book from student bookshelf?')) return;
    router.delete(`/admin/students/${props.student.id}/bookshelf/${bookId}`, { preserveScroll: true });
}
function deleteUploadedBook(myBookId) {
    if (!confirm('Remove this uploaded personal book?')) return;
    router.delete(`/admin/students/${props.student.id}/my-books/${myBookId}`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="`${student.name} — Student Management`" />
    <AdminLayout>
        <!-- Deleted Banner -->
        <div v-if="student.is_trashed" class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-500/30 bg-red-500/10 p-4 text-sm text-red-400">
            <div>
                <strong>Account Scheduled for Deletion:</strong>
                This student was soft-deleted and will be permanently purged in <strong>{{ student.days_until_purge }} day(s)</strong> (30-day recovery policy).
            </div>
            <button type="button" @click="restoreStudent" class="rounded-lg bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                Restore Account Now
            </button>
        </div>

        <!-- Header -->
        <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="font-heading text-2xl font-extrabold">{{ student.name }}</h1>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold uppercase" :class="student.status === 'active' ? 'bg-emerald-500/15 text-emerald-500' : 'bg-red-500/15 text-red-500'">
                        {{ student.status }}
                    </span>
                    <span v-if="student.email_verified_at" class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-semibold text-emerald-500">
                        ✓ Email Verified
                    </span>
                    <span v-else class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-xs font-semibold text-amber-500">
                        ⚠ Email Unverified
                    </span>
                    <span
                        v-if="planUsage"
                        class="rounded-full px-2.5 py-0.5 text-xs font-semibold"
                        :class="planUsage.has_active_subscription && !planUsage.is_free
                            ? 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400'
                            : 'bg-[var(--surface2)] text-[var(--text-muted)]'"
                    >
                        Plan: {{ planUsage.plan_name }}
                    </span>
                    <span
                        v-if="planUsage?.has_access_grant"
                        class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400"
                    >
                        Full Access Grant
                    </span>
                </div>
                <p class="mt-1 text-sm text-[var(--text-muted)]">
                    {{ student.email || 'No email' }} · {{ student.phone || 'No phone' }} · {{ student.type?.toUpperCase() }} · Wallet: <strong>৳{{ student.wallet_balance }}</strong>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button v-if="!student.email_verified_at && !student.is_trashed" type="button" @click="verifyEmail" class="rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-700">
                    ✓ Approve / Verify Email
                </button>
                <button v-if="!student.is_trashed" type="button" @click="deleteStudent" class="rounded-lg border border-red-500/40 bg-red-500/10 px-3.5 py-2 text-xs font-bold text-red-500 hover:bg-red-500/20">
                    Delete Student (30-day recovery)
                </button>
                <Link href="/admin/students" class="rounded-lg border border-[var(--border)] px-3.5 py-2 text-xs font-semibold text-[var(--text-muted)] hover:text-[var(--text)]">
                    ← Back
                </Link>
            </div>
        </div>

        <!-- Tabs -->
        <div class="mb-6 flex flex-wrap gap-2 border-b border-[var(--border)] pb-3">
            <button
                v-for="tab in [
                    { id: 'overview', label: 'Overview & Edit' },
                    { id: 'history', label: `Activity & History (${activityHistory?.counts?.total || 0})` },
                    { id: 'transactions', label: `Transactions & Purchases (${(student.wallet_transactions?.length || 0) + (student.orders?.length || 0)})` },
                    { id: 'books', label: `Bookshelf (${student.book_shelf?.length || 0}) & Uploads (${student.my_books?.length || 0})` },
                    { id: 'offer', label: 'Send Offer (Push + Email)' },
                ]"
                :key="tab.id"
                type="button"
                @click="activeTab = tab.id"
                class="rounded-xl px-4 py-2 text-xs font-bold transition-colors"
                :class="activeTab === tab.id ? 'bg-[var(--primary)] text-white' : 'bg-[var(--surface)] text-[var(--text-muted)] hover:text-[var(--text)]'"
            >
                {{ tab.label }}
            </button>
        </div>

        <!-- TAB 1: Overview, Edit, Wallet, Plan, Access -->
        <div v-show="activeTab === 'overview'" class="grid md:grid-cols-2 gap-6">
            <!-- Current Plan, Limitations & Remaining Quota -->
            <div v-if="planUsage" class="md:col-span-2 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="font-heading text-lg font-bold">Current Plan, Limitations &amp; Remaining Quota</h2>
                            <span
                                class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase"
                                :class="planUsage.status === 'active'
                                    ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                    : planUsage.status === 'grant'
                                        ? 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400'
                                        : planUsage.status === 'trial'
                                            ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                            : 'bg-[var(--surface2)] text-[var(--text-muted)]'"
                            >
                                {{ planUsage.status === 'active' ? 'Active Plan' : planUsage.status === 'grant' ? 'Access Grant' : planUsage.status === 'trial' ? 'Trial' : 'Free Tier' }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-[var(--text-muted)]">
                            <strong class="text-[var(--text)]">{{ planUsage.plan_name }}</strong>
                            <span v-if="planUsage.price_monthly > 0"> · ৳{{ planUsage.price_monthly }}/mo</span>
                            <span v-else> · Free</span>
                            <span v-if="planUsage.expires_at">
                                · Expires {{ formatDate(planUsage.expires_at) }}
                                <strong class="text-[var(--text)]">({{ planUsage.days_remaining }}d left)</strong>
                            </span>
                            <span v-else> · No expiry</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        <span
                            class="rounded-lg border px-2.5 py-1 font-semibold"
                            :class="planUsage.ai_explain_enabled
                                ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text-muted)]'"
                        >
                            AI Explain: {{ planUsage.ai_explain_enabled ? (planUsage.ai_explanation_limit > 0 ? `Enabled (${planUsage.ai_explanation_limit} limit)` : 'Enabled') : 'Locked (Paid Only)' }}
                        </span>
                        <span v-if="planUsage.has_access_grant" class="rounded-lg border border-indigo-500/30 bg-indigo-500/10 px-2.5 py-1 font-semibold text-indigo-600 dark:text-indigo-400">
                            Coupon / Campaign Override Active
                        </span>
                    </div>
                </div>

                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3.5">
                    <div
                        v-for="q in planUsage.quotas"
                        :key="q.key"
                        class="rounded-xl border border-[var(--border)] bg-[var(--surface2)]/60 p-4 flex flex-col justify-between gap-2.5"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-xs font-bold text-[var(--text)]">{{ q.label }}</div>
                                <div v-if="q.note" class="text-[11px] text-[var(--text-muted)]">{{ q.note }}</div>
                            </div>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold shrink-0"
                                :class="quotaTone(q) === 'ok'
                                    ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                    : quotaTone(q) === 'warn'
                                        ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                        : 'bg-red-500/15 text-red-600 dark:text-red-400'"
                            >
                                {{ q.unlimited_via_grant ? 'Unlimited' : `${q.remaining} left` }}
                            </span>
                        </div>

                        <progress
                            class="quota-progress"
                            :class="`quota-progress--${quotaTone(q)}`"
                            :value="q.unlimited_via_grant ? 1 : q.remaining"
                            :max="q.unlimited_via_grant ? 1 : Math.max(1, q.limit)"
                            :aria-label="`${q.label}: ${q.unlimited_via_grant ? 'Unlimited via access grant' : `${q.remaining} remaining out of ${q.limit} ${q.unit}`}`"
                        ></progress>

                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)]">
                            <span>Limit: <strong class="text-[var(--text)]">{{ q.limit }} {{ q.unit }}</strong></span>
                            <span>Used: <strong class="text-[var(--text)]">{{ q.used }}</strong></span>
                        </div>
                    </div>

                    <!-- Monthly AI Cost Governance Card -->
                    <div class="rounded-xl border border-[var(--border)] bg-[var(--surface2)]/60 p-4 flex flex-col justify-between gap-2.5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="text-xs font-bold text-[var(--text)]">Monthly AI Cost Budget</div>
                                <div class="text-[11px] text-[var(--text-muted)]">Current calendar month</div>
                            </div>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold shrink-0"
                                :class="planUsage.monthly_ai_cost.limit_usd === null
                                    ? 'bg-[var(--surface)] text-[var(--text-muted)]'
                                    : planUsage.monthly_ai_cost.remaining_usd <= 0
                                        ? 'bg-red-500/15 text-red-600 dark:text-red-400'
                                        : (planUsage.monthly_ai_cost.remaining_usd / planUsage.monthly_ai_cost.limit_usd) <= 0.25
                                            ? 'bg-amber-500/15 text-amber-600 dark:text-amber-400'
                                            : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'"
                            >
                                {{ planUsage.monthly_ai_cost.limit_usd === null ? 'No cap' : `$${planUsage.monthly_ai_cost.remaining_usd.toFixed(2)} left` }}
                            </span>
                        </div>

                        <progress
                            v-if="planUsage.monthly_ai_cost.limit_usd !== null"
                            class="quota-progress"
                            :class="planUsage.monthly_ai_cost.remaining_usd <= 0
                                ? 'quota-progress--empty'
                                : (planUsage.monthly_ai_cost.remaining_usd / planUsage.monthly_ai_cost.limit_usd) <= 0.25
                                    ? 'quota-progress--warn'
                                    : 'quota-progress--ok'"
                            :value="planUsage.monthly_ai_cost.remaining_usd"
                            :max="Math.max(0.0001, planUsage.monthly_ai_cost.limit_usd)"
                            :aria-label="`Monthly AI Cost Budget: $${planUsage.monthly_ai_cost.remaining_usd} remaining of $${planUsage.monthly_ai_cost.limit_usd}`"
                        ></progress>
                        <div v-else class="text-[11px] text-[var(--text-muted)]">No monthly USD ceiling configured.</div>

                        <div class="flex items-center justify-between text-[11px] text-[var(--text-muted)]">
                            <span>Limit: <strong class="text-[var(--text)]">{{ planUsage.monthly_ai_cost.limit_usd !== null ? `$${planUsage.monthly_ai_cost.limit_usd.toFixed(2)}` : '∞' }}</strong></span>
                            <span>Spent: <strong class="text-[var(--text)]">${{ planUsage.monthly_ai_cost.spent_usd.toFixed(4) }}</strong></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Student Info -->
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Edit Student Profile</h2>
                <form @submit.prevent="submitEdit" class="space-y-3">
                    <input v-model="editForm.name" type="text" required placeholder="Full Name" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <input v-model="editForm.email" type="email" placeholder="Email Address" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <input v-model="editForm.phone" type="text" placeholder="Phone Number" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <div class="grid grid-cols-2 gap-2">
                        <select v-model="editForm.type" class="px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm">
                            <option value="ssc">SSC</option>
                            <option value="hsc">HSC</option>
                            <option value="admission">Admission</option>
                            <option value="university">University</option>
                            <option value="job">Job</option>
                        </select>
                        <select v-model="editForm.status" class="px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <button type="submit" :disabled="editForm.processing" class="px-4 py-2 rounded-lg bg-[var(--primary)] text-white text-sm font-semibold disabled:opacity-60">
                        {{ editForm.processing ? 'Saving...' : 'Save Profile Changes' }}
                    </button>
                </form>
            </div>

            <!-- Wallet -->
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Wallet — ৳{{ student.wallet_balance }}</h2>
                <form @submit.prevent="submitWallet" class="space-y-3">
                    <div class="flex gap-2">
                        <select v-model="walletForm.type" class="px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm">
                            <option value="credit">{{ t('admin.students.credit') }}</option>
                            <option value="debit">{{ t('admin.students.debit') }}</option>
                        </select>
                        <input v-model="walletForm.amount" type="number" step="0.01" min="0.01" :placeholder="t('admin.students.amount')" class="flex-1 px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    </div>
                    <input v-model="walletForm.notes" type="text" :placeholder="t('admin.students.reason')" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <button type="submit" :disabled="walletForm.processing" class="px-4 py-2 rounded-lg bg-[var(--primary)] text-white text-sm font-semibold disabled:opacity-60">
                        {{ t('admin.students.wallet_adjust') }}
                    </button>
                </form>
            </div>

            <!-- Subscription -->
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Plan &amp; Subscription</h2>
                <div v-if="student.active_subscription" class="mb-4 rounded-lg bg-[var(--surface2)]/60 p-3 text-sm">
                    <div class="font-bold">{{ student.active_subscription.plan?.name }}</div>
                    <div class="text-xs text-[var(--text-muted)]">Expires: {{ new Date(student.active_subscription.expires_at).toLocaleDateString() }} · AI chat mins left: {{ student.active_subscription.ai_chat_minutes_remaining }}</div>
                </div>
                <div v-else class="mb-4 text-sm text-[var(--text-muted)]">No active subscription.</div>

                <form @submit.prevent="submitSubscription" class="space-y-3 mb-4">
                    <select v-model="subForm.plan_id" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm">
                        <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }} — ৳{{ p.price_monthly }}/mo</option>
                    </select>
                    <input v-model="subForm.months" type="number" min="1" max="24" placeholder="Months" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <button type="submit" :disabled="subForm.processing" class="px-4 py-2 rounded-lg bg-[var(--primary)] text-white text-sm font-semibold disabled:opacity-60">
                        {{ t('admin.students.assign_subscription') }}
                    </button>
                </form>

                <div v-if="student.subscriptions?.length" class="border-t border-[var(--border)] pt-3">
                    <div class="text-xs font-bold uppercase text-[var(--text-muted)] mb-2">Subscription History</div>
                    <ul class="space-y-1 text-xs max-h-36 overflow-y-auto">
                        <li v-for="sub in student.subscriptions" :key="sub.id" class="flex justify-between">
                            <span>{{ sub.plan?.name || 'Plan' }} ({{ sub.status }})</span>
                            <span class="text-[var(--text-muted)]">{{ sub.expires_at ? new Date(sub.expires_at).toLocaleDateString() : '—' }}</span>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Free Access Grant -->
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Free Access Grant (Coupon / Campaign)</h2>
                <div v-if="access?.hasAccess || access?.has_access" class="mb-4 text-sm space-y-1">
                    <div v-if="access.campaign" class="text-[var(--secondary)]">Campaign: {{ access.campaign.title }}</div>
                    <div v-if="access.coupon" class="text-[var(--primary)]">Coupon: {{ access.coupon.name }}</div>
                </div>
                <form @submit.prevent="submitAccess" class="space-y-3">
                    <input v-model="accessForm.name" type="text" placeholder="Label (e.g. Support grant)" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <input v-model="accessForm.duration_days" type="number" min="1" max="3650" placeholder="Duration (days)" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <input v-model="accessForm.notes" type="text" placeholder="Notes (optional)" class="w-full px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                    <button type="submit" :disabled="accessForm.processing" class="px-4 py-2 rounded-lg bg-[var(--primary)] text-white text-sm font-semibold disabled:opacity-60">
                        Grant Full Access
                    </button>
                </form>
            </div>
        </div>

        <!-- TAB 2: Student Activity & Usage History -->
        <div v-show="activeTab === 'history'" class="space-y-6">
            <!-- Summary / Filter Pills -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-3">
                <button
                    v-for="f in [
                        { id: 'all', label: 'All Activity', count: activityHistory.counts.total },
                        { id: 'ai_exams', label: 'AI Exams', count: activityHistory.counts.ai_exams ?? 0 },
                        { id: 'question_bank_exams', label: 'Question Bank (Free)', count: activityHistory.counts.question_bank_exams ?? 0 },
                        { id: 'flashcards', label: 'Flashcards', count: activityHistory.counts.flashcards },
                        { id: 'chats', label: 'AI Chats', count: activityHistory.counts.chats },
                        { id: 'ai_logs', label: 'AI Logs', count: activityHistory.counts.ai_logs },
                        { id: 'other', label: 'Essays & Reading', count: (activityHistory.counts.essays || 0) + (activityHistory.counts.reading_sessions || 0) },
                    ]"
                    :key="f.id"
                    type="button"
                    @click="historyFilter = f.id"
                    class="rounded-xl border p-3.5 text-left transition-colors"
                    :class="historyFilter === f.id
                        ? 'border-[var(--primary)] bg-[var(--primary)]/10'
                        : 'border-[var(--border)] bg-[var(--surface)] hover:border-[var(--primary)]/50'"
                >
                    <div class="text-[11px] font-semibold text-[var(--text-muted)]">{{ f.label }}</div>
                    <div class="mt-0.5 font-heading text-xl font-extrabold text-[var(--text)]">{{ f.count }}</div>
                </button>
            </div>

            <div class="grid md:grid-cols-2 gap-6">
                <!-- Exam Creation & Attempt History -->
                <div v-if="historyFilter === 'all' || historyFilter === 'ai_exams' || historyFilter === 'question_bank_exams'" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">
                            {{ historyFilter === 'ai_exams' ? 'AI Exam History' : (historyFilter === 'question_bank_exams' ? 'Question Bank History (Free)' : 'Exam History') }}
                        </h2>
                        <div class="flex items-center gap-2 text-[11px] font-semibold">
                            <span class="px-2 py-0.5 rounded-full bg-indigo-500/10 text-indigo-600 dark:text-indigo-400">
                                AI: {{ activityHistory.counts.ai_exams ?? 0 }}
                            </span>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                                QB Free: {{ activityHistory.counts.question_bank_exams ?? 0 }}
                            </span>
                        </div>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <div
                            v-for="ex in (activityHistory.exams || []).filter((e) => historyFilter === 'ai_exams' ? e.is_ai_generated : (historyFilter === 'question_bank_exams' ? !e.is_ai_generated : true))"
                            :key="ex.id"
                            class="py-2.5 flex items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span
                                        class="shrink-0 px-1.5 py-0.5 rounded text-[10px] font-bold uppercase"
                                        :class="ex.is_ai_generated
                                            ? 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400'
                                            : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'"
                                    >
                                        {{ ex.is_ai_generated ? 'AI Exam' : 'QB · Free' }}
                                    </span>
                                    <span class="font-semibold text-[var(--text)] truncate">{{ ex.title }}</span>
                                </div>
                                <div class="mt-0.5 text-[var(--text-muted)]">
                                    {{ ex.source_type || 'exam' }}<span v-if="ex.mode"> · {{ ex.mode }}</span> · {{ formatDateTime(ex.created_at) }}
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div v-if="ex.score !== null && ex.score !== undefined" class="font-bold text-[var(--text)]">
                                    {{ ex.score }}/{{ ex.total }}
                                    <span v-if="ex.percentage !== null" class="text-[var(--text-muted)] font-normal">({{ ex.percentage }}%)</span>
                                </div>
                                <div v-else class="font-semibold text-[var(--text-muted)]">{{ ex.total }} Qs</div>
                                <div class="mt-0.5 flex items-center justify-end gap-1.5">
                                    <span v-if="ex.time_taken_seconds" class="text-[10px] text-[var(--text-muted)]">{{ formatDuration(ex.time_taken_seconds) }}</span>
                                    <span
                                        class="uppercase text-[10px] font-bold"
                                        :class="ex.status === 'completed' ? 'text-emerald-500' : (ex.status === 'failed' ? 'text-red-500' : 'text-amber-500')"
                                    >
                                        {{ ex.status || 'created' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div
                            v-if="!(activityHistory.exams || []).filter((e) => historyFilter === 'ai_exams' ? e.is_ai_generated : (historyFilter === 'question_bank_exams' ? !e.is_ai_generated : true)).length"
                            class="py-6 text-center text-[var(--text-muted)]"
                        >
                            No exams in this category yet.
                        </div>
                    </div>
                </div>

                <!-- Flashcard Creation History -->
                <div v-if="historyFilter === 'all' || historyFilter === 'flashcards'" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">Flashcard History</h2>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">{{ activityHistory.counts.flashcards }} total</span>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <div v-for="fc in activityHistory.flashcards" :key="fc.id" class="py-2.5 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-[var(--text)] truncate">{{ fc.title }}</div>
                                <div class="mt-0.5 text-[var(--text-muted)]">
                                    <span v-if="fc.source_label">{{ fc.source_label }} · </span>{{ formatDateTime(fc.created_at) }}
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-bold text-[var(--text)]">{{ fc.cards_count }} cards</div>
                                <div class="mt-0.5 flex items-center justify-end gap-1.5">
                                    <span v-if="fc.is_public" class="text-[10px] font-semibold text-indigo-500">Public</span>
                                    <span
                                        class="uppercase text-[10px] font-bold"
                                        :class="fc.generation_status === 'failed' ? 'text-red-500' : 'text-emerald-500'"
                                    >
                                        {{ fc.generation_status }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <div v-if="!activityHistory.flashcards?.length" class="py-6 text-center text-[var(--text-muted)]">No flashcard sets created yet.</div>
                    </div>
                </div>

                <!-- AI Chat History -->
                <div v-if="historyFilter === 'all' || historyFilter === 'chats'" class="md:col-span-2 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">AI Chat History</h2>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">{{ activityHistory.counts.chats }} sessions</span>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <details v-for="chat in activityHistory.chats" :key="chat.id" class="history-details py-2.5">
                            <summary class="w-full justify-between">
                                <span class="flex-1 min-w-0 flex flex-wrap items-center justify-between gap-2">
                                    <span class="min-w-0">
                                        <span class="font-semibold text-[var(--text)]">{{ chat.title }}</span>
                                        <span class="ml-2 text-[var(--text-muted)]">
                                            {{ chat.source_type || 'chat' }}<span v-if="chat.source_name"> · {{ chat.source_name }}</span> · {{ formatDateTime(chat.updated_at || chat.created_at) }}
                                        </span>
                                    </span>
                                    <span class="shrink-0 text-[11px] font-semibold text-[var(--text-muted)]">
                                        {{ chat.message_count }} msgs · {{ chat.tokens_used.toLocaleString() }} tokens
                                    </span>
                                </span>
                            </summary>
                            <div class="mt-2.5 ml-5 space-y-2 rounded-lg bg-[var(--surface2)]/70 p-3">
                                <div v-for="(msg, idx) in chat.recent_messages" :key="idx" class="text-[11px] leading-relaxed">
                                    <span class="font-bold uppercase mr-1.5" :class="msg.role === 'user' ? 'text-[var(--primary)]' : 'text-emerald-600 dark:text-emerald-400'">
                                        {{ msg.role }}:
                                    </span>
                                    <span class="text-[var(--text)]">{{ msg.content || '(empty)' }}</span>
                                </div>
                                <div v-if="!chat.recent_messages?.length" class="text-[11px] text-[var(--text-muted)]">No messages recorded in this session.</div>
                            </div>
                        </details>
                        <div v-if="!activityHistory.chats?.length" class="py-6 text-center text-[var(--text-muted)]">No AI chat sessions yet.</div>
                    </div>
                </div>

                <!-- AI Usage & Prompt Logs -->
                <div v-if="historyFilter === 'all' || historyFilter === 'ai_logs'" class="md:col-span-2 rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">AI Activity &amp; Usage Logs</h2>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">{{ activityHistory.counts.ai_logs }} total (showing latest 40)</span>
                    </div>
                    <div class="max-h-96 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <details v-for="log in activityHistory.ai_logs" :key="log.id" class="history-details py-2.5">
                            <summary class="w-full justify-between">
                                <span class="flex-1 min-w-0 flex flex-wrap items-center justify-between gap-2">
                                    <span class="flex flex-wrap items-center gap-2 min-w-0">
                                        <span class="rounded bg-[var(--surface2)] px-2 py-0.5 text-[10px] font-bold uppercase text-[var(--text)]">{{ log.use_case }}</span>
                                        <span class="font-medium text-[var(--text)]">{{ log.model_name || log.provider_name || 'AI' }}</span>
                                        <span class="text-[var(--text-muted)]">{{ formatDateTime(log.created_at) }}</span>
                                    </span>
                                    <span class="flex items-center gap-2.5 shrink-0 text-[11px]">
                                        <span class="text-[var(--text-muted)]">{{ log.total_tokens.toLocaleString() }} tok</span>
                                        <span class="text-[var(--text-muted)]">${{ Number(log.cost || 0).toFixed(4) }}</span>
                                        <span v-if="log.latency_ms" class="text-[var(--text-muted)]">{{ log.latency_ms }}ms</span>
                                        <span class="uppercase font-bold text-[10px]" :class="log.status === 'success' ? 'text-emerald-500' : 'text-red-500'">{{ log.status }}</span>
                                    </span>
                                </span>
                            </summary>
                            <div class="mt-2 ml-5 rounded-lg bg-[var(--surface2)]/70 p-3 text-[11px] space-y-1.5">
                                <div v-if="log.prompt_preview">
                                    <span class="font-bold text-[var(--text-muted)]">Prompt: </span>
                                    <span class="text-[var(--text)]">{{ log.prompt_preview }}</span>
                                </div>
                                <div v-if="log.error_message" class="text-red-500">
                                    <span class="font-bold">Error: </span>{{ log.error_message }}
                                </div>
                                <div v-if="!log.prompt_preview && !log.error_message" class="text-[var(--text-muted)]">No prompt snippet stored.</div>
                            </div>
                        </details>
                        <div v-if="!activityHistory.ai_logs?.length" class="py-6 text-center text-[var(--text-muted)]">No AI logs recorded yet.</div>
                    </div>
                </div>

                <!-- Essay Submissions History -->
                <div v-if="historyFilter === 'all' || historyFilter === 'other'" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">Essay Submissions</h2>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">{{ activityHistory.counts.essays }} total</span>
                    </div>
                    <div class="max-h-72 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <div v-for="es in activityHistory.essays" :key="es.id" class="py-2.5 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-[var(--text)] uppercase">{{ es.grading_type }}</div>
                                <div class="mt-0.5 text-[var(--text-muted)] line-clamp-2">{{ es.excerpt }}</div>
                                <div class="mt-0.5 text-[10px] text-[var(--text-muted)]">{{ formatDateTime(es.created_at) }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div v-if="es.score !== null && es.score !== undefined" class="font-bold text-[var(--text)]">Score: {{ es.score }}</div>
                                <span class="uppercase text-[10px] font-bold" :class="es.status === 'completed' || es.status === 'graded' ? 'text-emerald-500' : 'text-amber-500'">
                                    {{ es.status || 'submitted' }}
                                </span>
                            </div>
                        </div>
                        <div v-if="!activityHistory.essays?.length" class="py-6 text-center text-[var(--text-muted)]">No essay submissions yet.</div>
                    </div>
                </div>

                <!-- Book Reading History -->
                <div v-if="historyFilter === 'all' || historyFilter === 'other'" class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h2 class="font-heading text-lg font-bold">Book Reading History</h2>
                        <span class="text-xs font-semibold text-[var(--text-muted)]">{{ activityHistory.counts.reading_sessions }} sessions</span>
                    </div>
                    <div class="max-h-72 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                        <div v-for="rs in activityHistory.reading_sessions" :key="rs.id" class="py-2.5 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-[var(--text)] truncate">{{ rs.book_title }}</div>
                                <div class="mt-0.5 text-[var(--text-muted)]">{{ formatDateTime(rs.last_activity_at) }}</div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="font-bold text-[var(--text)]">{{ rs.pages_read }} pages</div>
                                <div class="text-[10px] text-[var(--text-muted)]">Last p.{{ rs.last_page }} · {{ formatDuration(rs.duration_seconds) }}</div>
                            </div>
                        </div>
                        <div v-if="!activityHistory.reading_sessions?.length" class="py-6 text-center text-[var(--text-muted)]">No reading sessions recorded yet.</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: Transactions, Orders, Invoices & Course/Chapter Purchases -->
        <div v-show="activeTab === 'transactions'" class="grid md:grid-cols-2 gap-6">
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-3">Wallet Transactions</h2>
                <div class="max-h-80 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                    <div v-for="tx in student.wallet_transactions" :key="tx.id" class="py-2.5 flex justify-between gap-2">
                        <div>
                            <div class="font-semibold">{{ tx.category }}</div>
                            <div class="text-[var(--text-muted)]">{{ tx.notes || tx.reference || new Date(tx.created_at).toLocaleString() }}</div>
                        </div>
                        <div class="text-right font-bold" :class="tx.type === 'credit' ? 'text-emerald-500' : 'text-red-500'">
                            {{ tx.type === 'credit' ? '+' : '-' }}৳{{ tx.amount }}
                            <div class="text-[10px] font-normal text-[var(--text-muted)]">Bal: ৳{{ tx.balance_after }}</div>
                        </div>
                    </div>
                    <div v-if="!student.wallet_transactions?.length" class="py-4 text-[var(--text-muted)]">No wallet transactions yet.</div>
                </div>
            </div>

            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-3">Orders &amp; Purchase History</h2>
                <div class="max-h-80 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                    <div v-for="o in student.orders" :key="o.id" class="py-2.5 flex justify-between gap-2">
                        <div>
                            <div class="font-semibold">{{ o.order_number }} · {{ o.payment_method }}</div>
                            <div class="text-[var(--text-muted)]">{{ o.orderable_type?.split('\\').pop() }} #{{ o.orderable_id }} · {{ new Date(o.created_at).toLocaleDateString() }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-bold">৳{{ o.amount }}</div>
                            <span class="uppercase text-[10px] font-bold" :class="o.status === 'paid' || o.status === 'completed' ? 'text-emerald-500' : 'text-amber-500'">{{ o.status }}</span>
                        </div>
                    </div>
                    <div v-if="!student.orders?.length" class="py-4 text-[var(--text-muted)]">No orders yet.</div>
                </div>
            </div>

            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-3">Invoices</h2>
                <div class="max-h-64 overflow-y-auto divide-y divide-[var(--border)] text-xs">
                    <div v-for="inv in student.invoices" :key="inv.id" class="py-2.5 flex justify-between">
                        <div>
                            <div class="font-semibold">{{ inv.invoice_number }}</div>
                            <div class="text-[var(--text-muted)]">Due: {{ inv.due_at ? new Date(inv.due_at).toLocaleDateString() : '—' }}</div>
                        </div>
                        <div class="text-right">
                            <div class="font-bold">৳{{ inv.total }}</div>
                            <span class="uppercase text-[10px] font-bold" :class="inv.status === 'paid' ? 'text-emerald-500' : 'text-amber-500'">{{ inv.status }}</span>
                        </div>
                    </div>
                    <div v-if="!student.invoices?.length" class="py-4 text-[var(--text-muted)]">No invoices yet.</div>
                </div>
            </div>

            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-3">Enrolled Courses &amp; Owned Chapters</h2>
                <div class="space-y-3 text-xs">
                    <div>
                        <div class="font-bold text-[var(--text-muted)] mb-1">Courses ({{ student.course_enrollments?.length || 0 }})</div>
                        <ul class="space-y-1">
                            <li v-for="ce in student.course_enrollments" :key="ce.id">• {{ ce.course?.title || 'Course #' + ce.course_id }}</li>
                            <li v-if="!student.course_enrollments?.length" class="text-[var(--text-muted)]">None</li>
                        </ul>
                    </div>
                    <div>
                        <div class="font-bold text-[var(--text-muted)] mb-1">Purchased Chapters ({{ student.owned_chapters?.length || 0 }})</div>
                        <ul class="space-y-1 max-h-36 overflow-y-auto">
                            <li v-for="oc in student.owned_chapters" :key="oc.id">• {{ oc.chapter?.book?.title }} — {{ oc.chapter?.title }}</li>
                            <li v-if="!student.owned_chapters?.length" class="text-[var(--text-muted)]">None</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: Bookshelf Management & Book Upload Tracking -->
        <div v-show="activeTab === 'books'" class="grid md:grid-cols-2 gap-6">
            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Manage Student Bookshelf</h2>
                <form @submit.prevent="addBookToShelf" class="flex gap-2 mb-5">
                    <select v-model="shelfForm.book_id" class="flex-1 px-3 py-2 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-xs">
                        <option v-for="b in allBooks" :key="b.id" :value="b.id">{{ b.title }} (৳{{ b.price || 0 }})</option>
                    </select>
                    <button type="submit" :disabled="shelfForm.processing" class="px-4 py-2 rounded-lg bg-[var(--primary)] text-white text-xs font-bold">
                        + Add Book
                    </button>
                </form>

                <div class="divide-y divide-[var(--border)] text-xs max-h-96 overflow-y-auto">
                    <div v-for="item in student.book_shelf" :key="item.id" class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-semibold">{{ item.book?.title || 'Book #' + item.book_id }}</div>
                            <div class="text-[var(--text-muted)]">Source: {{ item.source || 'shelf' }}</div>
                        </div>
                        <button type="button" @click="removeBookFromShelf(item.book_id)" class="text-red-500 hover:underline font-semibold">Remove</button>
                    </div>
                    <div v-if="!student.book_shelf?.length" class="py-4 text-[var(--text-muted)]">No books on bookshelf.</div>
                </div>
            </div>

            <div class="rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
                <h2 class="font-heading text-lg font-bold mb-4">Student Uploaded Books Tracking (MyBooks)</h2>
                <div class="mb-3 text-xs text-[var(--text-muted)]">
                    Uploads this month ({{ student.trial_reuploads_month || 'N/A' }}): <strong>{{ student.trial_reuploads_count || 0 }}</strong> · Total stored: <strong>{{ student.my_books?.length || 0 }}</strong>
                </div>
                <div class="divide-y divide-[var(--border)] text-xs max-h-96 overflow-y-auto">
                    <div v-for="mb in student.my_books" :key="mb.id" class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-semibold">{{ mb.title }}</div>
                            <div class="text-[var(--text-muted)]">{{ mb.total_pages || 0 }} pages · Status: {{ mb.status || 'ready' }} · {{ new Date(mb.created_at).toLocaleDateString() }}</div>
                        </div>
                        <button type="button" @click="deleteUploadedBook(mb.id)" class="text-red-500 hover:underline font-semibold">Delete</button>
                    </div>
                    <div v-if="!student.my_books?.length" class="py-4 text-[var(--text-muted)]">No personal PDF books uploaded by this student.</div>
                </div>
            </div>
        </div>

        <!-- TAB 4: Send User-Specific Offer -->
        <div v-show="activeTab === 'offer'" class="max-w-xl rounded-xl border border-[var(--border)] bg-[var(--surface)] p-6">
            <h2 class="font-heading text-lg font-bold mb-1">Send Personal Offer / Notification</h2>
            <p class="text-xs text-[var(--text-muted)] mb-5">Choose whether to send to {{ student.name }} via Push Notification only, Email only, or both.</p>
            <form @submit.prevent="submitOffer" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold mb-2">Delivery Channel</label>
                    <div class="grid grid-cols-3 gap-2 mb-3">
                        <button
                            type="button"
                            @click="setOfferChannelPreset('push')"
                            class="px-3 py-2 rounded-lg border text-xs font-bold transition-colors"
                            :class="offerForm.send_push && !offerForm.send_email
                                ? 'border-[var(--primary)] bg-[var(--primary)]/15 text-[var(--primary)]'
                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text-muted)] hover:border-[var(--primary)]/50'"
                        >
                            Push Only
                        </button>
                        <button
                            type="button"
                            :disabled="!student.email"
                            @click="setOfferChannelPreset('email')"
                            class="px-3 py-2 rounded-lg border text-xs font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                            :class="!offerForm.send_push && offerForm.send_email
                                ? 'border-[var(--primary)] bg-[var(--primary)]/15 text-[var(--primary)]'
                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text-muted)] hover:border-[var(--primary)]/50'"
                        >
                            Email Only
                        </button>
                        <button
                            type="button"
                            :disabled="!student.email"
                            @click="setOfferChannelPreset('both')"
                            class="px-3 py-2 rounded-lg border text-xs font-bold transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                            :class="offerForm.send_push && offerForm.send_email
                                ? 'border-[var(--primary)] bg-[var(--primary)]/15 text-[var(--primary)]'
                                : 'border-[var(--border)] bg-[var(--surface2)] text-[var(--text-muted)] hover:border-[var(--primary)]/50'"
                        >
                            Both (Push + Email)
                        </button>
                    </div>
                    <div class="space-y-2 rounded-lg border border-[var(--border)] bg-[var(--surface2)]/60 p-3">
                        <label class="flex items-center gap-2 text-xs font-medium cursor-pointer">
                            <input v-model="offerForm.send_push" type="checkbox" class="rounded" />
                            <span>In-App &amp; Firebase Push Notification</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs font-medium" :class="student.email ? 'cursor-pointer' : 'opacity-50 cursor-not-allowed'">
                            <input v-model="offerForm.send_email" :disabled="!student.email" type="checkbox" class="rounded" />
                            <span>Email to {{ student.email || '(no email on file)' }}</span>
                        </label>
                    </div>
                    <p v-if="!offerForm.send_push && !offerForm.send_email" class="mt-1.5 text-xs text-red-500">
                        Please select at least one channel (Push or Email).
                    </p>
                    <p v-if="offerForm.errors.channels" class="mt-1.5 text-xs text-red-500">
                        {{ offerForm.errors.channels }}
                    </p>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Offer Title</label>
                    <input v-model="offerForm.title" type="text" required placeholder="e.g. আপনার জন্য ৩০% স্পেশাল ডিসকাউন্ট!" class="w-full px-3.5 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Message</label>
                    <textarea v-model="offerForm.body" rows="4" required placeholder="Write personal offer details..." class="w-full px-3.5 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold mb-1">Clickable Link (Optional)</label>
                    <input v-model="offerForm.action_url" type="text" placeholder="/subscription/plans or https://sikhun.com/..." class="w-full px-3.5 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)] text-sm" />
                </div>
                <button
                    type="submit"
                    :disabled="offerForm.processing || (!offerForm.send_push && !offerForm.send_email)"
                    class="px-5 py-2.5 rounded-lg bg-[var(--primary)] text-white text-sm font-bold disabled:opacity-60"
                >
                    {{
                        offerForm.processing
                            ? 'Sending...'
                            : (offerForm.send_push && offerForm.send_email
                                ? 'Send Push & Email Now'
                                : (offerForm.send_push ? 'Send Push Notification Now' : 'Send Email Now'))
                    }}
                </button>
            </form>
        </div>
    </AdminLayout>
</template>
