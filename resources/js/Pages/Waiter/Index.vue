<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import WaiterLayout from '@/Layouts/WaiterLayout.vue';
import Btn from '@/Components/Btn.vue';
import HallCanvas from '@/Components/Hall/HallCanvas.vue';
import WaiterCallCard from '@/Components/WaiterCallCard.vue';
import { useI18n } from '@/i18n';
import { date, money, time } from '@/utils/format';
import { isStale } from '@/Components/Hall/hall';
import { useRealtime } from '@/composables/useRealtime';
import { useSound } from '@/composables/useSound';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    freeTables: { type: Array, default: () => [] },
    halls: { type: Array, default: () => [] },
    hallId: { type: Number, default: null },
    board: { type: Object, default: () => ({ tables: [], elements: [] }) },
});

const { t, loc } = useI18n();
const page = usePage();
const sound = useSound();
const me = computed(() => page.props.auth.user);
const seeAll = computed(() => me.value.permissions.includes('transfer_tables'));

const reload = () =>
    router.reload({
        only: ['orders', 'freeTables', 'board'],
        preserveScroll: true,
    });

// «Список | Схема» — выбор запоминается на устройстве.
const view = ref('list');
try {
    view.value =
        localStorage.getItem('waiter-view') === 'hall' ? 'hall' : 'list';
} catch {
    /* приватный режим */
}
function setView(v) {
    view.value = v;
    try {
        localStorage.setItem('waiter-view', v);
    } catch {
        /* */
    }
}
const hall = computed(() => props.halls.find((h) => h.id === props.hallId));
const goHall = (id) =>
    router.get(
        route('waiter.index'),
        { hall: id },
        {
            preserveState: true,
            preserveScroll: true,
            only: ['hallId', 'board'],
        },
    );
// Тап по своему столу — заказ, по свободному — открыть стол. Чужие столы не трогаем.
function onHallTap(tb) {
    if (['free', 'reserved'].includes(tb.status))
        router.post(route('waiter.open', tb.id));
    else if (tb.details && tb.order_id)
        router.visit(route('waiter.order', tb.order_id));
}
// Событие зала приходит и после оплаты на кассе — оплаченный стол уходит из списка.
useRealtime('hall', 'hall.changed', reload);

useRealtime('waiters', 'waiter.alert', (payload) => {
    if (payload) {
        const mine =
            payload.waiter_id === null ||
            payload.waiter_id === me.value.id ||
            seeAll.value;
        if (!mine) return;
        if (['qr_order', 'qr_changed', 'call'].includes(payload.type))
            sound.newOrder();
        else if (
            !['call_done', 'order_changed', 'order_deleted'].includes(
                payload.type,
            )
        )
            sound.ready();
    }
    reload();
});

// Состояние стола для карточки: что от официанта нужно прямо сейчас.
const cards = computed(() =>
    props.orders.map((o) => {
        const byStatus = (s) => o.items.filter((i) => i.status === s);
        const pending = byStatus('pending');
        const ready = byStatus('ready');
        const sent = byStatus('sent');
        const pendingBatches = [...new Set(pending.map((i) => i.batch))].map(
            (batch) => ({
                batch,
                items: pending.filter((i) => i.batch === batch),
                edited: pending.some(
                    (i) => i.batch === batch && i.guest_edited,
                ),
                total: pending
                    .filter((i) => i.batch === batch)
                    .reduce((s, i) => s + i.total, 0),
            }),
        );

        let head = t('waiter.state_open');
        let tone = 'text-ink-2';
        if (o.calls?.length) {
            head = t('waiter.state_call');
            tone = 'text-accent';
        } else if (pending.length) {
            head = t('waiter.state_qr');
            tone = 'text-accent';
        } else if (ready.length) {
            head = t('waiter.state_ready');
            tone = 'text-ok';
        } else if (o.status === 'bill_requested') {
            head = t('waiter.state_bill');
            tone = 'text-accent';
        } else if (sent.length) {
            head = t('waiter.state_kitchen', { n: sent.length });
            tone = 'text-ochre-ink';
        }

        return {
            ...o,
            pendingBatches,
            ready,
            sent,
            head,
            tone,
            bill: o.status === 'bill_requested',
        };
    }),
);

