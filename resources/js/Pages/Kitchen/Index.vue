<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import FlashToast from '@/Components/FlashToast.vue';
import Drawer from '@/Components/Drawer.vue';
import StopListPanel from '@/Components/StopListPanel.vue';
import { useI18n } from '@/i18n';
import { elapsed, minutesSince, time } from '@/utils/format';
import { useNow } from '@/composables/useNow';
import { useRealtime } from '@/composables/useRealtime';
import { useSound } from '@/composables/useSound';

const props = defineProps({
    station: { type: String, required: true },
    board: { type: Object, required: true },
    thresholds: { type: Object, required: true },
    stopList: { type: Object, default: null }, // грузится при открытии панели
});

const { t, loc } = useI18n();
const page = usePage();
const now = useNow();
const sound = useSound();
const { blocked: soundBlocked } = sound;
onMounted(sound.check);
// Без выхода по бездействию: экран кухни висит на стене, его не трогают по многу минут,
// а после выхода новые заказы перестали бы появляться.

const canStop = computed(() =>
    page.props.auth.user?.permissions.includes('stop_list'),
);
// Блюдо отмечается сразу после «Готово», не дожидаясь сервера. Обратно в работу оно не возвращается.
const doneIds = ref(new Set());

// Карточка уходит с экрана, когда на ней готово всё.
const tickets = computed(() =>
    props.board.tickets
        .map((tk) => ({
            ...tk,
            items: tk.items.map((i) => ({
                ...i,
                done: i.done || doneIds.value.has(i.id),
            })),
        }))
        .filter((tk) => tk.items.some((i) => !i.done)),
);
const late = computed(
    () =>
        tickets.value.filter(
            (tk) =>
                minutesSince(tk.sent_at, now.value) >= props.thresholds.late,
        ).length,
);

// Возраст заказа = цвет шапки: до warn — нейтральная, до late — охра, дальше — красная.
function tone(ticket) {
    const m = minutesSince(ticket.sent_at, now.value);
    if (m >= props.thresholds.late) return 'bg-k-late text-white';
    if (m >= props.thresholds.warn) return 'bg-k-warn text-k-bg';
    return 'bg-k-line text-k-ink';
}

let knownKeys = new Set(props.board.tickets.map((tk) => tk.key));
const freshKeys = ref(new Set());
watch(
    () => props.board.tickets,
    (list) => {
        const added = list
            .filter((tk) => !knownKeys.has(tk.key))
            .map((tk) => tk.key);
        if (added.length) {
            sound.newOrder();
            freshKeys.value = new Set(added);
            setTimeout(() => {
                freshKeys.value = new Set();
            }, 1500);
        }
        knownKeys = new Set(list.map((tk) => tk.key));
    },
);

// Пропала связь — доска замирает и выглядит как «заказов нет». Показываем это в шапке.
const offline = ref(false);
const reload = () =>
    router.reload({
        only: ['board'],
        preserveScroll: true,
        onSuccess: () => {
            offline.value = false;
        },
        // false — ошибка обработана здесь, Inertia не бросает её дальше.
        onNetworkError: () => {
            offline.value = true;
            return false;
        },
    });
useRealtime(`kitchen.${props.station}`, 'kitchen.changed', reload, 10000);
const markOffline = () => {
    offline.value = true;
};
// Сеть вернулась — доска обновляется сразу, не дожидаясь опроса.
onMounted(() => {
    window.addEventListener('online', reload);
    window.addEventListener('offline', markOffline);
});
onUnmounted(() => {
    window.removeEventListener('online', reload);
    window.removeEventListener('offline', markOffline);
});

// Стоп-лист открывается панелью сбоку, экран кухни остаётся под ней.
const stopOpen = ref(false);
function openStopList() {
    stopOpen.value = true;
    router.reload({ only: ['stopList'], preserveScroll: true });
}

