<script setup>
// Колокольчик в шапке: что прислали клиенты (приложение и гостевые страницы).
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';
import { useNotifications } from '@/composables/useNotifications';
import { useRealtime } from '@/composables/useRealtime';
import { useSound } from '@/composables/useSound';
import { dateTime, money, phone } from '@/utils/format';

const page = usePage();
const { t } = useI18n();
const sound = useSound();
const { state, arrived, refresh, markRead } = useNotifications(
    page.props.auth.user?.id,
);

useRealtime('notifications', 'notifications.changed', refresh, 5000);

// --- Раздел, который сейчас открыт, считается просмотренным -------------------
const SECTIONS = [
    'deliveries',
    'orders',
    'bookings',
    'reviews',
    'guests',
    'settings',
];
const currentSection = computed(() => {
    // page.url — чтобы пересчитать после перехода.
    return page.url && SECTIONS.find((s) => route().current(`${s}.*`));
});
function markCurrentSection() {
    const section = currentSection.value;
    if (
        section &&
        state.sections[section] &&
        document.visibilityState === 'visible'
    )
        markRead({ section });
}
watch(
    () => [currentSection.value, state.sections[currentSection.value]],
    markCurrentSection,
);

// --- Новое уведомление: звук и всплывающая карточка ---------------------------
const popup = ref(null);
let popupTimer = null;
watch(arrived, (item) => {
    if (!item) return;
    popup.value = item;
    clearTimeout(popupTimer);
    popupTimer = setTimeout(() => (popup.value = null), 8000);
    // Экран «Доставка» уже сигналит о новых заказах сам.
    if (currentSection.value !== 'deliveries') sound.newOrder();
});

// --- Список --------------------------------------------------------------------
const open = ref(false);
const root = ref(null);
const bellBtn = ref(null);

function title(item) {
    const d = item.data;
    if (item.type === 'waiter_call' && d.call === 'bill')
        return t('notifications.waiter_bill', d);
    return t(`notifications.${item.type}`, {
        ...d,
        table: d.table ?? '—',
    });
}

function detail(item) {
    const d = item.data;
    switch (item.type) {
        case 'delivery_new':
            return [
                d.name,
                money(d.total, true),
                t(`delivery.type_${d.channel}`),
                t(`orders.source_${d.source}`),
            ].join(' · ');
        case 'delivery_cancelled':
            return d.name;
        case 'booking_new':
            return `${d.name} · ${d.date} ${d.time} · ${t('notifications.guests_n', { n: d.guests })}`;
        case 'waiter_call':
            return d.comment ?? '';
        case 'guest_new':
            return `${d.name} · ${phone(d.phone)}`;
        case 'sms_code':
            return phone(d.phone);
        default:
            return '';
    }
}

function link(item) {
    const d = item.data;
    const has = (section) => item.sections.includes(section);
    switch (item.type) {
        case 'delivery_new':
        case 'delivery_cancelled':
            return has('deliveries')
                ? route('deliveries.index')
                : route('orders.index', { show: d.order_id });
        case 'qr_order':
        case 'waiter_call':
            return has('waiter')
                ? route('waiter.order', d.order_id)
                : route('orders.index', { show: d.order_id });
        case 'booking_new':
            return route('bookings.index', { date: d.date });
        case 'guest_new':
            return route('guests.show', d.guest_id);
        case 'review':
            return route('reviews.index');
        default:
            return route('settings.edit');
    }
}

async function openItem(item) {
    open.value = false;
    popup.value = null;
    if (!item.read) await markRead({ id: item.id });
    router.visit(link(item));
}

const outside = (e) => {
    if (open.value && !root.value?.contains(e.target)) open.value = false;
};
const escape = (e) => {
    if (e.key === 'Escape' && open.value) {
        open.value = false;
        bellBtn.value?.focus();
    }
};
const visible = () => {
    if (document.visibilityState === 'visible')
        refresh().then(markCurrentSection);
};
function toggle() {
    open.value = !open.value;
    popup.value = null;
    if (open.value) refresh();
}

