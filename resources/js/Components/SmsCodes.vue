<script setup>
// Коды входа в приложение, которые не ушли по SMS: сотрудник передаёт их клиенту сам.
import { useI18n } from '@/i18n';
import { phone, time } from '@/utils/format';

defineProps({
    // { gateway_ready, codes: [{ id, phone, code, expires_at }] }
    sms: { type: Object, required: true },
});
const { t } = useI18n();
</script>

<template>
    <section
        v-if="!sms.gateway_ready || sms.codes.length"
        class="flex flex-col gap-3 rounded-lg border border-ochre bg-ochre-soft p-5"
        aria-live="polite"
    >
        <h2 class="text-lg font-semibold">{{ t('settings.sms_codes') }}</h2>
        <p class="text-sm">
            {{
                sms.gateway_ready
                    ? t('settings.sms_failed')
                    : t('settings.sms_no_gateway')
            }}
        </p>
        <p class="text-xs text-ink-2">{{ t('settings.sms_warning') }}</p>

        <ul
            v-if="sms.codes.length"
            class="flex flex-col rounded-md border border-line bg-surface"
        >
            <li
                v-for="c in sms.codes"
                :key="c.id"
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t border-line px-4 py-3 first:border-t-0"
            >
                <a
                    :href="`tel:${c.phone}`"
                    class="font-mono text-sm hover:underline"
                    >{{ phone(c.phone) }}</a
                >
                <span
                    class="font-mono text-2xl font-semibold tracking-widest"
                    >{{ c.code }}</span
                >
                <span class="text-xs text-ink-3">{{
                    t('settings.sms_valid_until', { time: time(c.expires_at) })
                }}</span>
            </li>
        </ul>
        <p v-else class="text-sm text-ink-2">{{ t('settings.sms_empty') }}</p>
    </section>
</template>