function ready(item) {
    doneIds.value = new Set(doneIds.value).add(item.id);
    const undo = () => {
        const ids = new Set(doneIds.value);
        ids.delete(item.id);
        doneIds.value = ids;
    };
    router.post(
        route('kitchen.ready', item.id),
        {},
        {
            // Несколько блюд подряд: новое нажатие не должно отменять предыдущий запрос.
            async: true,
            preserveScroll: true,
            // Позиция уже не в работе (готова на другом экране или удалена) — берём доску с сервера.
            onError: reload,
            onHttpException: () => {
                undo();
                reload();
            },
            onNetworkError: () => {
                undo();
                offline.value = true;
                toast.value?.push('error', t('kitchen.not_saved'));
                return false;
            },
        },
    );
}

const toast = ref(null);

const clock = computed(() => time(new Date(now.value).toISOString()));

// Доставка и самовывоз: на карточке номер заказа вместо стола.
const isDelivery = (x) => Boolean(x.channel) && x.channel !== 'hall';
</script>

<template>
    <Head :title="t(`station.${station}`)" />
    <div class="flex min-h-[100dvh] flex-col bg-k-bg font-kds text-k-ink">
        <!-- Шапка и «Ждут выдачи» закреплены: экран на стене никто не прокручивает. -->
        <header
            class="sticky top-0 z-10 flex flex-wrap items-center gap-6 border-b border-k-line bg-k-bg px-6 py-3"
        >
            <nav
                class="flex overflow-hidden rounded-md border border-k-line"
                :aria-label="t('kitchen.stations')"
            >
                <Link
                    v-for="s in ['kitchen', 'bar']"
                    :key="s"
                    :href="route('kitchen.index', s)"
                    class="flex h-14 items-center px-6 text-[28px] font-extrabold tracking-wide uppercase"
                    :class="station === s ? 'bg-k-ink text-k-bg' : 'text-k-dim'"
                    >{{ t(`station.${s}`) }}</Link
                >
            </nav>
            <span class="text-2xl font-bold text-k-dim uppercase"
                >{{ t('kitchen.in_work') }}
                <span class="font-mono text-k-ink">{{
                    tickets.length
                }}</span></span
            >
            <span class="text-2xl font-bold text-k-dim uppercase"
                >{{ t('kitchen.late') }}
                <span
                    class="font-mono"
                    :class="late ? 'text-[#FF7A6E]' : 'text-k-ink'"
                    >{{ late }}</span
                ></span
            >
            <div class="ml-auto flex items-center gap-4">
                <span
                    v-if="offline"
                    class="flex h-14 items-center gap-2 rounded-md bg-k-late px-4 text-2xl font-extrabold text-white uppercase"
                    role="alert"
                    >{{ t('waiter.offline') }}</span
                >
                <button
                    v-if="soundBlocked"
                    type="button"
                    class="flex h-14 items-center rounded-md bg-k-warn px-5 text-2xl font-bold text-k-bg uppercase"
                    @click="sound.newOrder()"
                >
                    {{ t('kitchen.sound_on') }}
                </button>
                <button
                    v-if="canStop"
                    type="button"
                    class="flex h-14 items-center rounded-md border-2 border-k-warn px-5 text-2xl font-bold text-k-warn uppercase"
                    @click="openStopList"
                >
                    {{ t('nav.stop_list') }}
                </button>
                <span class="font-mono text-4xl font-semibold">{{
                    clock
                }}</span>
                <button
                    type="button"
                    class="h-14 rounded-md border border-k-line px-4 text-lg text-k-dim"
                    @click="router.post(route('logout'))"
                >
                    {{ t('nav.logout') }}
                </button>
            </div>
        </header>

        <main
            class="grid flex-1 auto-rows-min grid-cols-[repeat(auto-fill,minmax(400px,1fr))] gap-4 p-5"
        >
            <article
                v-for="ticket in tickets"
                :key="ticket.key"
                class="flex flex-col overflow-hidden rounded-lg border-2 bg-k-card"
                :class="
                    freshKeys.has(ticket.key)
                        ? 'slide-in border-k-ink'
                        : 'border-k-card'
                "
            >
                <div
                    class="flex items-center justify-between gap-3 px-4 py-3"
                    :class="tone(ticket)"
                >
                    <div class="flex min-w-0 flex-col">
                        <span
                            class="truncate text-4xl leading-[38px] font-extrabold uppercase"
                            >{{
                                isDelivery(ticket)
                                    ? `№${ticket.order_id}`
                                    : `${t('tables.table')} ${ticket.table ?? '—'}`
                            }}</span
                        >
                        <!-- Доставка: под номером — тип заказа (ТЗ 2.5) -->
                        <span
                            class="truncate text-xl font-bold uppercase opacity-85"
                            >{{
                                isDelivery(ticket)
                                    ? t(`delivery.type_${ticket.channel}`)
                                    : (ticket.source === 'qr' ? 'QR · ' : '') +
                                      (ticket.waiter ?? '')
                            }}</span
                        >
                    </div>
                    <span class="font-mono text-4xl font-semibold">{{
                        elapsed(ticket.sent_at, now)
                    }}</span>
                </div>
                <ul class="flex flex-1 flex-col gap-2 px-4 py-3">
                    <li
                        v-for="item in ticket.items"
                        :key="item.id"
                        class="flex items-center gap-3 border-b border-k-line pb-2 last:border-b-0 last:pb-0"
                    >
                        <div
                            class="flex min-w-0 flex-1 flex-col gap-1"
                            :class="item.done ? 'opacity-45' : ''"
                        >
                            <div class="flex items-baseline gap-3">
                                <span
                                    class="min-w-11 font-mono text-[26px] font-semibold text-k-warn"
                                    >{{ item.qty }}×</span
                                >
                                <span
                                    class="min-w-0 text-[30px] leading-[34px] font-bold break-words uppercase"
                                    :class="item.done ? 'line-through' : ''"
                                    >{{ loc(item, 'name') }}</span
                                >
                            </div>
                            <span
                                v-if="item.comment"
                                class="ml-14 self-start rounded-sm bg-k-ink px-2.5 py-0.5 text-2xl font-extrabold text-k-bg uppercase"
                                >{{ item.comment }}</span
                            >
                        </div>
                        <span
                            v-if="item.done"
                            class="flex h-16 w-28 shrink-0 items-center justify-center text-4xl font-extrabold text-k-ready"
                            role="img"
                            :aria-label="t('kitchen.ready')"
                            >✓</span
                        >
                        <button
                            v-else
                            type="button"
                            class="h-16 w-28 shrink-0 rounded-md bg-k-ink text-xl font-extrabold tracking-wide text-k-bg uppercase active:bg-k-ready"
                            :aria-label="`${t('kitchen.ready')}: ${loc(item, 'name')}`"
                            @click="ready(item)"
                        >
                            {{ t('kitchen.ready') }}
                        </button>
                    </li>
                </ul>
            </article>
            <p
                v-if="!tickets.length"
                class="col-span-full pt-24 text-center text-3xl text-k-dim"
            >
                {{ t('kitchen.empty') }}
            </p>
        </main>

        <footer
            class="sticky bottom-0 z-10 flex min-h-[72px] flex-wrap items-center gap-3 border-t border-k-line bg-[#111312] px-6 py-2"
        >
            <span class="text-2xl font-bold text-k-dim uppercase">{{
                t('kitchen.pickup')
            }}</span>
            <span
                v-for="p in board.pickup"
                :key="p.key"
                class="flex h-12 items-center gap-2 rounded-md border border-k-ready bg-[#1E3A2A] px-4 text-2xl font-bold"
            >
                {{
                    isDelivery(p)
                        ? `№${p.order_id}`
                        : `${t('tables.table')} ${p.table ?? '—'}`
                }}
                <span class="font-mono text-lg text-k-ready">{{
                    elapsed(p.ready_at, now)
                }}</span>
            </span>
        </footer>

        <Drawer
            v-if="canStop"
            :show="stopOpen"
            :title="t('nav.stop_list')"
            @close="stopOpen = false"
        >
            <StopListPanel
                v-if="stopList"
                :entries="stopList.entries"
                :categories="stopList.categories"
                :modes="stopList.modes"
                :only="['stopList']"
            />
            <p v-else class="py-10 text-center text-sm text-ink-3">…</p>
        </Drawer>

        <FlashToast ref="toast" />
    </div>
</template>
