<script setup>
import { Link, router } from '@inertiajs/vue3';
import Btn from '@/Components/Btn.vue';
import { useI18n } from '@/i18n';
import { time } from '@/utils/format';

/* Просьба гостя на экране официанта. */
const props = defineProps({
    call: { type: Object, required: true },
    order: { type: Object, required: true },
    // В списке столов — ссылка на заказ; на самом заказе она не нужна.
    linked: { type: Boolean, default: false },
});

const { t } = useI18n();

const done = () =>
    router.post(
        route('waiter.calls.done', props.call.id),
        {},
        { preserveScroll: true },
    );
// Запрос счёта сам закрывает просьбу «принесите счёт».
const makeBill = () =>
    router.post(
        route('waiter.bill', props.order.id),
        { stay: 1 },
        { preserveScroll: true },
    );
</script>

<template>
    <section
        class="pulse-ring flex flex-col gap-2.5 rounded-lg border-2 border-accent bg-surface p-3"
        :aria-label="`${t(`waiter.call_${call.type}`)} ${order.table?.number}`"
    >
        <div class="flex items-baseline justify-between gap-2">
            <span class="text-[17px] font-bold"
                >{{ t(`waiter.call_${call.type}`) }} · {{ t('tables.table') }}
                {{ order.table?.number }}</span
            >
            <span class="font-mono text-xs text-accent">{{
                time(call.created_at)
            }}</span>
        </div>
        <p v-if="call.comment" class="text-[15px] text-ink-2">
            «{{ call.comment }}»
        </p>
        <Link
            v-if="linked"
            :href="route('waiter.order', order.id)"
            class="self-start text-sm font-semibold text-accent underline"
            >{{ t('waiter.call_open') }}</Link
        >
        <div class="flex gap-2">
            <Btn
                class="flex-1"
                size="xl"
                :variant="
                    call.type === 'bill' && order.status === 'open'
                        ? 'secondary'
                        : 'primary'
                "
                @click="done"
                >{{ t('waiter.call_done') }}</Btn
            >
            <Btn
                v-if="call.type === 'bill' && order.status === 'open'"
                class="flex-1"
                size="xl"
                @click="makeBill"
                >{{ t('waiter.call_make_bill') }}</Btn
            >
        </div>
    </section>
</template>
