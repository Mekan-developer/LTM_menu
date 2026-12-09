<script setup>
// Страница ошибки (403, 404, 500, 503). Гостю по QR-коду или ссылке на заказ — в стиле гостевых
// страниц, с подсказкой, что делать; сотруднику — со ссылкой на главную.
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import LangSwitch from '@/Components/LangSwitch.vue';
import { useI18n } from '@/i18n';

const props = defineProps({
    status: { type: Number, required: true },
    guest: { type: Boolean, default: false },
});

const { t } = useI18n();
const key = computed(() =>
    props.guest && props.status === 404 ? 'guest_404' : `s${props.status}`,
);
const title = computed(() => t(`errors.${key.value}.title`));
const reload = () => window.location.reload();
const back = () => window.history.back();
</script>

<template>
    <Head :title="title" />
    <div class="min-h-[100dvh] bg-g-bg font-guest text-g-ink">
        <header class="border-b border-g-line">
            <div
                class="mx-auto flex max-w-xl items-center justify-end gap-2.5 px-5 pt-4 pb-3"
            >
                <LangSwitch />
            </div>
        </header>

        <main
            class="mx-auto flex max-w-xl flex-col items-center gap-5 px-4 pt-14 pb-12 text-center"
        >
            <span class="font-mono text-[15px] text-g-muted">{{ status }}</span>
            <h1 class="font-serif text-[34px] leading-10 font-semibold">
                {{ title }}
            </h1>
            <p class="text-[17px] text-g-muted">
                {{ t(`errors.${key}.text`) }}
            </p>

            <div class="mt-3 flex w-full flex-col gap-3">
                <button
                    v-if="status >= 500"
                    type="button"
                    class="h-14 rounded-xl bg-g-accent text-[17px] font-semibold text-white shadow-[0_10px_24px_-10px_rgba(126,53,25,0.6)] transition active:scale-[0.98] active:bg-g-accent-dark"
                    @click="reload"
                >
                    {{ t('errors.retry') }}
                </button>
                <a
                    v-if="!guest"
                    :href="route('home')"
                    class="flex h-14 items-center justify-center rounded-xl border-[1.5px] border-g-ink bg-g-card text-[17px] font-semibold transition active:scale-[0.98]"
                >
                    {{ t('errors.home') }}
                </a>
                <button
                    v-else-if="status < 500"
                    type="button"
                    class="h-14 rounded-xl border-[1.5px] border-g-ink bg-g-card text-[17px] font-semibold transition active:scale-[0.98]"
                    @click="back"
                >
                    {{ t('errors.back') }}
                </button>
            </div>
        </main>
    </div>
</template>
