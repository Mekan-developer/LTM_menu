<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import FlashToast from '@/Components/FlashToast.vue';
import LangSwitch from '@/Components/LangSwitch.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import Icon from '@/Components/Icon.vue';
import NotificationBell from '@/Components/NotificationBell.vue';
import { useI18n } from '@/i18n';
import { useIdleLogout } from '@/composables/useIdleLogout';
import { confirmLeave } from '@/composables/useUnsavedGuard';
import { useNotifications } from '@/composables/useNotifications';
import { useTheme } from '@/composables/useTheme';

const props = defineProps({
    title: { type: String, default: '' },
    // Свернуть сайдбар по умолчанию (полоса иконок 56 px) — для широких экранов вроде схемы зала.
    compact: { type: Boolean, default: false },
});

const page = usePage();
const { t } = useI18n();
const { warning, left } = useIdleLogout();
useTheme();
const navOpen = ref(false);
const { state: notifications } = useNotifications(page.props.auth.user?.id);

// Сайдбар на компьютере сворачивается в полосу иконок и разворачивается обратно.
// Выбор пользователя запоминается в браузере; без выбора — как просит страница (compact).
// Читаем сразу, а не в onMounted: layout монтируется заново на каждой странице.
const readSaved = () => {
    try {
        return localStorage.getItem('admin-sidebar');
    } catch {
        return null; // приватный режим
    }
};
const saved = typeof window === 'undefined' ? null : readSaved();
const collapsed = ref(saved ? saved === 'collapsed' : props.compact);

// На телефоне и планшете меню — шторка поверх страницы, на компьютере — колонка слева.
const desktopQuery =
    typeof window === 'undefined'
        ? null
        : window.matchMedia('(min-width: 1024px)');
const desktop = ref(desktopQuery?.matches ?? true);
const onMedia = (e) => {
    desktop.value = e.matches;
    if (e.matches) navOpen.value = false;
};
const navExpanded = computed(() =>
    desktop.value ? !collapsed.value : navOpen.value,
);
const toggleBtn = ref(null);
const onKey = (e) => {
    if (e.key === 'Escape' && navOpen.value) {
        navOpen.value = false;
        toggleBtn.value?.focus();
    }
};

// Прокрутка меню переживает переход на другую страницу: иначе после клика по «Настройкам»
// меню возвращается наверх и активный пункт оказывается за краем.
const navEl = ref(null);
const SCROLL_KEY = 'admin-sidebar-scroll';
const saveScroll = () => {
    try {
        sessionStorage.setItem(SCROLL_KEY, String(navEl.value?.scrollTop ?? 0));
    } catch {
        /* */
    }
};
onMounted(() => {
    desktopQuery?.addEventListener('change', onMedia);
    window.addEventListener('keydown', onKey);
    const nav = navEl.value;
    if (!nav || !desktop.value) return;
    try {
        nav.scrollTop = Number(sessionStorage.getItem(SCROLL_KEY)) || 0;
    } catch {
        /* */
    }
    // Пришли не из меню (ссылка на странице, адрес вручную) — докручиваем до активного пункта.
    const item = nav.querySelector('[aria-current="page"]');
    if (!item) return;
    const top =
        item.getBoundingClientRect().top -
        nav.getBoundingClientRect().top +
        nav.scrollTop;
    if (
        top < nav.scrollTop ||
        top + item.offsetHeight > nav.scrollTop + nav.clientHeight
    )
        nav.scrollTop = top - nav.clientHeight / 2;
});
onUnmounted(() => {
    desktopQuery?.removeEventListener('change', onMedia);
    window.removeEventListener('keydown', onKey);
});
function toggleNav() {
    if (!desktop.value) {
        navOpen.value = !navOpen.value;
        return;
    }
    collapsed.value = !collapsed.value;
    try {
        localStorage.setItem(
            'admin-sidebar',
            collapsed.value ? 'collapsed' : 'expanded',
        );
    } catch {
        /* */
    }
}

// perm: null — пункт для всех сотрудников (например, «Мой график»).
const can = (p) =>
    p === null ||
    [p].flat().some((x) => page.props.auth.user?.permissions?.includes(x));