// QR-партия: пока запрос идёт, кнопки неактивны — второе нажатие не уйдёт.
const busyBatch = ref(null);
const qrAction = (name, order, batch) =>
    router.post(
        route(name, [order.id, batch]),
        {},
        {
            preserveScroll: true,
            onStart: () => (busyBatch.value = `${order.id}:${batch}`),
            onFinish: () => (busyBatch.value = null),
        },
    );
const confirm = (order, batch) => qrAction('waiter.qr.confirm', order, batch);
const reject = (order, batch) => qrAction('waiter.qr.reject', order, batch);
// Стол, открытый в прошлые дни, — с датой: «16:01» без даты выглядит как сегодня.
const openedAt = (o) =>
    isStale(o.opened_at) ? date(o.opened_at) : time(o.opened_at);
const openTable = (table) => router.post(route('waiter.open', table.id));

// «Позвать официанта»: просьбы гостей — выше всего, в списке и на схеме.
const calls = computed(() =>
    props.orders.flatMap((order) =>
        (order.calls ?? []).map((call) => ({ ...call, order })),
    ),
);
</script>

<template>
    <WaiterLayout :title="t('waiter.my_tables')">
        <div v-if="calls.length" class="mb-3 flex flex-col gap-2.5">
            <WaiterCallCard
                v-for="c in calls"
                :key="c.id"
                :call="c"
                :order="c.order"
                linked
            />
        </div>

        <div
            v-if="halls.length"
            class="mb-3 grid grid-cols-2 overflow-hidden rounded-md border border-line text-sm"
            role="tablist"
        >
            <button
                v-for="v in ['list', 'hall']"
                :key="v"
                type="button"
                role="tab"
                :aria-selected="view === v"
                class="h-10"
                :class="
                    view === v
                        ? 'bg-ink font-semibold text-paper'
                        : 'bg-surface text-ink-2'
                "
                @click="setView(v)"
            >
                {{ t(`waiter.view_${v}`) }}
            </button>
        </div>

        <!-- Схема зала, вписанная в ширину телефона -->
        <div v-if="view === 'hall' && hall" class="flex flex-col gap-3">
            <div v-if="halls.length > 1" class="flex gap-2 overflow-x-auto">
                <button
                    v-for="h in halls"
                    :key="h.id"
                    type="button"
                    class="h-9 shrink-0 rounded-sm border px-3 text-sm"
                    :class="
                        h.id === hallId
                            ? 'border-ink bg-ink text-paper'
                            : 'border-line'
                    "
                    @click="goHall(h.id)"
                >
                    {{ loc(h, 'name') }}
                </button>
            </div>
            <HallCanvas
                :hall="hall"
                :tables="board.tables"
                :elements="board.elements"
                crop
                @select="onHallTap"
            />
            <p class="text-xs text-ink-3">{{ t('waiter.hall_hint') }}</p>
        </div>

        <div v-else class="flex flex-col gap-2.5">
            <!-- QR-заказы — первыми и крупно: одно нажатие отправляет на кухню -->
            <template v-for="o in cards" :key="`qr-${o.id}`">
                <section
                    v-for="b in o.pendingBatches"
                    :key="b.batch"
                    class="pulse-ring flex flex-col gap-2.5 rounded-lg border-2 border-accent bg-surface p-3"
                    :aria-label="`${t('waiter.qr_order')} ${o.table?.number}`"
                >
                    <div class="flex items-baseline justify-between">
                        <span class="text-[17px] font-bold"
                            >{{ t('waiter.qr_order') }} ·
                            {{ t('tables.table') }} {{ o.table?.number }}</span
                        >
                        <span class="font-mono text-xs text-accent">{{
                            time(b.items[0]?.sent_at ?? o.opened_at)
                        }}</span>
                    </div>
                    <p
                        v-if="b.edited"
                        class="text-[13px] font-semibold text-accent"
                    >
                        {{ t('waiter.guest_changed') }}
                    </p>
                    <p class="text-[15px] text-ink-2">
                        {{
                            b.items
                                .map(
                                    (i) =>
                                        `${loc(i, 'name')}${i.quantity > 1 ? ' ×' + i.quantity : ''}`,
                                )
                                .join(' · ')
                        }}
                        <span class="font-mono text-ink"
                            >· {{ money(b.total) }}</span
                        >
                    </p>
                    <p v-if="o.guest_comment" class="text-[13px] text-accent">
                        «{{ o.guest_comment }}»
                    </p>
                    <div class="grid grid-cols-[96px_1fr] gap-2">
                        <Btn
                            variant="secondary"
                            size="xl"
                            :disabled="busyBatch === `${o.id}:${b.batch}`"
                            @click="reject(o, b.batch)"
                            >{{ t('waiter.reject') }}</Btn
                        >
                        <Btn
                            size="xl"
                            :loading="busyBatch === `${o.id}:${b.batch}`"
                            @click="confirm(o, b.batch)"
                            >{{ t('waiter.to_kitchen') }}</Btn
                        >
                    </div>
                </section>
            </template>

            <Link
                v-for="o in cards"
                :key="o.id"
                :href="route('waiter.order', o.id)"
                class="grid min-h-[76px] grid-cols-[64px_1fr_auto] items-center gap-3 rounded-lg border bg-surface py-2.5 pr-3 pl-2.5"
                :class="o.ready.length ? 'border-ok' : 'border-line'"
            >
                <span
                    class="flex h-14 w-16 flex-col items-center justify-center rounded-sm"
                    :class="
                        o.bill
                            ? 'bg-accent text-accent-ink'
                            : 'bg-brand text-brand-ink'
                    "
                >
                    <span
                        class="font-mono text-[22px] leading-6 font-semibold"
                        >{{ o.table?.number }}</span
                    >
                </span>
                <span class="flex min-w-0 flex-col gap-1">
                    <span class="text-base font-bold" :class="o.tone">{{
                        o.head
                    }}</span>
                    <span class="truncate text-[13px] text-ink-2">
                        <template v-if="o.ready.length">{{
                            o.ready.map((i) => loc(i, 'name')).join(', ')
                        }}</template>
                        <template v-else>{{
                            o.waiter?.name ?? t('waiter.no_waiter')
                        }}</template>
                    </span>
                </span>
                <span class="flex flex-col items-end gap-1">
                    <span class="font-mono text-sm num">{{
                        money(o.total)
                    }}</span>
                    <span
                        class="font-mono text-xs"
                        :class="
                            isStale(o.opened_at)
                                ? 'font-semibold text-ochre-ink'
                                : 'text-ink-3'
                        "
                        >{{ openedAt(o) }}</span
                    >
                </span>
            </Link>

            <p
                v-if="!cards.length"
                class="rounded-lg border border-dashed border-line px-4 py-8 text-center text-sm text-ink-2"
            >
                {{ t('waiter.no_tables') }}
            </p>

            <div class="mt-2 flex flex-col gap-2 px-0.5">
                <span
                    class="font-mono text-[11px] tracking-[0.08em] text-ink-3 uppercase"
                    >{{ t('waiter.free_tables') }}</span
                >
                <div class="grid grid-cols-4 gap-2">
                    <button
                        v-for="tb in freeTables"
                        :key="tb.id"
                        type="button"
                        class="flex h-13 items-center justify-center rounded-md border-2 border-dashed border-free font-mono text-lg font-semibold active:translate-y-px"
                        :aria-label="`${t('waiter.open_table')} ${tb.number}`"
                        @click="openTable(tb)"
                    >
                        {{ tb.number }}
                    </button>
                </div>
            </div>
        </div>
    </WaiterLayout>
</template>
