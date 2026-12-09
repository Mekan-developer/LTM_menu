<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import LangSwitch from '@/Components/LangSwitch.vue';
import OrderEditor from '@/Components/Guest/OrderEditor.vue';
import CallWaiter from '@/Components/Guest/CallWaiter.vue';
import { useI18n } from '@/i18n';
import { money } from '@/utils/format';

const props = defineProps({
    token: { type: String, required: true },
    initial: { type: Object, required: true },
    restaurant: { type: String, default: '' },
});

const { t, loc } = useI18n();
const state = ref(props.initial);
let timer = null;

async function poll() {
    try {
        state.value = (
            await axios.get(route('guest.order.status', props.token))
        ).data;
    } catch {
        /* нет связи */
    }
}

// Вкладка в фоне не опрашивает сервер (у ресторана десятки гостей), а при возврате обновляется сразу.
const tick = () => {
    if (document.visibilityState === 'visible') poll();
};
onMounted(() => {
    timer = setInterval(tick, 5000);
    document.addEventListener('visibilitychange', tick);
});
onUnmounted(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', tick);
});

// Доставка и самовывоз (ТЗ 2.6) идут по статусу доставки, зал — по статусам блюд.
const isDelivery = computed(() => (state.value.channel ?? 'hall') !== 'hall');
const deliverySteps = computed(() =>
    state.value.channel === 'pickup'
        ? ['new', 'cooking', 'ready', 'issued']
        : ['new', 'cooking', 'ready', 'on_way', 'delivered'],
);
const deliveryIndex = {
    new: 0,
    accepted: 1,
    cooking: 1,
    ready: 2,
    on_way: 3,
    delivered: 4,
    issued: 3,
};
const steps = computed(() =>
    isDelivery.value
        ? deliverySteps.value
        : ['pending', 'sent', 'ready', 'served'],
);
const stage = computed(() => {
    if (isDelivery.value)
        return deliveryIndex[state.value.delivery_status] ?? 0;
    const st = state.value.items
        .map((i) => steps.value.indexOf(i.status))
        .filter((i) => i >= 0);
    return st.length ? Math.min(...st) : 0;
});
const cancelled = computed(() =>
    isDelivery.value
        ? state.value.delivery_status === 'cancelled'
        : state.value.status === 'cancelled' || !state.value.items.length,
);
const stepLabel = (s) =>
    isDelivery.value ? t(`guest.d_step_${s}`) : t(`guest.step_${s}`);
const heading = computed(() => {
    if (!isDelivery.value)
        return cancelled.value
            ? t('guest.stage_cancelled')
            : t(`guest.stage_${steps.value[stage.value]}`);
    const st = state.value.delivery_status;
    if (st === 'ready') return t(`guest.d_ready_${state.value.channel}`);
    return t(`guest.d_${st}`);
});

// Когда всё подано, последний этап тоже считается пройденным (галочка, а не часы).
const finished = computed(() =>
    ['served', 'delivered', 'issued'].includes(steps.value[stage.value]),
);
const passed = (i) => i < stage.value || finished.value;
const current = (i) => i === stage.value && !finished.value;

/*
 * Одинаковые блюда с одинаковым статусом (из разных дозаказов)
 * показываем одной строкой: «4 × Palaw», а не «2 × Palaw» дважды.
 */
const rows = computed(() => {
    const map = new Map();
    for (const i of state.value.items) {
        const key = `${i.name_tm}|${i.status}`;
        const row = map.get(key);
        if (row) row.quantity += i.quantity;
        else map.set(key, { ...i });
    }
    return [...map.values()];
});

/*
 * Изменение заказа: пока официант не принял отправку, гость меняет её сам,
 * дальше — только через официанта.
 */
const editing = ref(null);
const editable = computed(() => state.value.editable ?? []);
const editingLocked = computed(
    () => !editable.value.some((b) => b.batch === editing.value?.batch),
);
const askWaiter = computed(
    () =>
        !isDelivery.value &&
        !editable.value.length &&
        ['open', 'bill_requested'].includes(state.value.status) &&
        state.value.items.some((i) => i.status !== 'pending'),
);
const summary = (batch) =>
    batch.items.map((i) => `${i.quantity} × ${loc(i, 'name')}`).join(', ');
function saved(data) {
    state.value = data;
    editing.value = null;
}