// Пункты меню видны только с правом — кнопок, которые нельзя нажать, нет.
const groups = computed(() =>
    [
        {
            title: t('nav.shift'),
            items: [
                {
                    label: t('nav.dashboard'),
                    route: 'dashboard',
                    icon: 'dashboard',
                    perm: 'reports',
                },
                {
                    label: t('nav.reports'),
                    route: 'reports.index',
                    icon: 'chart',
                    perm: 'reports',
                },
                {
                    label: t('nav.hall'),
                    route: 'hall.index',
                    icon: 'tables',
                    perm: ['area_waiter', 'tables', 'reports'],
                },
                {
                    label: t('nav.orders'),
                    route: 'orders.index',
                    section: 'orders',
                    icon: 'orders',
                    perm: 'orders',
                },
                {
                    label: t('nav.deliveries'),
                    route: 'deliveries.index',
                    section: 'deliveries',
                    icon: 'bag',
                    perm: 'delivery',
                },
                {
                    label: t('nav.courier'),
                    route: 'courier.index',
                    icon: 'pin',
                    perm: 'area_courier',
                },
                {
                    label: t('nav.bookings'),
                    route: 'bookings.index',
                    section: 'bookings',
                    icon: 'calendar',
                    perm: 'bookings',
                },
                {
                    label: t('nav.guests'),
                    route: 'guests.index',
                    section: 'guests',
                    icon: 'guests',
                    perm: 'guests',
                },
                {
                    label: t('nav.waiter'),
                    route: 'waiter.index',
                    section: 'waiter',
                    icon: 'waiter',
                    perm: 'area_waiter',
                    newTab: true,
                },
                {
                    label: t('nav.kitchen'),
                    route: 'kitchen.index',
                    icon: 'kitchen',
                    perm: 'area_kitchen',
                    newTab: true,
                },
                {
                    label: t('nav.cashier'),
                    route: 'cashier.index',
                    icon: 'cashier',
                    perm: 'area_cashier',
                },
            ],
        },
        {
            title: t('nav.menu_group'),
            items: [
                {
                    label: t('nav.menu'),
                    route: 'menu.index',
                    icon: 'book',
                    perm: 'menu_prices',
                },
                {
                    label: t('nav.costing'),
                    route: 'costing.index',
                    icon: 'calc',
                    perm: 'costing',
                },
                {
                    label: t('nav.products'),
                    route: 'costing.products.index',
                    icon: 'basket',
                    perm: 'costing',
                },
                {
                    label: t('nav.stock'),
                    route: 'stock.index',
                    icon: 'box',
                    perm: 'stock',
                },
                {
                    label: t('nav.stop_list'),
                    route: 'stop-list.index',
                    icon: 'stop',
                    perm: 'stop_list',
                },
                {
                    label: t('nav.tables'),
                    route: 'tables.index',
                    icon: 'qr',
                    perm: 'tables',
                },
            ],
        },
        {
            title: t('nav.team'),
            items: [
                {
                    label: t('nav.staff'),
                    route: 'staff.index',
                    icon: 'staff',
                    perm: 'staff_permissions',
                },
                {
                    label: t('nav.roles'),
                    route: 'roles.index',
                    icon: 'roles',
                    perm: 'staff_permissions',
                },
                {
                    label: t('nav.shifts'),
                    route: 'shifts.index',
                    icon: 'clock',
                    perm: 'shifts',
                },
                {
                    label: t('nav.my_shifts'),
                    route: 'my-shifts',
                    icon: 'calendar_check',
                    perm: null,
                },
            ],
        },
        {
            title: t('nav.system'),
            items: [
                {
                    label: t('nav.reviews'),
                    route: 'reviews.index',
                    icon: 'star',
                    perm: 'reviews',
                    // Новые отзывы и непрочитанные низкие оценки — что больше.
                    badge: Math.max(
                        page.props.reviews_unseen ?? 0,
                        notifications.sections.reviews ?? 0,
                    ),
                },
                {
                    label: t('nav.logs'),
                    route: 'logs.index',
                    icon: 'log',
                    perm: 'action_log',
                },
                {
                    label: t('nav.settings'),
                    route: 'settings.edit',
                    section: 'settings',
                    icon: 'settings',
                    perm: 'settings',
                },
            ],
        },
    ]
        .map((g) => ({
            ...g,
            items: g.items
                .filter((i) => can(i.perm))
                // Счётчик нового, что прислали клиенты.
                .map((i) => ({
                    ...i,
                    badge: i.badge ?? notifications.sections[i.section],
                })),
        }))
        .filter((g) => g.items.length),
);

