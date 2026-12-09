<script setup>
import { computed } from 'vue';
import { Link, usePage, usePoll } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import LineChart from '@/Components/Charts/LineChart.vue';
import { axisMoney } from '@/Components/Charts/chart';
import { STALE_HOURS } from '@/Components/Hall/hall.js';
import { useI18n } from '@/i18n';
import { date, money } from '@/utils/format';

const props = defineProps({
    today: { type: Object, required: true },
    series: { type: Array, default: () => [] },
    top_dishes: { type: Array, default: () => [] },
});

const { t, loc } = useI18n();
const page = usePage();
const can = (perm) => page.props.auth.user?.permissions?.includes(perm);

// Дашборд держат открытым весь день: цифры обновляются сами.
usePoll(30000);

const delta = computed(() => {
    const prev = props.today.revenue_last_week;
    if (!prev) return null;
    return ((props.today.revenue - prev) / prev) * 100;
});

// Карточка ведёт туда, где видно подробности, — если на тот раздел есть право.
const kpis = computed(() => [
    {
        key: 'revenue',
        label: t('dash.revenue'),
        value: money(props.today.revenue),
        unit: 'TMT',
        href: route('reports.index'),
    },
    {
        key: 'bills',
        label: t('dash.bills'),
        value: String(props.today.bills),
        href: can('orders') ? route('orders.index') : null,
    },
    {
        key: 'avg',
        label: t('dash.avg_check'),
        value: money(props.today.avg_check),
        unit: 'TMT',
    },
    {
        key: 'tables',
        label: t('dash.tables'),
        value: String(props.today.open_tables),
        unit: `/ ${props.today.tables}`,
        bar: props.today.tables
            ? Math.min(1, props.today.open_tables / props.today.tables)
            : 0,
        href: route('hall.index'),
    },
    // Брони на сегодня (ТЗ 2.10)
    {
        key: 'bookings',
        label: t('dash.bookings'),
        value: String(props.today.bookings ?? 0),
        href: can('bookings') ? route('bookings.index') : null,
    },
]);

// Забытые открытыми заказы: стол «занят», хотя гостей давно нет.
const stale = computed(() => props.today.stale_tables ?? { count: 0 });
const staleHref = computed(() =>
    route('orders.index', {
        status: 'active',
        from: stale.value.since,
        to: props.series.at(-1)?.date,
    }),
);

// Тот же график, что в «Отчётах»: шкала, подсказка с суммой и днём прошлой недели.
const addDays = (iso, n) => {
    const d = new Date(`${iso}T00:00:00`);
    d.setDate(d.getDate() + n);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};
const points = computed(() =>
    props.series.map((d) => ({
        date: d.date,
        value: d.revenue,
        prev: d.previous,
        prevDate: addDays(d.date, -7),
    })),
);
const moneyFull = (v) => money(v, true);
const weekTotal = computed(() =>
    props.series.reduce((sum, d) => sum + d.revenue, 0),
);
</script>

