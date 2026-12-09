<script setup>
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Badge from '@/Components/Badge.vue';
import Select from '@/Components/Select.vue';
import TextInput from '@/Components/TextInput.vue';
import { useI18n } from '@/i18n';
import { date, dateTime, money } from '@/utils/format';

const props = defineProps({
    logs: { type: Array, default: () => [] },
    next: { type: String, default: null },
    prev: { type: String, default: null },
    filters: { type: Object, required: true },
    authors: { type: Array, default: () => [] },
    canOrders: { type: Boolean, default: false },
});

const { t } = useI18n();

// Действия по разделам — так в списке фильтра проще найти нужное.
const groups = {
    orders: [
        'item_removed',
        'qr_rejected',
        'order_cancelled',
        'order_deleted',
        'order_restored',
        'order_reopened',
        'order_purged',
        'table_transferred',
        'table_moved',
    ],
    money: [
        'discount_applied',
        'payment_cancelled',
        'bonus_spent',
        'payment_method_changed',
        'courier_cash_received',
        'delivery_fee_changed',
    ],
    menu: ['price_changed', 'sale_changed', 'stop_added', 'stop_removed'],
    stock: [
        'product_price_changed',
        'recipe_changed',
        'stock_receipt',
        'stock_write_off',
        'stock_inventory',
    ],
    team: [
        'attendance_corrected',
        'role_permissions_changed',
        'settings_changed',
    ],
    other: ['hall_layout_saved', 'booking_cancelled', 'guests_exported'],
};
const dangerous = [
    'payment_cancelled',
    'item_removed',
    'order_cancelled',
    'order_deleted',
    'order_purged',
];