// Подсвечен ровно один пункт — с самым длинным совпадающим префиксом маршрута:
// на «Продуктах» (costing.products.index) — «Продукты», а не ещё и «Калькуляция» (costing.*).
const activeRoute = computed(() => {
    const current = route().current() ?? '';
    let best = null;
    let bestLen = -1;
    for (const item of groups.value.flatMap((g) => g.items)) {
        const prefix = item.route.replace(/\.index$/, '');
        const hit = current === item.route || current.startsWith(`${prefix}.`);
        if (hit && prefix.length > bestLen) {
            best = item.route;
            bestLen = prefix.length;
        }
    }
    return best;
});
const active = (name) => activeRoute.value === name;
// Выход — POST, защита от ухода его не видит: спрашиваем про несохранённое сами.
const logout = () => {
    if (confirmLeave()) router.post(route('logout'));
};

// Низкая оценка гостя — сразу обновляем счётчик в меню (ТЗ 2.9).
onMounted(() => {
    if (can('reviews') && window.Echo) {
        window.Echo.private('reviews').listen('.review.low', () =>
            router.reload({ only: ['reviews_unseen'] }),
        );
    }
});
onUnmounted(() => {
    if (can('reviews')) window.Echo?.leave('reviews');
});
</script>

<template>
    <Head :title="title" />
    <div class="min-h-screen bg-paper text-ink">
        <div
            v-if="warning"
            class="fixed inset-x-0 top-0 z-50 bg-ochre px-4 py-1.5 text-center text-sm font-medium text-ink no-print"
        >
            {{ t('auth.idle_warning', { s: left }) }}
        </div>

        <header
            class="no-print sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-surface px-3 min-[441px]:gap-3 min-[441px]:px-4 sm:px-6"
        >
            <button
                ref="toggleBtn"
                type="button"
                class="flex size-9 items-center justify-center rounded-md hover:bg-surface-2"
                :aria-label="t('nav.toggle')"
                :aria-expanded="navExpanded"
                aria-controls="admin-nav"
                @click="toggleNav"
            >
                <Icon name="menu" />
            </button>
            <!-- Шапка всегда в одну строку (под неё рассчитаны меню-шторка и уведомления):
                 длинное название обрезается, на самом узком экране логотип прячется. -->
            <Link
                :href="route('home')"
                class="flex min-w-0 items-center gap-2.5 max-[359px]:hidden"
            >
                <span
                    class="flex size-7 shrink-0 items-center justify-center rounded-sm bg-brand text-sm font-bold text-brand-ink"
                    >{{
                        ($page.props.app.restaurant_name || 'R').slice(0, 1)
                    }}</span
                >
                <!-- На узком телефоне остаётся только значок: кнопки шапки в одну строку. -->
                <span
                    class="truncate text-[15px] font-semibold max-[440px]:sr-only"
                    :title="$page.props.app.restaurant_name"
                    >{{ $page.props.app.restaurant_name }}</span
                >
            </Link>
            <div
                class="ml-auto flex shrink-0 items-center gap-2 min-[441px]:gap-3"
            >
                <NotificationBell />
                <ThemeToggle />
                <LangSwitch />
                <div
                    class="hidden items-center gap-2 border-l border-line pl-3 sm:flex"
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-sm bg-surface-2 text-xs font-semibold"
                        >{{
                            $page.props.auth.user?.name
                                ?.slice(0, 2)
                                .toUpperCase()
                        }}</span
                    >
                    <div class="flex flex-col leading-tight">
                        <span class="text-[13px] font-medium">{{
                            $page.props.auth.user?.name
                        }}</span>
                        <span class="text-[11px] text-ink-3">{{
                            $page.props.auth.user?.role
                        }}</span>
                    </div>
                </div>
                <button
                    type="button"
                    class="flex size-9 items-center justify-center rounded-md border border-line text-ink-2 hover:bg-surface-2"
                    :aria-label="t('nav.logout')"
                    @click="logout"
                >
                    <Icon name="logout" />
                </button>
            </div>
        </header>

        <div class="flex flex-wrap">
            <!-- До lg меню — шторка под шапкой поверх страницы: открывается там,
                 где пользователь сейчас, даже если список прокручен далеко вниз. -->
            <nav
                id="admin-nav"
                ref="navEl"
                :aria-label="t('nav.sections')"
                class="no-print w-full border-line bg-surface py-4 transition-[width] duration-150 max-lg:fixed max-lg:inset-x-0 max-lg:top-14 max-lg:bottom-0 max-lg:z-20 max-lg:overflow-y-auto max-lg:overscroll-contain lg:sticky lg:top-14 lg:block lg:h-[calc(100vh-56px)] lg:self-start lg:overflow-y-auto lg:border-r lg:border-b-0"
                :class="[
                    navOpen ? 'block' : 'hidden',
                    collapsed ? 'px-3 lg:w-14 lg:px-1.5' : 'px-3 lg:w-[232px]',
                ]"
            >
                <!-- На телефоне имя и роль в шапке скрыты — показываем их здесь. -->
                <div
                    class="mb-4 flex items-center gap-2 border-b border-line px-2.5 pb-4 sm:hidden"
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-sm bg-surface-2 text-xs font-semibold"
                        >{{
                            $page.props.auth.user?.name
                                ?.slice(0, 2)
                                .toUpperCase()
                        }}</span
                    >
                    <div class="flex flex-col leading-tight">
                        <span class="text-[13px] font-medium">{{
                            $page.props.auth.user?.name
                        }}</span>
                        <span class="text-[11px] text-ink-3">{{
                            $page.props.auth.user?.role
                        }}</span>
                    </div>
                </div>
                <div
                    v-for="group in groups"
                    :key="group.title"
                    class="mb-4 flex flex-col gap-0.5"
                >
                    <span
                        class="px-2.5 pb-1 font-mono text-[10px] tracking-[0.08em] text-ink-3 uppercase"
                        :class="collapsed ? 'lg:sr-only' : ''"
                        >{{ group.title }}</span
                    >
                    <!-- Рабочие экраны (официант, кухня) открываются в новой вкладке:
                         обычная ссылка, потому что Link не умеет target="_blank". -->
                    <component
                        :is="item.newTab ? 'a' : Link"
                        v-for="item in group.items"
                        :key="item.route"
                        :href="route(item.route)"
                        :target="item.newTab ? '_blank' : undefined"
                        :rel="item.newTab ? 'noopener' : undefined"
                        :aria-current="active(item.route) ? 'page' : undefined"
                        class="relative flex h-9 items-center gap-2.5 rounded-sm px-2.5 text-sm"
                        :class="[
                            active(item.route)
                                ? 'bg-brand-soft font-semibold'
                                : 'hover:bg-surface-2',
                            collapsed ? 'lg:justify-center lg:px-0' : '',
                        ]"
                        :title="collapsed ? item.label : undefined"
                        @click="saveScroll"
                    >
                        <Icon :name="item.icon" class="shrink-0 text-ink-2" />
                        <span :class="collapsed ? 'lg:sr-only' : ''">{{
                            item.label
                        }}</span>
                        <span
                            v-if="item.badge"
                            class="ml-auto flex h-5 min-w-5 items-center justify-center rounded-full bg-danger px-1.5 font-mono text-[11px] font-semibold text-paper"
                            :class="
                                collapsed
                                    ? 'lg:absolute lg:-top-1 lg:right-0 lg:h-4 lg:min-w-4 lg:px-1 lg:text-[10px]'
                                    : ''
                            "
                            :aria-label="
                                t('notifications.new_n', { n: item.badge })
                            "
                            >{{ item.badge }}</span
                        >
                    </component>
                </div>
            </nav>

            <main class="min-w-0 flex-[999_1_560px] px-4 py-6 sm:px-8">
                <slot />
            </main>
        </div>

        <FlashToast />
    </div>
</template>
