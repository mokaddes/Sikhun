import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useI18n } from '@/i18n';

const DEFAULTS = {
    email: 'info@sikhun.com',
    whatsapp: '+8801521478130',
    facebook_url: 'https://www.facebook.com/sikhun.page',
    youtube_url: 'https://www.youtube.com/channel/UCH9OZfiw80Ex6CSJhIOeGqQ',
};

export function useContactChannels() {
    const page = usePage();
    const { locale } = useI18n();

    const contact = computed(() => {
        const site = page.props.site || {};
        const email = site.email || DEFAULTS.email;
        const whatsapp = site.whatsapp || site.phone || DEFAULTS.whatsapp;
        const whatsappDigits = String(whatsapp).replace(/\D+/g, '');
        const facebookUrl = site.facebook_url || DEFAULTS.facebook_url;
        const youtubeUrl = site.youtube_url || DEFAULTS.youtube_url;
        const bn = locale.value === 'bn';

        return {
            email,
            whatsapp,
            whatsappUrl: `https://wa.me/${whatsappDigits}`,
            facebookUrl,
            youtubeUrl,
            items: [
                {
                    key: 'whatsapp',
                    label: bn ? 'হোয়াটসঅ্যাপ' : 'WhatsApp',
                    value: whatsapp,
                    href: `https://wa.me/${whatsappDigits}`,
                    external: true,
                },
                {
                    key: 'email',
                    label: bn ? 'ইমেইল' : 'Email',
                    value: email,
                    href: `mailto:${email}`,
                    external: false,
                },
                {
                    key: 'facebook',
                    label: bn ? 'ফেসবুক পেজ' : 'Facebook Page',
                    value: 'facebook.com/sikhun.page',
                    href: facebookUrl,
                    external: true,
                },
                {
                    key: 'youtube',
                    label: bn ? 'ইউটিউব চ্যানেল' : 'YouTube',
                    value: bn ? 'Sikhun YouTube' : 'Sikhun YouTube Channel',
                    href: youtubeUrl,
                    external: true,
                },
            ],
        };
    });

    return { contact };
}
