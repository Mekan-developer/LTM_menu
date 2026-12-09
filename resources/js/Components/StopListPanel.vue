<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Btn from '@/Components/Btn.vue';
import Badge from '@/Components/Badge.vue';
import Field from '@/Components/Field.vue';
import TextInput from '@/Components/TextInput.vue';
import { useI18n } from '@/i18n';
import { date, dateTime, time } from '@/utils/format';

/**
 * Стоп-лист: что сейчас в стопе + поставить на стоп.
 * Страница «Стоп-лист» и боковая панель на экране кухни.
 * only — какие props перезагрузить после действия (в панели — только стоп-лист, не всю доску кухни).
 */
const props = defineProps({
    entries: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    modes: { type: Array, default: () => [] },
    only: { type: Array, default: null },
});

const { t, loc } = useI18n();
const search = ref('');

const form = useForm({ type: 'dish', id: null, mode: 'end_of_day', until: '' });

const visitOptions = () => ({
    preserveScroll: true,
    ...(props.only ? { only: [...props.only, 'flash'] } : {}),
});

// Поиск сразу по TM и RU: персонал часто набирает латиницей, а интерфейс на русском.
const LIMIT = 40;
const matches = (q, ...items) =>
    items.some((x) =>
        `${x?.name_tm ?? ''} ${x?.name_ru ?? ''}`.toLowerCase().includes(q),
    );

const rows = computed(() => {
    const q = search.value.trim().toLowerCase();
    const list = [];
    // Скрытые позиции не видны ни гостю, ни официанту — ставить их на стоп незачем.
    props.categories
        .filter((c) => c.is_active)
        .forEach((c) => {
            if (!q || matches(q, c))
                list.push({
                    type: 'category',
                    id: c.id,
                    name: loc(c, 'name'),
                    sub: t('stop.whole_category'),
                    stopped: c.stopped,
                });
            c.dishes
                .filter((d) => d.is_active && (!q || matches(q, d, c)))
                .forEach((d) =>
                    list.push({
                        type: 'dish',
                        id: d.id,
                        name: loc(d, 'name'),
                        sub: loc(c, 'name'),
                        stopped: d.stopped,
                        // Вся категория в стопе — блюдо и так недоступно.
                        viaCategory: c.stopped && !d.stopped,
                    }),
                );
        });
    return list;
});
const candidates = computed(() => rows.value.slice(0, LIMIT));
const hiddenCount = computed(() => rows.value.length - candidates.value.length);

const picked = computed(
    () =>
        rows.value.find((r) => r.id === form.id && r.type === form.type) ??
        null,
);

function pick(row) {
    form.type = row.type;
    form.id = row.id;
    form.clearErrors();
}

// «До времени»: время по Ашхабаду; если оно уже прошло сегодня — значит, завтра.
const TZ = 'Asia/Ashgabat';
const untilTime = ref('');
function ashgabatParts(ms = Date.now()) {
    const p = Object.fromEntries(
        new Intl.DateTimeFormat('en-CA', {
            timeZone: TZ,
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        })
            .formatToParts(new Date(ms))
            .map((x) => [x.type, x.value]),
    );
    return {
        day: `${p.year}-${p.month}-${p.day}`,
        time: `${p.hour}:${p.minute}`,
    };
}
const now = ref(ashgabatParts());
const untilTomorrow = computed(
    () => Boolean(untilTime.value) && untilTime.value <= now.value.time,
);
const untilValue = computed(() => {
    if (!untilTime.value) return '';
    const day = new Date(`${now.value.day}T00:00:00Z`);
    if (untilTomorrow.value) day.setUTCDate(day.getUTCDate() + 1);
    return `${day.toISOString().slice(0, 10)} ${untilTime.value}`;
});
const PRESETS = [1, 2, 3];
function preset(hours) {
    const step = 5 * 60 * 1000; // до ближайших 5 минут вверх
    const ms = Math.ceil((Date.now() + hours * 3600 * 1000) / step) * step;
    now.value = ashgabatParts();
    untilTime.value = ashgabatParts(ms).time;
}
function setMode(mode) {
    form.mode = mode;
    now.value = ashgabatParts();
    if (mode === 'until_time' && !untilTime.value) preset(2);
}

const canSubmit = computed(
    () =>
        Boolean(picked.value) &&
        !picked.value.viaCategory &&
        (form.mode !== 'until_time' || Boolean(untilTime.value)),
);

function submit() {
    now.value = ashgabatParts();
    form.transform((d) => ({
        ...d,
        until: d.mode === 'until_time' ? untilValue.value : null,
    })).post(route('stop-list.store'), {
        ...visitOptions(),
        onSuccess: () => {
            form.reset('id', 'until');
            untilTime.value = '';
            search.value = '';
        },
    });
}

const remove = (entry) =>
    router.delete(route('stop-list.destroy', entry.id), visitOptions());

// Стоп не на сегодня показываем с датой: «до 09.12 14:00», а не просто «до 14:00».
function untilLabel(e) {
    if (e.mode === 'manual') return t('stop.mode_manual');
    if (e.mode === 'end_of_day') return t('stop.mode_end_of_day');
    const sameDay = date(e.until) === date(new Date().toISOString());
    return t('stop.until_at', {
        time: sameDay
            ? time(e.until)
            : `${date(e.until).slice(0, 5)} ${time(e.until)}`,
    });
}
</script>

