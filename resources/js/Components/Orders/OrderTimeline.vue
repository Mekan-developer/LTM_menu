<script setup>
import { computed } from 'vue';
import { useI18n } from '@/i18n';
import { dateTime, money } from '@/utils/format';

/* Хронология заказа: что произошло, когда и кто это сделал. */
const props = defineProps({
    // Карточка заказа с экрана «Заказы».
    order: { type: Object, required: true },
});

const { t, loc } = useI18n();

const items = (list) =>
    (list ?? []).map((i) => `${i.qty}× ${loc(i, 'name')}`).join(', ');
const quoted = (text) => (text ? `«${text}»` : null);

const describe = {
    opened: (p) => [
        p.table && `${t('tables.table')} ${p.table}`,
        items(p.items),
    ],
    items_ordered: (p) => [
        items(p.items),
        quoted(p.comment),
        p.sent && t('history.sent_at_once'),
    ],
    items_sent: (p) => [items(p.items)],
    qr_confirmed: (p) => [items(p.items)],
    qr_rejected: (p) => [items(p.items)],
    guest_changed: (p) => [
        (p.changes ?? [])
            .filter((c) => c.from !== c.qty)
            .map(
                (c) =>
                    `${loc(c, 'name')}: ${c.from} → ${c.qty || t('history.removed')}`,
            )
            .join(', '),
        quoted(p.comment),
        p.cancelled && t('history.order_cancelled'),
    ],
    item_removed: (p) => [items(p.items), p.reason],
    item_ready: (p) => [items(p.items)],
    served: (p) => [items(p.items)],
    waiter_called: (p) => [t(`waiter.call_${p.call}`), quoted(p.comment)],
    call_done: (p) => [t(`waiter.call_${p.call}`)],
    transferred: (p) => [`${p.from ?? '—'} → ${p.to}`],
    moved: (p) => [`${t('tables.table')} ${p.from ?? '—'} → ${p.to}`],
    delivery_status: (p) => [t(`delivery.status_${p.status}`)],
    courier_assigned: (p) => [p.courier ?? t('history.removed')],
    fee_changed: (p) => [`${money(p.old)} → ${money(p.new)}`],
    cancelled: (p) => [p.reason],
    paid: (p) => [
        t(`pay.${p.method}`),
        money(p.total ?? 0, true),
        p.bonus && `${t('history.bonus')} ${money(p.bonus)}`,
        p.discount && `${t('orders.discount')} ${p.discount}%`,
    ],
    payment_cancelled: (p) => [money(p.total, true), p.reason],
    reopened: (p) => [
        p.reason,
        `${t('history.was')}: ${t(`orders.status_${p.status}`)}`,
    ],
    deleted: (p) => [
        p.reason,
        `${t('history.was')}: ${t(`orders.status_${p.status}`)}`,
    ],
};

const eventRows = computed(() =>
    props.order.events.map((e) => ({
        key: `e${e.id}`,
        at: e.created_at,
        title: t(`history.${e.type}`),
        details: (describe[e.type]?.(e.payload ?? {}) ?? [])
            .filter(Boolean)
            .join(' · '),
        who: e.user ?? t(e.by_guest ? 'history.guest' : 'history.system'),
    })),
);

const logRow = (l) => ({
    key: `l${l.id}`,
    at: l.created_at,
    title: t(`log.${l.action}`),
    who: l.user,
});

/*
 * Заказы, открытые до появления истории, собираются из отметок времени и журнала —
 * до первой записи истории, чтобы одно и то же не показывалось дважды.
 */
const rows = computed(() => {
    const events = eventRows.value;

    if (props.order.events.some((e) => e.type === 'opened')) {
        const extra = props.order.logs
            .filter((l) => l.action === 'payment_method_changed')
            .map(logRow);

        return [...events, ...extra].sort(
            (a, b) => Date.parse(a.at) - Date.parse(b.at),
        );
    }

    const delivery = props.order.delivery ?? {};
    const stamps = [
        ['opened', props.order.opened_at],
        ...[
            'accepted_at',
            'cooking_at',
            'ready_at',
            'picked_at',
            'finished_at',
            'cancelled_at',
        ].map((k) => [k, delivery[k]]),
        ['bill', props.order.bill_requested_at],
        ['paid', props.order.paid_at],
    ]
        .filter(([, at]) => at)
        .map(([key, at]) => ({ key, at, title: t(`orders.t_${key}`) }));
    const first = events.length ? Date.parse(events[0].at) : Infinity;
    const legacy = [...stamps, ...props.order.logs.map(logRow)]
        .filter((row) => Date.parse(row.at) < first)
        .sort((a, b) => Date.parse(a.at) - Date.parse(b.at));

    return [...legacy, ...events];
});
</script>

<template>
    <section class="flex flex-col gap-2">
        <h3 class="text-xs font-semibold text-ink-2 uppercase">
            {{ t('orders.timeline') }}
        </h3>
        <ol class="flex flex-col">
            <li
                v-for="(row, i) in rows"
                :key="row.key"
                class="relative flex gap-3 pb-3 last:pb-0"
            >
                <span
                    v-if="i < rows.length - 1"
                    class="absolute top-3 bottom-0 left-[3px] w-px bg-line"
                    aria-hidden="true"
                />
                <span
                    class="mt-1.5 size-[7px] shrink-0 rounded-full bg-ink-3"
                    aria-hidden="true"
                />
                <span class="flex min-w-0 flex-col gap-0.5">
                    <span class="font-medium">{{ row.title }}</span>
                    <span v-if="row.details" class="text-ink-2">{{
                        row.details
                    }}</span>
                    <span class="font-mono text-xs text-ink-3"
                        >{{ dateTime(row.at)
                        }}<template v-if="row.who">
                            · {{ row.who }}</template
                        ></span
                    >
                </span>
            </li>
        </ol>
    </section>
</template>
