<script setup>
import { computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Badge from '@/Components/Badge.vue';
import { useI18n } from '@/i18n';
import { date, time } from '@/utils/format';

const props = defineProps({
    upcoming: { type: Array, default: () => [] },
    past: { type: Array, default: () => [] },
    month: { type: Object, default: null },
    recent: { type: Array, default: () => [] },
    onShift: { type: Boolean, default: false },
});

const { t } = useI18n();
const hm = (min) =>
    `${Math.floor(min / 60)}:${String(min % 60).padStart(2, '0')}`;

// День недели по времени Ашхабада и на языке интерфейса (в браузерах нет туркменской локали).
const TZ = 'Asia/Ashgabat';
const ymd = (iso) =>
    new Date(iso).toLocaleDateString('sv-SE', { timeZone: TZ });
const weekday = (iso) => {
    const dow = new Date(`${ymd(iso)}T12:00:00Z`).getUTCDay(); // 0 — воскресенье
    return t('dash.weekdays')[(dow + 6) % 7];
};
// «Сегодня» и «Завтра» вместо даты, чтобы ближайшая смена бросалась в глаза.
const dayWord = (iso) => {
    const day = ymd(iso);
    const now = Date.now();
    if (day === ymd(now)) return t('shifts.today');
    if (day === ymd(now + 86400000)) return t('shifts.tomorrow');
    return null;
};

// Итог прошедшей смены одной строкой: отработала, опоздание, пропуск, нет ухода.
const outcome = (s) => {
    if (s.ongoing && !s.forgotten)
        return { tone: 'text-ok', text: t('shifts.working') };
    if (s.missed) return { tone: 'text-danger', text: t('shifts.missed') };
    if (s.forgotten)
        return { tone: 'text-danger', text: t('shifts.no_clock_out') };
    const notes = [];
    if (s.late) notes.push(t('shifts.late_n', { n: s.late }));
    if (s.early) notes.push(t('shifts.early_n', { n: s.early }));
    return notes.length
        ? { tone: 'text-ochre-ink', text: notes.join(', ') }
        : { tone: 'text-ink-3', text: hm(s.minutes ?? 0) };
};
const problems = computed(() => ({
    missed: props.month?.missed ?? 0,
    forgotten: props.month?.forgotten ?? 0,
}));
</script>

<template>
    <AdminLayout :title="t('nav.my_shifts')">
        <div class="mx-auto flex max-w-3xl flex-col gap-5">
            <div class="flex flex-wrap items-center gap-3">
                <h1
                    class="text-[32px] leading-[38px] font-semibold tracking-tight"
                >
                    {{ t('nav.my_shifts') }}
                </h1>
                <Badge v-if="onShift" tone="ok">{{
                    t('shifts.on_shift')
                }}</Badge>
            </div>
            <p class="text-sm text-ink-2">{{ t('shifts.mine_hint') }}</p>

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div
                    v-for="k in [
                        { key: 'count', value: month?.shifts ?? 0 },
                        {
                            key: 'planned_h',
                            value: hm(month?.planned_minutes ?? 0),
                        },
                        {
                            key: 'worked_h',
                            value: hm(month?.worked_minutes ?? 0),
                        },
                        { key: 'late', value: month?.late ?? 0 },
                    ]"
                    :key="k.key"
                    class="flex flex-col gap-1 rounded-lg border border-line bg-surface p-4"
                >
                    <span class="text-[13px] text-ink-2">{{
                        t(`shifts.${k.key}`)
                    }}</span>
                    <span
                        class="font-mono text-[24px] leading-8 font-semibold"
                        >{{ k.value }}</span
                    >
                </div>
            </div>
            <p class="-mt-3 text-xs text-ink-3">{{ t('shifts.this_month') }}</p>

            <div
                v-if="problems.missed || problems.forgotten"
                role="status"
                class="flex flex-col gap-1 rounded-md bg-ochre-soft px-4 py-2.5 text-sm text-ochre-ink"
            >
                <span v-if="problems.missed">{{
                    t('shifts.mine_missed', { n: problems.missed })
                }}</span>
                <span v-if="problems.forgotten">{{
                    t('shifts.mine_forgotten', { n: problems.forgotten })
                }}</span>
            </div>

            <section
                class="overflow-hidden rounded-lg border border-line bg-surface"
            >
                <h2
                    class="border-b border-line px-4 py-3 text-base font-semibold"
                >
                    {{ t('shifts.upcoming') }}
                </h2>
                <div
                    v-for="s in upcoming"
                    :key="s.id"
                    class="flex items-center justify-between gap-3 border-t border-line px-4 py-2.5 first:border-t-0"
                >
                    <span
                        ><span class="text-ink-2">{{
                            weekday(s.starts_at)
                        }}</span>
                        {{ date(s.starts_at) }}
                        <span
                            v-if="dayWord(s.starts_at)"
                            class="ml-1 rounded-sm bg-brand-soft px-1.5 py-0.5 text-xs font-semibold"
                            >{{ dayWord(s.starts_at) }}</span
                        ></span
                    >
                    <span class="font-mono font-semibold"
                        >{{ time(s.starts_at) }}–{{ time(s.ends_at) }}</span
                    >
                </div>
                <p
                    v-if="!upcoming.length"
                    class="px-4 py-8 text-center text-sm text-ink-3"
                >
                    {{ t('shifts.no_upcoming') }}
                </p>
            </section>

            <section
                class="overflow-hidden rounded-lg border border-line bg-surface"
            >
                <h2
                    class="border-b border-line px-4 py-3 text-base font-semibold"
                >
                    {{ t('shifts.past_month') }}
                </h2>
                <div
                    v-for="s in past"
                    :key="s.id"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-0.5 border-t border-line px-4 py-2.5 text-sm first:border-t-0"
                >
                    <span
                        ><span class="text-ink-2">{{
                            weekday(s.starts_at)
                        }}</span>
                        {{ date(s.starts_at) }}
                        <span class="ml-1 font-mono text-ink-3"
                            >{{ time(s.starts_at) }}–{{ time(s.ends_at) }}</span
                        ></span
                    >
                    <span class="font-medium" :class="outcome(s).tone">{{
                        outcome(s).text
                    }}</span>
                </div>
                <p
                    v-if="!past.length"
                    class="px-4 py-8 text-center text-sm text-ink-3"
                >
                    {{ t('shifts.no_past') }}
                </p>
            </section>

            <section
                class="overflow-hidden rounded-lg border border-line bg-surface"
            >
                <h2
                    class="border-b border-line px-4 py-3 text-base font-semibold"
                >
                    {{ t('shifts.recent_marks') }}
                </h2>
                <div
                    v-for="a in recent"
                    :key="a.id"
                    class="flex items-center justify-between gap-3 border-t border-line px-4 py-2.5 text-sm first:border-t-0"
                >
                    <span>{{ date(a.clock_in) }}</span>
                    <span class="font-mono"
                        >{{ time(a.clock_in) }}–{{
                            a.clock_out ? time(a.clock_out) : '…'
                        }}
                        <span v-if="a.forgotten" class="text-danger"
                            >· {{ t('shifts.no_clock_out') }}</span
                        >
                        <span v-else class="text-ink-3"
                            >· {{ hm(a.minutes) }}</span
                        ></span
                    >
                </div>
                <p
                    v-if="!recent.length"
                    class="px-4 py-8 text-center text-sm text-ink-3"
                >
                    {{ t('shifts.no_marks') }}
                </p>
            </section>
        </div>
    </AdminLayout>
</template>