<template>
    <div class="flex flex-wrap gap-5">
        <section
            class="min-w-0 flex-[999_1_480px] overflow-hidden rounded-lg border border-line bg-surface"
        >
            <div
                class="flex items-center justify-between border-b border-line px-4 py-3"
            >
                <h2 class="text-lg font-semibold">
                    {{ t('stop.now') }}
                </h2>
                <Badge :tone="entries.length ? 'ochre' : 'muted'">{{
                    entries.length
                }}</Badge>
            </div>
            <div
                v-for="e in entries"
                :key="e.id"
                class="grid grid-cols-[1fr_auto] items-center gap-3 border-b border-line px-4 py-3 last:border-b-0"
            >
                <div class="flex min-w-0 flex-col gap-0.5">
                    <span class="font-medium"
                        >{{ loc(e, 'name') }}
                        <span
                            v-if="e.type === 'category'"
                            class="text-xs text-ink-3"
                            >· {{ t('stop.whole_category') }}</span
                        ></span
                    >
                    <span class="font-mono text-xs text-ink-2"
                        ><span class="font-semibold text-ochre-ink">{{
                            untilLabel(e)
                        }}</span>
                        · {{ e.author }} · {{ dateTime(e.changed_at) }}</span
                    >
                </div>
                <Btn
                    variant="secondary"
                    size="sm"
                    :aria-label="`${t('stop.remove')}: ${loc(e, 'name')}`"
                    @click="remove(e)"
                    >{{ t('stop.remove') }}</Btn
                >
            </div>
            <p
                v-if="!entries.length"
                class="px-4 py-8 text-center text-sm text-ink-3"
            >
                {{ t('stop.empty') }}
            </p>
        </section>

        <section
            class="flex min-w-0 flex-[1_1_340px] flex-col gap-4 rounded-lg border border-line bg-surface p-4"
        >
            <h2 class="text-lg font-semibold">{{ t('stop.add') }}</h2>
            <TextInput
                v-model="search"
                :placeholder="t('stop.search')"
                :aria-label="t('stop.search')"
                type="search"
                icon="search"
            />
            <div
                class="flex max-h-80 flex-col overflow-y-auto rounded-md border border-line"
            >
                <button
                    v-for="row in candidates"
                    :key="row.type + row.id"
                    type="button"
                    class="flex items-center justify-between gap-2 border-b border-line px-3 py-2 text-left text-sm last:border-b-0 disabled:cursor-not-allowed disabled:opacity-60"
                    :class="
                        form.id === row.id && form.type === row.type
                            ? 'bg-brand-soft'
                            : 'hover:bg-surface-2'
                    "
                    :aria-pressed="form.id === row.id && form.type === row.type"
                    :disabled="row.viaCategory"
                    @click="pick(row)"
                >
                    <span class="flex min-w-0 flex-col"
                        ><span
                            class="font-medium"
                            :class="
                                row.type === 'category'
                                    ? 'uppercase tracking-wide text-xs'
                                    : ''
                            "
                            >{{ row.name }}</span
                        ><span class="text-xs text-ink-3">{{
                            row.viaCategory
                                ? t('stop.category_stopped')
                                : row.sub
                        }}</span></span
                    >
                    <Badge v-if="row.stopped" tone="ochre">{{
                        t('stop.in_stop')
                    }}</Badge>
                </button>
                <p
                    v-if="!candidates.length"
                    class="px-3 py-6 text-center text-sm text-ink-3"
                >
                    {{ t('menu.nothing_found') }}
                </p>
                <p
                    v-if="hiddenCount > 0"
                    class="px-3 py-2 text-center text-xs text-ink-3"
                >
                    {{ t('stop.more_found', { n: hiddenCount }) }}
                </p>
            </div>
            <Field
                :label="t('stop.how_long')"
                :error="form.errors.mode || form.errors.id"
            >
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-for="m in modes"
                        :key="m"
                        type="button"
                        class="h-11 rounded-md border px-2 text-[13px] leading-4"
                        :class="
                            form.mode === m
                                ? 'border-2 border-brand bg-brand-soft font-semibold'
                                : 'border-line hover:bg-surface-2'
                        "
                        :aria-pressed="form.mode === m"
                        @click="setMode(m)"
                    >
                        {{ t(`stop.mode_${m}`) }}
                    </button>
                </div>
            </Field>
            <Field
                v-if="form.mode === 'until_time'"
                :label="t('stop.until_time')"
                for="s-until"
                :error="form.errors.until"
                :hint="
                    untilTime
                        ? t(
                              untilTomorrow
                                  ? 'stop.until_tomorrow'
                                  : 'stop.until_today',
                              {
                                  time: untilTime,
                              },
                          )
                        : null
                "
            >
                <div class="flex flex-wrap items-center gap-2">
                    <TextInput
                        id="s-until"
                        v-model="untilTime"
                        type="time"
                        class="w-32"
                        mono
                    />
                    <button
                        v-for="h in PRESETS"
                        :key="h"
                        type="button"
                        class="h-9 rounded-md border border-line px-3 text-sm hover:bg-surface-2"
                        @click="preset(h)"
                    >
                        {{ t('stop.plus_hours', { n: h }) }}
                    </button>
                </div>
            </Field>
            <Btn
                :disabled="!canSubmit"
                :loading="form.processing"
                size="lg"
                @click="submit"
                >{{
                    picked?.stopped ? t('stop.change_term') : t('stop.put')
                }}</Btn
            >
        </section>
    </div>
</template>
