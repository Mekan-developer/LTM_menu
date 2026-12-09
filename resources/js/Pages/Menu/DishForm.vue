<script setup>
import { computed, ref } from 'vue';
import { useFirstError } from '@/composables/useFirstError';
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Btn from '@/Components/Btn.vue';
import Field from '@/Components/Field.vue';
import Icon from '@/Components/Icon.vue';
import TextInput from '@/Components/TextInput.vue';
import { useI18n } from '@/i18n';
import { money } from '@/utils/format';
import Select from '@/Components/Select.vue';
import Textarea from '@/Components/Textarea.vue';
import MoneyInput from '@/Components/MoneyInput.vue';
import DishPhotos from '@/Components/Menu/DishPhotos.vue';

const props = defineProps({
    dish: { type: Object, default: null },
    categories: { type: Array, default: () => [] },
    stations: { type: Array, default: () => ['kitchen', 'bar'] },
    maxPhotos: { type: Number, default: 10 },
});

const { t, loc } = useI18n();
const editing = computed(() => props.dish !== null);

const plainPrice = (minor) => money(minor).replace(/\s/g, '');

// Кнопка «+ Блюдо» в категории передаёт её в ссылке: ?category=3.
function initialCategory() {
    if (props.dish) return props.dish.category_id;
    const fromLink = Number(
        new URLSearchParams(window.location.search).get('category'),
    );
    if (props.categories.some((c) => c.id === fromLink)) return fromLink;
    // Иначе категорию выбирают явно, если вариантов больше одного.
    return props.categories.length === 1 ? props.categories[0].id : null;
}

const form = useForm({
    category_id: initialCategory(),
    name_tm: props.dish?.name_tm ?? '',
    name_ru: props.dish?.name_ru ?? '',
    description_tm: props.dish?.description_tm ?? '',
    description_ru: props.dish?.description_ru ?? '',
    weight: props.dish?.weight ?? '',
    kind: props.dish?.kind ?? 'made',
    price: props.dish ? plainPrice(props.dish.price) : '',
    sale_price:
        props.dish?.sale_price != null ? plainPrice(props.dish.sale_price) : '',
    sale_from: props.dish?.sale_from ?? '',
    sale_until: props.dish?.sale_until ?? '',
    station: props.dish?.station ?? 'kitchen',
    is_active: props.dish?.is_active ?? true,
    photos: [],
    removed_photos: [],
    photo_order: [],
});

// Акция: галочка раскрывает поля; без галочки акционная цена не отправляется.
const kinds = ['made', 'resale'];
const hasSale = ref(props.dish?.sale_price != null);
function toggleSale(on) {
    hasSale.value = on;
    if (!on) {
        form.sale_price = '';
        form.sale_from = '';
        form.sale_until = '';
        form.clearErrors('sale_price', 'sale_from', 'sale_until');
    }
}

// Фото по порядку, первое — главное.
const photoItems = ref(
    (props.dish?.photos ?? []).map((p) => ({
        key: `saved-${p.id}`,
        id: p.id,
        // В сетке хватает превью 400×400; пока фото обрабатывается, url пуст.
        url: p.thumb_url ?? p.url,
    })),
);
const removedPhotos = ref([]);
const photosBusy = ref(false);
const photoError = computed(
    () =>
        Object.entries(form.errors).find(([key]) =>
            key.startsWith('photos'),
        )?.[1] ?? null,
);

// Новые файлы и общий порядок: id сохранённого фото или «new:номер» нового.
function photoFields() {
    const photos = [];
    const photo_order = photoItems.value.map((item) =>
        item.file ? `new:${photos.push(item.file) - 1}` : String(item.id),
    );
    return { photos, photo_order, removed_photos: removedPhotos.value };
}

// Флаг ставим сразу, чтобы второй клик или Enter не отправили форму ещё раз.
const saving = ref(false);
const formElement = ref(null);
const showFirstError = useFirstError(formElement);

function submit() {
    if (saving.value || photosBusy.value) return;
    saving.value = true;
    form.clearErrors();

    const options = {
        forceFormData: true,
        onError: showFirstError,
        onFinish: () => {
            saving.value = false;
        },
    };

    form.transform((d) => ({
        ...d,
        ...photoFields(),
        ...(editing.value ? { _method: 'put' } : {}),
    })).post(
        editing.value
            ? route('menu.dishes.update', props.dish.id)
            : route('menu.dishes.store'),
        options,
    );
}

const heading = 'text-[15px] font-semibold';
const block = 'flex flex-col gap-4 border-t border-line pt-5';
</script>