onMounted(() => {
    refresh().then(markCurrentSection);
    document.addEventListener('pointerdown', outside);
    document.addEventListener('keydown', escape);
    document.addEventListener('visibilitychange', visible);
});
onUnmounted(() => {
    clearTimeout(popupTimer);
    document.removeEventListener('pointerdown', outside);
    document.removeEventListener('keydown', escape);
    document.removeEventListener('visibilitychange', visible);
});
</script>

<template>
    <div ref="root" class="relative">
        <button
            ref="bellBtn"
            type="button"
            class="relative flex size-9 items-center justify-center rounded-md border border-line text-ink-2 hover:bg-surface-2"
            :aria-label="t('notifications.open', { n: state.unread })"
            :aria-expanded="open"
            aria-controls="notification-list"
            @click="toggle"
        >
            <Icon name="bell" />
            <span
                v-if="state.unread"
                class="absolute -top-1.5 -right-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-danger px-1 font-mono text-[11px] font-semibold text-paper"
                aria-hidden="true"
                >{{ state.unread > 99 ? '99+' : state.unread }}</span
            >
        </button>

        <div
            v-if="open"
            id="notification-list"
            class="fixed inset-x-3 top-16 z-40 flex max-h-[70vh] flex-col overflow-hidden rounded-lg border border-line bg-surface shadow-xl sm:absolute sm:inset-x-auto sm:top-11 sm:right-0 sm:w-96"
        >
            <div
                class="flex items-center justify-between gap-3 border-b border-line px-4 py-2.5"
            >
                <span class="text-sm font-semibold">{{
                    t('notifications.title')
                }}</span>
                <button
                    v-if="state.unread"
                    type="button"
                    class="text-xs font-medium text-brand hover:underline"
                    @click="markRead({ all: true })"
                >
                    {{ t('notifications.read_all') }}
                </button>
            </div>
            <ul v-if="state.items.length" class="overflow-y-auto">
                <li
                    v-for="item in state.items"
                    :key="item.id"
                    class="border-t border-line first:border-t-0"
                >
                    <button
                        type="button"
                        class="flex w-full items-start gap-2.5 px-4 py-3 text-left hover:bg-surface-2"
                        :class="item.read ? '' : 'bg-brand-soft'"
                        @click="openItem(item)"
                    >
                        <span
                            class="mt-1.5 size-2 shrink-0 rounded-full"
                            :class="item.read ? 'bg-transparent' : 'bg-danger'"
                        />
                        <span class="flex min-w-0 flex-col gap-0.5">
                            <span
                                class="text-sm"
                                :class="item.read ? '' : 'font-semibold'"
                                >{{ title(item) }}</span
                            >
                            <span
                                v-if="detail(item)"
                                class="text-xs break-words text-ink-2"
                                >{{ detail(item) }}</span
                            >
                            <span class="font-mono text-[11px] text-ink-3">{{
                                dateTime(item.created_at)
                            }}</span>
                        </span>
                    </button>
                </li>
            </ul>
            <p v-else class="px-4 py-8 text-center text-sm text-ink-2">
                {{ t('notifications.empty') }}
            </p>
        </div>

        <div role="status" aria-live="polite">
            <button
                v-if="popup && !open"
                type="button"
                class="fixed inset-x-3 top-16 z-40 flex flex-col gap-0.5 rounded-lg border border-brand bg-surface px-4 py-3 text-left shadow-xl sm:left-auto sm:w-80"
                @click="openItem(popup)"
            >
                <span class="text-sm font-semibold">{{ title(popup) }}</span>
                <span v-if="detail(popup)" class="text-xs text-ink-2">{{
                    detail(popup)
                }}</span>
            </button>
        </div>
    </div>
</template>