// Все фильтры — в адресе: журнал можно обновить или переслать ссылкой.
const from = ref(props.filters.from ?? '');
const to = ref(props.filters.to ?? '');
watch(
    () => props.filters,
    (f) => {
        from.value = f.from ?? '';
        to.value = f.to ?? '';
    },
);
function apply(change = {}) {
    const params = {
        action: props.filters.action,
        user: props.filters.user,
        from: from.value,
        to: to.value,
        ...change,
    };
    router.get(
        route('logs.index'),
        Object.fromEntries(
            Object.entries(params).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
const filtered = () =>
    ['action', 'user', 'from', 'to'].some((k) => props.filters[k]);
function reset() {
    from.value = '';
    to.value = '';
    router.get(route('logs.index'), {}, { preserveState: true });
}

// Акция в журнале: «45,00 (01.12–07.12)» или «—», если её сняли.
function saleText(sale) {
    if (!sale?.price) return '—';
    const period = [sale.from, sale.until].some(Boolean)
        ? ` (${sale.from ? date(sale.from) : '…'}–${sale.until ? date(sale.until) : '…'})`
        : '';
    return `${money(sale.price)}${period}`;
}

const qty = (n) => String(n).replace('.', ',');

// Состав блюда: что добавили, убрали и у чего изменилось количество.
function recipeDiff(oldMap = {}, newMap = {}) {
    const names = new Set([...Object.keys(oldMap), ...Object.keys(newMap)]);
    return [...names]
        .filter((n) => oldMap[n] !== newMap[n])
        .map((n) => {
            if (!(n in oldMap)) return `+ ${n} ${qty(newMap[n])}`;
            if (!(n in newMap)) return `− ${n}`;
            return `${n}: ${qty(oldMap[n])} → ${qty(newMap[n])}`;
        })
        .join(', ');
}

// Ключ настройки → подпись поля на странице «Настройки».
const settingLabels = {
    restaurant_name: 'restaurant_name',
    restaurant_phone: 'restaurant_phone',
    qr_confirmation: 'qr_confirmation',
    discount_limit_k: 'discount_k',
    kitchen_warn_minutes: 'kitchen_warn',
    kitchen_late_minutes: 'kitchen_late',
    booking_minutes: 'booking_minutes',
    booking_reserve_before: 'booking_reserve_before',
    online_booking: 'online_booking',
    delivery_fee: 'delivery_fee',
    delivery_open_from: 'delivery_from',
    online_delivery: 'online_delivery',
    bonus_enabled: 'bonus_enabled',
    bonus_accrual_percent: 'bonus_accrual',
    bonus_max_spend_percent: 'bonus_max_spend',
    shift_clock_required: 'shift_clock_required',
    shift_grace_minutes: 'shift_grace',
    reviews_enabled: 'reviews_enabled',
    shared_idle_seconds: 'idle',
};
function settingLabel(key) {
    if (key === 'delivery_open_until') {
        return `${t('settings.delivery_from')} … ${t('settings.delivery_until')}`;
    }
    return settingLabels[key] ? t(`settings.${settingLabels[key]}`) : key;
}
function settingValue(key, value) {
    if (typeof value === 'boolean') {
        return t(value ? 'settings.on' : 'settings.off');
    }
    if (key === 'delivery_fee') return money(value);
    return value === '' || value === null ? '—' : String(value);
}

// Номер заказа показывается отдельной ссылкой, здесь — только суть.
function details(log) {
    const p = log.payload ?? {};
    const join = (...parts) => parts.filter(Boolean).join(' · ');
    // Название блюда или зала уже стоит перед подробностями — не повторяем.
    const own = (name) => (log.subject ? '' : name);
    const named = (name, rest) => (own(name) ? `${name}: ${rest}` : rest);
    switch (log.action) {
        case 'item_removed':
            return join(`${p.name} ×${p.qty}`, p.reason);
        case 'qr_rejected':
            return t('log.items_n', { n: p.items });
        case 'discount_applied':
            return `${p.percent} % · ${money(p.amount, true)}`;
        case 'payment_cancelled':
            return join(money(p.total, true), p.reason);
        case 'order_cancelled':
            return join(p.total ? money(p.total, true) : null, p.reason);
        case 'price_changed':
            return named(p.name, `${money(p.old)} → ${money(p.new)}`);
        case 'product_price_changed':
            return `${p.name}: ${money(p.old)} → ${money(p.new)} / ${t(`costing.unit_${p.unit}`)}`;
        case 'recipe_changed':
            return join(own(p.name), recipeDiff(p.old, p.new));
        case 'stock_receipt':
            return join(money(p.total, true), p.note);
        case 'stock_write_off':
            return join(
                t(`stock.reason_${p.reason}`),
                money(-p.total, true),
                p.note,
            );
        case 'attendance_corrected':
            return join(p.name, p.reason);
        case 'bonus_spent':
            return `${p.guest} · ${money(p.amount, true)}`;
        case 'stock_inventory':
            return `${t('stock.shortage')} ${money(p.shortage, true)} · ${t('stock.surplus')} ${money(p.surplus, true)}`;
        case 'sale_changed':
            return named(p.name, `${saleText(p.old)} → ${saleText(p.new)}`);
        case 'order_deleted':
        case 'order_reopened':
        case 'order_restored':
        case 'order_purged':
            return join(
                money(p.total ?? 0, true),
                p.reason,
                p.deleted_by && `${t('log.deleted_by')}: ${p.deleted_by}`,
                p.auto && t('log.auto_purge'),
            );
        case 'role_permissions_changed': {
            const names = (keys) => keys.map((k) => t(`perm.${k}`)).join(', ');
            return join(
                p.role,
                p.added?.length && `+ ${names(p.added)}`,
                p.removed?.length && `− ${names(p.removed)}`,
            );
        }
        case 'settings_changed':
            return Object.entries(p.changes ?? {})
                .map(
                    ([key, [old, now]]) =>
                        `${settingLabel(key)}: ${settingValue(key, old)} → ${settingValue(key, now)}`,
                )
                .join(' · ');
        case 'table_transferred':
            return `${p.from ?? '—'} → ${p.to ?? '—'}`;
        case 'table_moved':
            return `${t('tables.table')} ${p.from} → ${p.to}`;
        case 'hall_layout_saved':
            return join(
                own(p.hall),
                t('log.tables_n', { n: p.tables }),
                t('log.elements_n', { n: p.elements }),
            );
        case 'booking_cancelled':
            return join(p.guest, p.at, p.reason);
        case 'guests_exported':
            return t('log.guests_n', { n: p.count });
        case 'delivery_fee_changed':
            return `${money(p.old)} → ${money(p.new)}`;
        case 'payment_method_changed':
            return join(
                `${t(`pay.${p.planned}`)} → ${t(`pay.${p.actual}`)}`,
                p.cash && `${t('pay.cash')} ${money(p.cash, true)}`,
                p.card && `${t('pay.card')} ${money(p.card, true)}`,
            );
        case 'courier_cash_received':
            return join(
                money(p.amount, true),
                t('log.orders_n', { n: p.orders }),
            );
        case 'stop_added':
            return p.mode === 'until_time' && p.until
                ? t('stop.until_at', { time: dateTime(p.until) })
                : t(`stop.mode_${p.mode}`);
        default:
            return '';
    }
}
</script>

<template>
    <AdminLayout :title="t('nav.logs')">
        <div class="flex flex-col gap-5">
            <h1 class="text-[32px] leading-[38px] font-semibold tracking-tight">
                {{ t('nav.logs') }}
            </h1>

            <div class="flex flex-wrap items-center gap-2">
                <div class="w-full sm:w-64">
                    <Select
                        :model-value="filters.action ?? ''"
                        :aria-label="t('log.what')"
                        @update:model-value="apply({ action: $event || null })"
                    >
                        <option value="">{{ t('log.all_actions') }}</option>
                        <optgroup
                            v-for="(list, group) in groups"
                            :key="group"
                            :label="t(`log.group_${group}`)"
                        >
                            <option v-for="a in list" :key="a" :value="a">
                                {{ t(`log.${a}`) }}
                            </option>
                        </optgroup>
                    </Select>
                </div>
                <div class="w-full sm:w-52">
                    <Select
                        :model-value="filters.user ?? ''"
                        :aria-label="t('log.who')"
                        @update:model-value="apply({ user: $event || null })"
                    >
                        <option value="">{{ t('log.all_users') }}</option>
                        <option v-for="u in authors" :key="u.id" :value="u.id">
                            {{ u.name }}
                        </option>
                    </Select>
                </div>
                <label class="flex items-center gap-1.5 text-[13px] text-ink-2"
                    >{{ t('reports.from')
                    }}<span class="block w-36"
                        ><TextInput
                            v-model="from"
                            type="date"
                            mono
                            @change="apply()" /></span
                ></label>
                <label class="flex items-center gap-1.5 text-[13px] text-ink-2"
                    >{{ t('reports.to')
                    }}<span class="block w-36"
                        ><TextInput
                            v-model="to"
                            type="date"
                            mono
                            @change="apply()" /></span
                ></label>
                <button
                    v-if="filtered()"
                    type="button"
                    class="h-9 rounded-md px-3 text-sm text-ink-2 underline underline-offset-2 hover:text-ink"
                    @click="reset"
                >
                    {{ t('log.reset') }}
                </button>
            </div>

            <div
                class="overflow-x-auto rounded-lg border border-line bg-surface"
            >
                <!-- На телефоне строка — карточка: время и автор, действие, подробности на всю ширину -->
                <table class="w-full text-sm sm:min-w-[720px]">
                    <thead
                        class="hidden bg-surface-2 text-left text-xs font-medium text-ink-2 sm:table-header-group"
                    >
                        <tr>
                            <th class="px-4 py-2.5">{{ t('log.when') }}</th>
                            <th class="px-4 py-2.5">{{ t('log.who') }}</th>
                            <th class="px-4 py-2.5">{{ t('log.what') }}</th>
                            <th class="px-4 py-2.5">{{ t('log.details') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="log in logs"
                            :key="log.id"
                            class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-line px-4 py-3 align-top first:border-t-0 sm:table-row sm:p-0 sm:first:border-t"
                        >
                            <td
                                class="font-mono text-xs whitespace-nowrap text-ink-2 sm:table-cell sm:px-4 sm:py-3"
                            >
                                {{ dateTime(log.created_at) }}
                            </td>
                            <td
                                class="whitespace-nowrap sm:table-cell sm:px-4 sm:py-3"
                            >
                                {{ log.user ?? t('log.system') }}
                            </td>
                            <td class="sm:table-cell sm:px-4 sm:py-3">
                                <Badge
                                    :tone="
                                        dangerous.includes(log.action)
                                            ? 'danger'
                                            : 'neutral'
                                    "
                                    >{{ t(`log.${log.action}`) }}</Badge
                                >
                            </td>
                            <td
                                class="basis-full text-ink-2 sm:table-cell sm:px-4 sm:py-3"
                            >
                                <Link
                                    v-if="log.order_id && canOrders"
                                    :href="
                                        route('orders.index', {
                                            show: log.order_id,
                                        })
                                    "
                                    class="mr-1.5 font-mono text-ink underline underline-offset-2 hover:text-brand"
                                    >№{{ log.order_id }}</Link
                                ><span
                                    v-else-if="log.order_id"
                                    class="mr-1.5 font-mono text-ink"
                                    >№{{ log.order_id }}</span
                                ><span
                                    v-if="log.subject"
                                    class="mr-1.5 font-medium text-ink"
                                    >{{ log.subject }}</span
                                ><span
                                    v-else-if="
                                        ['stop_added', 'stop_removed'].includes(
                                            log.action,
                                        )
                                    "
                                    class="mr-1.5 text-ink-3"
                                    >{{ t('log.deleted_subject') }}</span
                                >{{ details(log) }}
                            </td>
                        </tr>
                        <tr v-if="!logs.length">
                            <td
                                colspan="4"
                                class="px-4 py-8 text-center text-ink-3"
                            >
                                {{
                                    filtered()
                                        ? t('log.empty_filtered')
                                        : t('log.empty')
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="prev || next" class="flex justify-end gap-2">
                <Link
                    v-if="prev"
                    :href="prev"
                    class="inline-flex h-9 items-center rounded-md border border-line px-3 text-sm hover:bg-surface-2"
                    >← {{ t('log.newer') }}</Link
                >
                <Link
                    v-if="next"
                    :href="next"
                    class="inline-flex h-9 items-center rounded-md border border-line px-3 text-sm hover:bg-surface-2"
                    >{{ t('log.older') }} →</Link
                >
            </div>
        </div>
    </AdminLayout>
</template>