<template>
    <AdminLayout :title="t('nav.dashboard')">
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h1
                    class="text-[32px] leading-[38px] font-semibold tracking-tight"
                >
                    {{ t('dash.today') }}
                </h1>
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span
                        v-if="delta !== null"
                        class="font-mono text-sm"
                        :class="delta >= 0 ? 'text-ok' : 'text-danger'"
                    >
                        {{ delta >= 0 ? '▲' : '▼' }}
                        {{ Math.abs(delta).toFixed(1).replace('.', ',') }} %
                        {{ t('dash.vs_last_week') }}
                    </span>
                    <span class="flex items-center gap-1.5 text-xs text-ink-3"
                        ><span class="size-2 rounded-full bg-ok" />{{
                            t('orders.live')
                        }}</span
                    >
                </div>
            </div>

            <div
                class="grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line lg:grid-cols-5"
            >
                <component
                    :is="k.href ? Link : 'div'"
                    v-for="k in kpis"
                    :key="k.key"
                    :href="k.href ?? undefined"
                    class="flex flex-col gap-2 bg-surface px-[18px] py-4 last:col-span-2 lg:last:col-span-1"
                    :class="
                        k.href &&
                        'transition-colors duration-[120ms] hover:bg-surface-2'
                    "
                >
                    <span class="text-[13px] text-ink-2">{{ k.label }}</span>
                    <span
                        class="font-mono text-[28px] leading-8 font-medium num"
                        >{{ k.value
                        }}<span v-if="k.unit" class="ml-1 text-sm text-ink-3">{{
                            k.unit
                        }}</span></span
                    >
                    <div
                        v-if="k.bar !== undefined"
                        class="h-1.5 overflow-hidden rounded-[1px] bg-surface-2"
                    >
                        <div
                            class="h-1.5 bg-brand"
                            :style="{ width: `${Math.round(k.bar * 100)}%` }"
                        />
                    </div>
                </component>
            </div>

            <div
                v-if="stale.count"
                role="status"
                class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md bg-ochre-soft px-4 py-2.5 text-sm text-ochre-ink"
            >
                <span>{{
                    t('dash.stale_tables', {
                        n: stale.count,
                        h: STALE_HOURS,
                        date: date(stale.since),
                    })
                }}</span>
                <Link
                    v-if="can('orders')"
                    :href="staleHref"
                    class="font-semibold underline underline-offset-2"
                    >{{ t('orders.older_active_show') }}</Link
                >
            </div>

            <div class="flex flex-wrap gap-5">
                <section
                    class="min-w-0 flex-[999_1_520px] rounded-lg border border-line bg-surface p-5"
                >
                    <div
                        class="mb-3 flex flex-wrap items-baseline justify-between gap-2"
                    >
                        <h2 class="text-lg font-semibold">
                            {{ t('dash.revenue_7') }}
                        </h2>
                        <span class="font-mono text-sm num"
                            >{{ money(weekTotal) }}
                            <span class="text-ink-3">TMT</span></span
                        >
                    </div>
                    <LineChart
                        :points="points"
                        :format="moneyFull"
                        :axis-format="axisMoney"
                        :label="t('dash.this_week')"
                        :prev-label="t('dash.last_week')"
                    />
                    <div
                        class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 border-t border-line pt-4 text-sm sm:grid-cols-2"
                    >
                        <div class="flex justify-between gap-2">
                            <span class="text-ink-2">{{
                                t('dash.cash_today')
                            }}</span
                            ><span class="font-mono num">{{
                                money(today.cash)
                            }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-ink-2">{{
                                t('dash.card_today')
                            }}</span
                            ><span class="font-mono num">{{
                                money(today.card)
                            }}</span>
                        </div>
                    </div>
                </section>

                <aside
                    class="min-w-0 flex-[1_1_300px] rounded-lg border border-line bg-surface"
                >
                    <h2
                        class="border-b border-line px-5 py-4 text-lg font-semibold"
                    >
                        {{ t('dash.top_dishes') }}
                    </h2>
                    <ol>
                        <li
                            v-for="(d, i) in top_dishes"
                            :key="i"
                            class="grid grid-cols-[24px_1fr_auto] items-center gap-3 border-b border-line px-5 py-3 last:border-b-0"
                        >
                            <span class="font-mono text-xs text-ink-3">{{
                                i + 1
                            }}</span>
                            <span class="text-sm font-medium">{{
                                loc(d, 'name')
                            }}</span>
                            <span class="text-right font-mono text-sm num"
                                >{{ d.qty }}×<span class="ml-2 text-ink-3">{{
                                    money(d.amount)
                                }}</span></span
                            >
                        </li>
                        <li
                            v-if="!top_dishes.length"
                            class="px-5 py-6 text-sm text-ink-3"
                        >
                            {{ t('dash.no_sales') }}
                        </li>
                    </ol>
                </aside>
            </div>
        </div>
    </AdminLayout>
</template>
