<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import PublicLayout from '@/Components/Layout/PublicLayout.vue';
import SeoHead from '@/Components/Seo/SeoHead.vue';
import { useI18n } from '@/i18n';
import { useContactChannels } from '@/composables/useContactChannels';

defineProps({
    seo: Object,
});

const { t, locale } = useI18n();
const { contact } = useContactChannels();
const form = useForm({ name: '', email: '', subject: '', message: '' });

function submit() {
    form.post('/contact', { preserveScroll: true, onSuccess: () => form.reset('subject', 'message') });
}
</script>

<template>
    <SeoHead v-if="seo" :seo="seo" />
    <Head v-else :title="t('nav.contact')" />
    <PublicLayout>
        <div class="max-w-5xl mx-auto px-5 py-14 sm:py-16">
            <div class="mb-10">
                <h1 class="font-heading text-3xl sm:text-4xl font-extrabold mb-2">{{ t('contact_page.title') }}</h1>
                <p class="text-[var(--text-muted)]">{{ t('contact_page.subtitle') }}</p>
            </div>

            <div class="grid gap-8 lg:grid-cols-5 items-start">
                <!-- Direct Contact Channels -->
                <div class="lg:col-span-2 space-y-4">
                    <div class="rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6">
                        <h2 class="font-heading text-lg font-bold mb-1">
                            {{ locale === 'bn' ? 'সরাসরি যোগাযোগ করুন' : 'Direct Contact' }}
                        </h2>
                        <p class="text-xs text-[var(--text-muted)] mb-5">
                            {{ locale === 'bn' ? 'যেকোনো প্রশ্ন বা সহায়তার জন্য নিচের মাধ্যমে মেসেজ দিন।' : 'Reach us directly on WhatsApp, email, or social channels.' }}
                        </p>

                        <div class="space-y-3">
                            <a
                                v-for="item in contact.items"
                                :key="item.key"
                                :href="item.href"
                                :target="item.external ? '_blank' : undefined"
                                :rel="item.external ? 'noopener noreferrer' : undefined"
                                class="flex items-center justify-between gap-3 rounded-xl border border-[var(--border)] bg-[var(--surface2)] px-4 py-3 transition hover:border-[var(--primary)]"
                            >
                                <div class="flex items-center gap-3 min-w-0">
                                    <span
                                        :class="['icon contact-icon shrink-0 flex h-9 w-9 items-center justify-center rounded-lg border border-[var(--border)] bg-[var(--surface)]', `contact-icon--${item.key}`]"
                                        style="--icon-style-size: 1.125rem;"
                                        aria-hidden="true"
                                    ></span>
                                    <div class="min-w-0">
                                        <div class="text-[11px] font-bold uppercase tracking-wider text-[var(--text-muted)]">
                                            {{ item.label }}
                                        </div>
                                        <div class="text-sm font-semibold text-[var(--text)] truncate" :dir="item.key === 'whatsapp' ? 'ltr' : undefined">
                                            {{ item.value }}
                                        </div>
                                    </div>
                                </div>
                                <span class="text-xs font-bold text-[var(--primary)] shrink-0">→</span>
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Message Form -->
                <form @submit.prevent="submit" class="lg:col-span-3 space-y-5 rounded-2xl border border-[var(--border)] bg-[var(--surface)] p-6 sm:p-8">
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium mb-1.5">{{ t('common.name') }}</label>
                            <input v-model="form.name" type="text" required class="w-full px-4 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)]" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1.5">{{ t('common.email') }}</label>
                            <input v-model="form.email" type="email" required class="w-full px-4 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)]" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1.5">{{ t('contact_page.subject') }}</label>
                        <input v-model="form.subject" type="text" required class="w-full px-4 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)]" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium mb-1.5">{{ t('contact_page.message') }}</label>
                        <textarea v-model="form.message" rows="5" required class="w-full px-4 py-2.5 rounded-lg bg-[var(--surface2)] border border-[var(--border)]"></textarea>
                        <p v-if="form.errors.message" class="text-[var(--accent)] text-xs mt-1">{{ form.errors.message }}</p>
                    </div>
                    <button type="submit" :disabled="form.processing" class="w-full py-3 rounded-lg bg-[var(--primary)] hover:bg-[var(--primary-hover)] text-white font-semibold disabled:opacity-60">
                        {{ form.processing ? t('common.saving') : t('contact_page.send') }}
                    </button>
                </form>
            </div>
        </div>
    </PublicLayout>
</template>
