<script setup>
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Btn from '@/Components/Btn.vue';
import Badge from '@/Components/Badge.vue';
import Field from '@/Components/Field.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';
import { date, money } from '@/utils/format';

const props = defineProps({ categories: { type: Array, default: () => [] } });

const { t, loc } = useI18n();

// Фильтр: категория, тип продукции и поиск по названию блюда (обе локали).
const activeCat = ref(null);
const activeKind = ref(null); // null | made | resale
const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    const narrowed = Boolean(q || activeKind.value);
    return props.categories
        .filter((c) => activeCat.value === null || c.id === activeCat.value)
        .map((c) => ({
            ...c,
            dishes: c.dishes.filter(
                (d) =>
                    (!activeKind.value || d.kind === activeKind.value) &&
                    (!q ||
                        `${d.name_tm} ${d.name_ru}`.toLowerCase().includes(q)),
            ),
        }))
        .filter((c) => !narrowed || c.dishes.length);
});

// Акция задана, но сегодня не действует: ещё не началась или уже закончилась.
const today = new Date().toLocaleDateString('sv-SE', {
    timeZone: 'Asia/Ashgabat',
});
function saleNote(dish) {
    if (dish.sale_price == null || dish.on_sale) return null;
    if (dish.sale_from && dish.sale_from > today)
        return t('menu.sale_planned', { d: date(dish.sale_from) });
    return t('menu.sale_ended');
}

const editing = ref(null); // null | 'new' | category
const form = useForm({ name_tm: '', name_ru: '', is_active: true });

function openCategory(category = null) {
    editing.value = category ?? 'new';
    form.clearErrors();
    form.name_tm = category?.name_tm ?? '';
    form.name_ru = category?.name_ru ?? '';
    form.is_active = category?.is_active ?? true;
}

function saveCategory() {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
    };
    if (editing.value === 'new')
        form.post(route('menu.categories.store'), opts);
    else form.put(route('menu.categories.update', editing.value.id), opts);
}

function removeCategory(category) {
    if (
        confirm(
            category.dishes.length
                ? t('menu.confirm_delete_category', {
                      name: loc(category, 'name'),
                      count: category.dishes.length,
                  })
                : t('menu.confirm_delete_empty_category', {
                      name: loc(category, 'name'),
                  }),
        )
    ) {
        router.delete(route('menu.categories.destroy', category.id), {
            preserveScroll: true,
        });
    }
}