const statusClass = (s) =>
    ({
        pending: 'text-g-accent/75',
        sent: 'text-g-accent',
        ready: 'font-semibold text-ok',
        served: 'text-g-muted',
    })[s] ?? 'text-g-muted';

const back = () =>
    isDelivery.value
        ? (window.location.href = route('guest.delivery'))
        : window.history.back();
</script>

<template>
    <Head :title="t('guest.your_order')" />
    <div class="min-h-[100dvh] bg-g-bg font-guest text-g-ink">
        <header class="border-b border-g-line">
            <div
                class="mx-auto flex max-w-xl items-center gap-2.5 px-5 pt-4 pb-3"
            >
                <span class="flex-1 font-serif text-[22px] leading-6 italic">{{
                    restaurant
                }}</span>
                <span
                    class="flex h-8 items-center rounded-lg bg-g-ink px-3 text-[13px] font-semibold text-g-bg"
                    >{{
                        isDelivery
                            ? t('guest.d_number', { n: state.number })
                            : `${t('tables.table')} ${state.table}`
                    }}</span
                >
                <LangSwitch />
            </div>
        </header>

        <main class="mx-auto flex max-w-xl flex-col gap-5 px-4 pt-8 pb-12">
            <!-- Итог отправки: галочка и текущий этап -->
            <div class="flex flex-col items-center gap-4 px-1 text-center">
                <div
                    class="flex size-[76px] items-center justify-center rounded-full text-white"
                    :class="
                        cancelled
                            ? 'bg-g-muted'
                            : 'status-badge shadow-[0_12px_28px_-12px_rgba(126,53,25,0.65)]'
                    "
                >
                    <svg
                        class="size-9"
                        viewBox="0 0 34 34"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="3"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        aria-hidden="true"
                    >
                        <path v-if="cancelled" d="M10 10l14 14M24 10 10 24" />
                        <path v-else d="M8 17.5 14 23.5 26 11" />
                    </svg>
                </div>
                <h1
                    class="font-serif text-[34px] leading-10 font-semibold"
                    aria-live="polite"
                >
                    {{ heading }}
                </h1>
            </div>

            <!-- Таймлайн этапов -->
            <ol
                v-if="!cancelled"
                class="dish-card flex flex-col rounded-2xl bg-g-card px-5 py-4"
            >
                <li
                    v-for="(s, i) in steps"
                    :key="s"
                    class="relative flex items-center gap-4 py-2.5"
                    :aria-current="current(i) ? 'step' : undefined"
                >
                    <!-- Линия к следующему этапу -->
                    <span
                        v-if="i < steps.length - 1"
                        class="absolute top-[calc(50%+14px)] left-[13px] h-[calc(100%-28px)] w-0.5 rounded-full"
                        :class="passed(i) ? 'bg-g-accent' : 'bg-g-line'"
                        aria-hidden="true"
                    />

                    <span
                        class="relative flex size-7 shrink-0 items-center justify-center rounded-full"
                        :class="
                            passed(i)
                                ? 'bg-g-accent text-white'
                                : current(i)
                                  ? 'bg-g-accent text-white ring-[5px] ring-g-accent/15'
                                  : 'border-2 border-g-line bg-g-card'
                        "
                        aria-hidden="true"
                    >
                        <!-- пройден -->
                        <svg
                            v-if="passed(i)"
                            class="size-3.5"
                            viewBox="0 0 14 14"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2.2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M3 7.5 5.8 10 11 4.5" />
                        </svg>
                        <!-- текущий: часы -->
                        <svg
                            v-else-if="current(i)"
                            class="size-4"
                            viewBox="0 0 16 16"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                        >
                            <circle cx="8" cy="8" r="5.6" />
                            <path d="M8 5v3.2l2 1.3" />
                        </svg>
                    </span>

                    <span
                        class="text-[17px]"
                        :class="
                            current(i)
                                ? 'font-semibold text-g-accent'
                                : passed(i)
                                  ? 'text-g-ink'
                                  : 'text-g-muted/60'
                        "
                        >{{ stepLabel(s) }}</span
                    >
                </li>
            </ol>

            <!-- Заказанные блюда -->
            <section
                v-if="rows.length"
                class="dish-card flex flex-col rounded-2xl bg-g-card px-5 py-2"
            >
                <ul>
                    <li
                        v-for="r in rows"
                        :key="r.id"
                        class="flex items-baseline justify-between gap-4 border-t border-g-line/70 py-3 first:border-t-0"
                    >
                        <span class="text-[17px] leading-6">
                            <span class="font-semibold num"
                                >{{ r.quantity }} ×</span
                            >
                            {{ loc(r, 'name') }}
                        </span>
                        <span
                            v-if="!isDelivery"
                            class="shrink-0 text-[15px] whitespace-nowrap"
                            :class="statusClass(r.status)"
                            >{{ t(`item_status.${r.status}`) }}</span
                        >
                    </li>
                </ul>
                <div
                    v-if="state.delivery_fee"
                    class="-mx-5 mt-1 flex items-baseline justify-between border-t border-g-line px-5 pt-3 text-[15px] text-g-muted"
                >
                    <span>{{ t('guest.fee') }}</span
                    ><span class="num">{{
                        money(state.delivery_fee, true)
                    }}</span>
                </div>
                <div
                    v-if="state.total"
                    class="-mx-5 mt-1 flex items-baseline justify-between border-t border-g-line px-5 pt-3.5 pb-2"
                >
                    <span class="text-[17px]">{{ t('guest.total') }}</span
                    ><span class="text-[22px] font-bold num">{{
                        money(state.total, true)
                    }}</span>
                </div>
            </section>

            <button
                v-for="b in editable"
                :key="b.batch"
                type="button"
                class="dish-card flex items-center gap-4 rounded-2xl bg-g-card px-5 py-4 text-left transition active:scale-[0.99]"
                @click="editing = b"
            >
                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span class="text-[17px] font-semibold text-g-accent">{{
                        t('guest.edit_order')
                    }}</span>
                    <span class="text-[15px] text-g-muted">{{
                        editable.length > 1 ? summary(b) : t('guest.edit_hint')
                    }}</span>
                </span>
                <span class="text-xl text-g-accent" aria-hidden="true">→</span>
            </button>
            <p
                v-if="askWaiter"
                class="px-1 text-center text-[15px] text-g-muted"
            >
                {{ t('guest.edit_ask_waiter') }}
            </p>

            <!-- После оплаты — приглашение оценить (ТЗ 2.9) -->
            <a
                v-if="state.review_url"
                :href="state.review_url"
                class="dish-card flex items-center gap-4 rounded-2xl bg-g-card px-5 py-4 transition active:scale-[0.99]"
            >
                <span class="flex flex-1 flex-col gap-0.5">
                    <span class="text-[17px] font-semibold">{{
                        t('review.invite')
                    }}</span>
                    <span class="text-[15px] text-g-muted">{{
                        t('review.invite_text')
                    }}</span>
                </span>
                <span class="flex gap-0.5 text-g-accent" aria-hidden="true">
                    <svg
                        v-for="n in 5"
                        :key="n"
                        class="size-5"
                        viewBox="0 0 24 24"
                        fill="currentColor"
                    >
                        <path
                            d="M12 2.8l2.8 5.9 6.4.8-4.7 4.4 1.2 6.4L12 17.2l-5.7 3.1 1.2-6.4-4.7-4.4 6.4-.8z"
                        />
                    </svg>
                </span>
            </a>
            <p
                v-else-if="state.reviewed"
                class="px-1 text-center text-[15px] text-g-muted"
            >
                {{ t('review.thanks') }}
            </p>

            <CallWaiter
                v-if="state.can_call"
                :token="token"
                :calls="state.calls"
                :bill-requested="state.status === 'bill_requested'"
                @sent="poll"
            />

            <button
                type="button"
                class="mt-1 h-14 rounded-xl border-[1.5px] border-g-ink bg-g-card text-[17px] font-semibold shadow-[0_1px_2px_rgb(33_28_23/0.06)] transition active:scale-[0.98] active:bg-g-bg"
                @click="back"
            >
                {{ t('guest.order_more') }}
            </button>
        </main>

        <OrderEditor
            v-if="editing"
            :key="editing.batch"
            :token="token"
            :batch="editing"
            :locked="editingLocked"
            @close="editing = null"
            @saved="saved"
            @stale="poll"
        />
    </div>
</template>

<style scoped>
.dish-card {
    box-shadow:
        0 0 0 1px var(--color-g-line),
        0 1px 2px rgb(33 28 23 / 0.05),
        0 10px 24px -14px rgb(33 28 23 / 0.28);
}

.status-badge {
    background: linear-gradient(
        135deg,
        var(--color-ok) 0%,
        var(--color-g-accent) 100%
    );
}
</style>