<template>
    <AdminLayout :title="editing ? t('menu.edit_dish') : t('menu.add_dish')">
        <form
            ref="formElement"
            class="mx-auto flex max-w-4xl flex-col gap-5"
            @submit.prevent="submit"
        >
            <h1 class="text-[32px] leading-[38px] font-semibold tracking-tight">
                {{ editing ? t('menu.edit_dish') : t('menu.add_dish') }}
            </h1>

            <div class="flex flex-wrap gap-5">
                <div
                    class="@container flex min-w-0 flex-[999_1_420px] flex-col gap-5 rounded-lg border border-line bg-surface p-5"
                >
                    <section
                        class="flex flex-col gap-4"
                        aria-labelledby="d-info"
                    >
                        <h2 id="d-info" :class="heading">
                            {{ t('menu.section_info') }}
                        </h2>
                        <div class="grid grid-cols-1 gap-4 @md:grid-cols-2">
                            <Field
                                v-for="lang in ['tm', 'ru']"
                                :key="`name-${lang}`"
                                :label="t(`menu.name_${lang}`)"
                                :for="`d-n${lang}`"
                                :error="form.errors[`name_${lang}`]"
                            >
                                <TextInput
                                    :id="`d-n${lang}`"
                                    v-model="form[`name_${lang}`]"
                                    maxlength="160"
                                    :placeholder="t('menu.name_ph')"
                                />
                            </Field>
                            <Field
                                v-for="lang in ['tm', 'ru']"
                                :key="`description-${lang}`"
                                :label="t(`menu.description_${lang}`)"
                                :for="`d-d${lang}`"
                                :error="form.errors[`description_${lang}`]"
                            >
                                <Textarea
                                    :id="`d-d${lang}`"
                                    v-model="form[`description_${lang}`]"
                                    maxlength="1000"
                                    :placeholder="t('menu.description_ph')"
                                />
                            </Field>
                        </div>
                    </section>

                    <section :class="block" aria-labelledby="d-pricing">
                        <h2 id="d-pricing" :class="heading">
                            {{ t('menu.section_pricing') }}
                        </h2>
                        <div class="grid grid-cols-1 gap-4 @sm:grid-cols-2">
                            <Field
                                :label="t('menu.category')"
                                for="d-cat"
                                :error="form.errors.category_id"
                            >
                                <Select
                                    id="d-cat"
                                    v-model="form.category_id"
                                    :placeholder="t('menu.category_ph')"
                                >
                                    <option
                                        v-for="c in categories"
                                        :key="c.id"
                                        :value="c.id"
                                    >
                                        {{ loc(c, 'name') }}
                                    </option>
                                </Select>
                            </Field>
                            <Field
                                :label="t('menu.price_tmt')"
                                for="d-price"
                                :error="form.errors.price"
                            >
                                <MoneyInput
                                    id="d-price"
                                    v-model="form.price"
                                    :placeholder="t('menu.price_ph')"
                                />
                            </Field>
                            <div
                                class="flex flex-col gap-3 rounded-md border border-line p-3 @sm:col-span-2"
                                :class="hasSale ? 'bg-surface-2' : ''"
                            >
                                <label
                                    class="flex cursor-pointer items-start gap-2.5"
                                >
                                    <input
                                        :checked="hasSale"
                                        type="checkbox"
                                        class="mt-0.5 size-4 shrink-0 accent-[var(--color-brand)]"
                                        @change="
                                            toggleSale($event.target.checked)
                                        "
                                    />
                                    <span class="flex flex-col gap-0.5">
                                        <span class="text-sm font-medium">{{
                                            t('menu.sale')
                                        }}</span>
                                        <span class="text-xs text-ink-3">{{
                                            t('menu.sale_hint')
                                        }}</span>
                                    </span>
                                </label>
                                <div
                                    v-if="hasSale"
                                    class="grid grid-cols-1 gap-3 @md:grid-cols-3"
                                >
                                    <Field
                                        :label="t('menu.sale_price')"
                                        for="d-sale"
                                        :error="form.errors.sale_price"
                                    >
                                        <MoneyInput
                                            id="d-sale"
                                            v-model="form.sale_price"
                                            :placeholder="t('menu.price_ph')"
                                        />
                                    </Field>
                                    <Field
                                        :label="t('menu.sale_from')"
                                        for="d-sale-from"
                                        :error="form.errors.sale_from"
                                    >
                                        <TextInput
                                            id="d-sale-from"
                                            v-model="form.sale_from"
                                            type="date"
                                            mono
                                        />
                                    </Field>
                                    <Field
                                        :label="t('menu.sale_until')"
                                        for="d-sale-until"
                                        :error="form.errors.sale_until"
                                    >
                                        <TextInput
                                            id="d-sale-until"
                                            v-model="form.sale_until"
                                            type="date"
                                            mono
                                        />
                                    </Field>
                                </div>
                            </div>
                            <Field
                                class="@sm:col-span-2"
                                :label="t('menu.weight')"
                                for="d-w"
                                :error="form.errors.weight"
                            >
                                <!-- Свободный текст: «350 g», «5 sany», «1/4». -->
                                <TextInput
                                    id="d-w"
                                    v-model="form.weight"
                                    maxlength="40"
                                    :placeholder="t('menu.weight_ph')"
                                />
                            </Field>
                        </div>
                    </section>

                    <section :class="block" aria-labelledby="d-preparation">
                        <h2 id="d-preparation" :class="heading">
                            {{ t('menu.section_preparation') }}
                        </h2>
                        <Field
                            :label="t('menu.kind')"
                            :error="form.errors.kind"
                            :hint="t(`menu.kind_${form.kind}_hint`)"
                        >
                            <div
                                class="flex flex-wrap gap-2"
                                role="radiogroup"
                                :aria-label="t('menu.kind')"
                            >
                                <label
                                    v-for="k in kinds"
                                    :key="k"
                                    class="inline-flex h-9 min-w-28 cursor-pointer items-center justify-center gap-2 rounded-md border px-4 text-sm transition-colors duration-[120ms] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand"
                                    :class="
                                        form.kind === k
                                            ? 'border-ink bg-ink text-paper'
                                            : 'border-line hover:border-ink-3 hover:bg-surface-2'
                                    "
                                >
                                    <input
                                        v-model="form.kind"
                                        type="radio"
                                        name="kind"
                                        :value="k"
                                        class="sr-only"
                                    />
                                    <Icon
                                        v-if="form.kind === k"
                                        name="check"
                                        :size="16"
                                    />
                                    {{ t(`menu.kind_${k}`) }}
                                </label>
                            </div>
                        </Field>
                        <Field
                            :label="t('menu.station')"
                            :error="form.errors.station"
                            :hint="t('menu.station_hint')"
                        >
                            <div
                                class="flex flex-wrap gap-2"
                                role="radiogroup"
                                :aria-label="t('menu.station')"
                            >
                                <label
                                    v-for="s in stations"
                                    :key="s"
                                    class="inline-flex h-9 min-w-28 cursor-pointer items-center justify-center gap-2 rounded-md border px-4 text-sm transition-colors duration-[120ms] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand"
                                    :class="
                                        form.station === s
                                            ? 'border-ink bg-ink text-paper'
                                            : 'border-line hover:border-ink-3 hover:bg-surface-2'
                                    "
                                >
                                    <input
                                        v-model="form.station"
                                        type="radio"
                                        name="station"
                                        :value="s"
                                        class="sr-only"
                                        :aria-invalid="
                                            form.errors.station
                                                ? 'true'
                                                : undefined
                                        "
                                    />
                                    <Icon
                                        v-if="form.station === s"
                                        name="check"
                                        :size="16"
                                    />
                                    {{ t(`station.${s}`) }}
                                </label>
                            </div>
                        </Field>
                    </section>

                    <section :class="block" aria-labelledby="d-visibility">
                        <h2 id="d-visibility" :class="heading">
                            {{ t('menu.section_visibility') }}
                        </h2>
                        <label class="flex cursor-pointer items-start gap-2.5">
                            <input
                                v-model="form.is_active"
                                type="checkbox"
                                class="mt-0.5 size-4 shrink-0 accent-[var(--color-brand)]"
                                aria-describedby="d-visible-hint"
                            />
                            <span class="flex flex-col gap-1">
                                <span class="text-sm font-medium">{{
                                    t('menu.visible')
                                }}</span>
                                <span
                                    id="d-visible-hint"
                                    class="text-xs text-ink-3"
                                    >{{ t('menu.visible_hint') }}</span
                                >
                            </span>
                        </label>
                    </section>
                </div>

                <section
                    class="flex min-w-0 flex-[1_1_260px] flex-col rounded-lg border border-line bg-surface p-5"
                    aria-labelledby="d-photo"
                >
                    <!-- Когда колонка переносится под форму, фото не растягивается на всю ширину. -->
                    <DishPhotos
                        v-model:items="photoItems"
                        v-model:removed="removedPhotos"
                        v-model:busy="photosBusy"
                        :max="maxPhotos"
                        :error="photoError"
                        :disabled="form.processing"
                    />
                </section>
            </div>

            <div class="flex justify-end gap-2">
                <Btn variant="ghost" size="lg" :href="route('menu.index')">{{
                    t('common.cancel')
                }}</Btn>
                <Btn
                    type="submit"
                    size="lg"
                    class="min-w-36"
                    :loading="saving"
                    :disabled="photosBusy"
                >
                    {{ t('common.save') }}
                </Btn>
            </div>
        </form>
    </AdminLayout>
</template>