function removeDish(dish) {
    if (confirm(t('menu.confirm_delete_dish', { name: loc(dish, 'name') }))) {
        router.delete(route('menu.dishes.destroy', dish.id), {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <AdminLayout :title="t('nav.menu')">
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <h1
                    class="text-[32px] leading-[38px] font-semibold tracking-tight"
                >
                    {{ t('nav.menu') }}
                </h1>
                <div class="flex gap-2">
                    <Btn variant="secondary" @click="openCategory()"
                        ><Icon name="plus" />{{ t('menu.add_category') }}</Btn
                    >
                    <Btn :href="route('menu.dishes.create')"
                        ><Icon name="plus" />{{ t('menu.add_dish') }}</Btn
                    >
                </div>
            </div>

            <div
                v-if="!categories.length"
                class="rounded-lg border border-dashed border-ink-3 bg-surface p-8 text-center text-sm text-ink-2"
            >
                {{ t('menu.empty') }}
            </div>

            <div v-else class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <div class="w-full max-w-sm">
                        <TextInput
                            v-model="search"
                            :placeholder="t('menu.search_dish')"
                            :aria-label="t('menu.search_dish')"
                            type="search"
                            icon="search"
                        />
                    </div>
                    <div
                        class="flex max-w-full overflow-x-auto rounded-md border border-line bg-surface"
                        role="group"
                        :aria-label="t('menu.kind')"
                    >
                        <button
                            v-for="k in [null, 'made', 'resale']"
                            :key="k ?? 'all'"
                            type="button"
                            class="h-9 shrink-0 border-l border-line px-3 text-sm whitespace-nowrap first:border-l-0"
                            :class="
                                activeKind === k
                                    ? 'bg-ink text-paper'
                                    : 'hover:bg-surface-2'
                            "
                            :aria-pressed="activeKind === k"
                            @click="activeKind = k"
                        >
                            {{
                                k === null
                                    ? t('menu.kinds_all')
                                    : t(`menu.kind_${k}`)
                            }}
                        </button>
                    </div>
                </div>
                <div
                    role="tablist"
                    :aria-label="t('menu.categories')"
                    class="-mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1"
                >
                    <button
                        v-for="c in [{ id: null }, ...categories]"
                        :key="c.id ?? 'all'"
                        type="button"
                        role="tab"
                        :aria-selected="activeCat === c.id"
                        class="flex h-10 shrink-0 items-center gap-2 rounded-md border px-3.5 text-sm font-medium"
                        :class="
                            activeCat === c.id
                                ? 'border-ink bg-ink text-paper'
                                : 'border-line bg-surface hover:bg-surface-2'
                        "
                        @click="activeCat = c.id"
                    >
                        {{ c.id === null ? t('common.all') : loc(c, 'name') }}
                        <span class="font-mono text-xs opacity-70">{{
                            c.id === null
                                ? categories.reduce(
                                      (n, x) => n + x.dishes.length,
                                      0,
                                  )
                                : c.dishes.length
                        }}</span>
                    </button>
                </div>
            </div>

            <p
                v-if="categories.length && !shown.length"
                class="py-8 text-center text-sm text-ink-3"
            >
                {{ t('menu.nothing_found') }}
            </p>

            <section
                v-for="category in shown"
                :key="category.id"
                class="overflow-hidden rounded-lg border border-line bg-surface"
            >
                <div
                    class="flex flex-wrap items-center gap-3 border-b border-line px-4 py-3"
                >
                    <h2 class="text-lg font-semibold">
                        {{ loc(category, 'name') }}
                    </h2>
                    <Badge v-if="!category.is_active" tone="muted">{{
                        t('common.hidden')
                    }}</Badge>
                    <Badge v-if="category.stopped" tone="ochre">{{
                        t('stop.in_stop')
                    }}</Badge>
                    <span class="font-mono text-xs text-ink-3">{{
                        category.dishes.length
                    }}</span>
                    <div class="ml-auto flex gap-1">
                        <Btn
                            variant="ghost"
                            size="sm"
                            :href="
                                route('menu.dishes.create', {
                                    category: category.id,
                                })
                            "
                            ><Icon name="plus" :size="16" />{{
                                t('menu.add_dish')
                            }}</Btn
                        >
                        <Btn
                            variant="ghost"
                            size="sm"
                            @click="openCategory(category)"
                            ><Icon name="edit" :size="16" />{{
                                t('common.edit')
                            }}</Btn
                        >
                        <Btn
                            variant="ghost"
                            size="sm"
                            :aria-label="t('menu.delete_category')"
                            :title="t('menu.delete_category')"
                            @click="removeCategory(category)"
                            ><Icon name="trash" :size="16"
                        /></Btn>
                    </div>
                </div>
                <!-- relative: иначе sr-only заголовок вылезает за прокрутку и сдвигает страницу. -->
                <div class="relative overflow-x-auto">
                    <!-- Фиксированные колонки: в каждой категории «Цех» и «Цена» стоят на одном месте.
                         На телефоне цех переезжает под название, чтобы цена помещалась без прокрутки. -->
                    <table class="w-full table-fixed text-sm">
                        <thead
                            class="bg-surface-2 text-left text-xs font-medium text-ink-2"
                        >
                            <tr>
                                <th class="w-16 py-2 pr-2 pl-4 sm:w-20 sm:px-4">
                                    {{ t('menu.photo') }}
                                </th>
                                <th class="px-2 py-2 sm:px-4">
                                    {{ t('menu.name') }}
                                </th>
                                <th class="w-32 px-4 py-2 max-md:hidden">
                                    {{ t('menu.station') }}
                                </th>
                                <th
                                    class="w-24 px-2 py-2 text-right sm:w-36 sm:px-4"
                                >
                                    {{ t('menu.price_tmt') }}
                                </th>
                                <th class="w-14 py-2 pr-4 lg:w-28">
                                    <span class="sr-only">{{
                                        t('common.actions')
                                    }}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="dish in category.dishes"
                                :key="dish.id"
                                class="group border-t border-line hover:bg-surface-2"
                            >
                                <td
                                    class="py-2 pr-2 pl-4 sm:px-4"
                                    :class="!dish.is_active ? 'opacity-60' : ''"
                                >
                                    <Link
                                        :href="
                                            route('menu.dishes.edit', dish.id)
                                        "
                                        tabindex="-1"
                                        aria-hidden="true"
                                        class="block size-12"
                                    >
                                        <img
                                            v-if="dish.photo_thumb_url"
                                            :src="dish.photo_thumb_url"
                                            alt=""
                                            width="48"
                                            height="48"
                                            class="size-12 rounded-sm bg-surface-2 object-cover"
                                            loading="lazy"
                                            decoding="async"
                                        />
                                        <span
                                            v-else
                                            class="flex size-12 items-center justify-center rounded-sm bg-surface-2 text-ink-3"
                                            ><Icon name="image" :size="20"
                                        /></span>
                                    </Link>
                                </td>
                                <td class="px-2 py-2 sm:px-4">
                                    <div
                                        class="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    >
                                        <Link
                                            :href="
                                                route(
                                                    'menu.dishes.edit',
                                                    dish.id,
                                                )
                                            "
                                            class="truncate font-medium hover:underline"
                                            :class="
                                                !dish.is_active
                                                    ? 'text-ink-3'
                                                    : ''
                                            "
                                            >{{ loc(dish, 'name') }}</Link
                                        >
                                        <Badge
                                            v-if="dish.stopped"
                                            tone="ochre"
                                            >{{ t('stop.in_stop') }}</Badge
                                        >
                                        <Badge
                                            v-if="dish.on_sale"
                                            tone="danger"
                                            >{{ t('menu.sale') }}</Badge
                                        >
                                        <Badge
                                            v-if="dish.kind === 'resale'"
                                            tone="outline"
                                            >{{ t('menu.kind_resale') }}</Badge
                                        >
                                        <Badge
                                            v-if="!dish.is_active"
                                            tone="muted"
                                            >{{ t('common.hidden') }}</Badge
                                        >
                                    </div>
                                    <span
                                        v-if="dish.weight"
                                        class="text-xs text-ink-3"
                                        >{{ dish.weight }}</span
                                    >
                                    <span class="text-xs text-ink-3 md:hidden"
                                        ><template v-if="dish.weight">
                                            · </template
                                        >{{
                                            t(`station.${dish.station}`)
                                        }}</span
                                    >
                                </td>
                                <td class="px-4 py-2 text-ink-2 max-md:hidden">
                                    {{ t(`station.${dish.station}`) }}
                                </td>
                                <td
                                    class="px-2 py-2 text-right font-mono num sm:px-4"
                                >
                                    <span
                                        v-if="dish.on_sale"
                                        class="flex flex-col items-end leading-tight"
                                        ><span
                                            class="font-semibold text-danger"
                                            >{{
                                                money(dish.current_price)
                                            }}</span
                                        ><span
                                            class="text-xs text-ink-3 line-through"
                                            >{{ money(dish.price) }}</span
                                        ><span
                                            v-if="dish.sale_until"
                                            class="text-[11px] text-ink-3"
                                            >{{
                                                t('menu.sale_until_short', {
                                                    d: date(dish.sale_until),
                                                })
                                            }}</span
                                        ></span
                                    >
                                    <span
                                        v-else
                                        class="flex flex-col items-end leading-tight"
                                        >{{ money(dish.price)
                                        }}<span
                                            v-if="saleNote(dish)"
                                            class="text-[11px] text-ink-3"
                                            >{{ saleNote(dish) }}</span
                                        ></span
                                    >
                                </td>
                                <td class="py-2 pr-4">
                                    <div
                                        class="flex justify-end gap-1 opacity-100 lg:opacity-0 lg:group-focus-within:opacity-100 lg:group-hover:opacity-100"
                                    >
                                        <Link
                                            :href="
                                                route(
                                                    'menu.dishes.edit',
                                                    dish.id,
                                                )
                                            "
                                            class="hidden size-8 items-center justify-center rounded-md border border-line bg-surface hover:bg-paper lg:flex"
                                            :aria-label="`${t('common.edit')}: ${loc(dish, 'name')}`"
                                            :title="t('common.edit')"
                                            ><Icon name="edit" :size="15"
                                        /></Link>
                                        <button
                                            type="button"
                                            class="flex size-8 items-center justify-center rounded-md border border-line bg-surface text-danger hover:bg-danger-soft"
                                            :aria-label="`${t('common.delete')}: ${loc(dish, 'name')}`"
                                            :title="t('common.delete')"
                                            @click="removeDish(dish)"
                                        >
                                            <Icon name="trash" :size="15" />
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!category.dishes.length">
                                <td
                                    colspan="5"
                                    class="px-4 py-4 text-sm text-ink-3"
                                >
                                    {{ t('menu.no_dishes') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <Modal
            :show="editing !== null"
            :title="
                editing === 'new'
                    ? t('menu.add_category')
                    : t('menu.edit_category')
            "
            @close="editing = null"
        >
            <form
                id="category-form"
                class="flex flex-col gap-4"
                @submit.prevent="saveCategory"
            >
                <Field
                    :label="t('menu.name_tm')"
                    for="c-tm"
                    :error="form.errors.name_tm"
                    ><TextInput
                        id="c-tm"
                        v-model="form.name_tm"
                        :placeholder="t('menu.category_name_ph')"
                        maxlength="120"
                        autocomplete="off"
                /></Field>
                <Field
                    :label="t('menu.name_ru')"
                    for="c-ru"
                    :error="form.errors.name_ru"
                    ><TextInput
                        id="c-ru"
                        v-model="form.name_ru"
                        :placeholder="t('menu.category_name_ph')"
                        maxlength="120"
                        autocomplete="off"
                /></Field>
                <label class="flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="size-4 accent-[var(--color-brand)]"
                    />{{ t('menu.visible') }}</label
                >
            </form>
            <template #footer>
                <Btn variant="ghost" @click="editing = null">{{
                    t('common.cancel')
                }}</Btn>
                <Btn
                    type="submit"
                    form="category-form"
                    :loading="form.processing"
                    >{{ t('common.save') }}</Btn
                >
            </template>
        </Modal>
    </AdminLayout>
</template>
