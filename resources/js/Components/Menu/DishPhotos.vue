<script setup>
// Фото блюда: до max штук, первое — главное. Новые уменьшаются в браузере и уходят вместе с формой.
import { computed, onUnmounted, ref } from 'vue';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';
import { shrinkImage } from '@/utils/shrinkImage';

const props = defineProps({
    max: { type: Number, default: 10 },
    // Ошибка сервера по фото.
    error: { type: String, default: null },
    disabled: { type: Boolean, default: false },
});
// items: { key, id?, file?, url } — по порядку; removed: id сохранённых фото, которые убрали.
const items = defineModel('items', { type: Array, required: true });
const removed = defineModel('removed', { type: Array, required: true });
// Пока снимки уменьшаются, форму отправлять рано.
const busy = defineModel('busy', { type: Boolean, default: false });

const { t } = useI18n();

// Те же ограничения, что в DishRequest; общий объём — чтобы запрос прошёл в nginx и PHP (10 МБ).
const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const FILE_MAX_BYTES = 8192 * 1024;
const TOTAL_MAX_BYTES = 9.5 * 1024 * 1024;

const input = ref(null);
const dragging = ref(false);
const rejected = ref(null); // ключ перевода
const message = computed(() =>
    rejected.value ? t(rejected.value, { max: props.max }) : props.error,
);
const full = computed(() => items.value.length >= props.max);
const locked = computed(() => props.disabled || busy.value);

let counter = 0;
const objectUrls = new Set();
onUnmounted(() => objectUrls.forEach((url) => URL.revokeObjectURL(url)));

async function add(fileList) {
    const files = Array.from(fileList ?? []);
    if (!files.length || locked.value) return;

    rejected.value = null;
    busy.value = true;
    // Свой список: items обновится у родителя только на следующем такте,
    // и проверки лимита по нему пропустили бы лишний снимок.
    const list = [...items.value];
    try {
        for (const original of files) {
            if (list.length >= props.max) {
                rejected.value = 'menu.photos_limit_error';
                break;
            }
            if (!TYPES.includes(original.type)) {
                rejected.value = 'menu.photo_type_error';
                continue;
            }
            const file = await shrinkImage(original);
            if (file.size > FILE_MAX_BYTES) {
                rejected.value = 'menu.photo_size_error';
                continue;
            }
            const total = list.reduce(
                (sum, item) => sum + (item.file?.size ?? 0),
                file.size,
            );
            if (total > TOTAL_MAX_BYTES) {
                rejected.value = 'menu.photos_total_error';
                break;
            }
            const url = URL.createObjectURL(file);
            objectUrls.add(url);
            list.push({ key: `new-${++counter}`, file, url });
            items.value = [...list];
        }
    } finally {
        busy.value = false;
    }
}

function onChange(e) {
    // Список копируем до сброса: иначе повторный выбор того же файла не вызовет change.
    const files = Array.from(e.target.files ?? []);
    e.target.value = '';
    add(files);
}

function onDrop(e) {
    dragging.value = false;
    add(e.dataTransfer?.files);
}

function onDragLeave(e) {
    if (!e.currentTarget.contains(e.relatedTarget)) dragging.value = false;
}

function remove(item) {
    rejected.value = null;
    if (item.id) removed.value = [...removed.value, item.id];
    else {
        URL.revokeObjectURL(item.url);
        objectUrls.delete(item.url);
    }
    items.value = items.value.filter((other) => other.key !== item.key);
}

function makeMain(item) {
    items.value = [item, ...items.value.filter((o) => o.key !== item.key)];
}
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-md flex-col gap-3"
        @dragover.prevent="dragging = true"
        @dragleave="onDragLeave"
        @drop.prevent="onDrop"
    >
        <div class="flex items-baseline justify-between gap-2">
            <h2 id="d-photo" class="text-[15px] font-semibold">
                {{ t('menu.photos') }}
            </h2>
            <span class="font-mono text-xs text-ink-3 num"
                >{{ items.length }} / {{ max }}</span
            >
        </div>
        <input
            ref="input"
            type="file"
            multiple
            :accept="TYPES.join(',')"
            class="hidden"
            @change="onChange"
        />

        <ul v-if="items.length" class="grid grid-cols-2 gap-2">
            <li
                v-for="(item, index) in items"
                :key="item.key"
                class="flex flex-col overflow-hidden rounded-md border"
                :class="index === 0 ? 'border-brand' : 'border-line'"
            >
                <div class="relative">
                    <img
                        v-if="item.url"
                        :src="item.url"
                        :alt="`${t('menu.photo')} ${index + 1}`"
                        class="aspect-square w-full object-cover"
                    />
                    <span
                        v-else
                        class="flex aspect-square w-full animate-pulse items-center justify-center bg-surface-2 px-2 text-center text-xs text-ink-3"
                        >{{ t('menu.photo_processing') }}</span
                    >
                    <span
                        v-if="index === 0"
                        class="absolute top-1.5 left-1.5 rounded bg-brand-soft px-1.5 py-0.5 text-xs font-semibold text-brand"
                        >{{ t('menu.photo_main') }}</span
                    >
                </div>
                <div class="flex border-t border-line">
                    <button
                        v-if="index > 0"
                        type="button"
                        class="flex h-9 flex-1 items-center justify-center hover:bg-surface-2 disabled:opacity-50"
                        :title="t('menu.photo_make_main')"
                        :aria-label="`${t('menu.photo_make_main')} (${index + 1})`"
                        :disabled="locked"
                        @click="makeMain(item)"
                    >
                        <Icon name="star" :size="16" />
                    </button>
                    <button
                        type="button"
                        class="flex h-9 flex-1 items-center justify-center text-danger hover:bg-danger-soft disabled:opacity-50"
                        :title="t('menu.remove_photo')"
                        :aria-label="`${t('menu.remove_photo')} (${index + 1})`"
                        :disabled="locked"
                        @click="remove(item)"
                    >
                        <Icon name="trash" :size="16" />
                    </button>
                </div>
            </li>
        </ul>

        <button
            v-if="!full"
            type="button"
            class="flex w-full flex-col items-center justify-center gap-2 rounded-md border border-dashed px-4 text-center transition-colors duration-[120ms]"
            :class="[
                items.length ? 'py-4' : 'aspect-[4/3]',
                dragging
                    ? 'border-brand bg-brand-soft'
                    : message
                      ? 'border-danger bg-danger-soft'
                      : 'border-ink-3 hover:border-brand hover:bg-surface-2',
            ]"
            :data-invalid="!!message"
            :disabled="locked"
            @click="input.click()"
        >
            <span
                class="flex size-11 items-center justify-center rounded-full bg-brand-soft text-brand"
            >
                <Icon name="upload" :size="22" />
            </span>
            <span class="text-sm font-semibold">{{
                busy ? t('menu.photo_processing') : t('menu.photo_add')
            }}</span>
            <span class="text-xs text-ink-3 pointer-coarse:hidden">{{
                t('menu.drop_photo')
            }}</span>
        </button>

        <p v-if="message" class="text-xs text-danger" role="alert">
            {{ message }}
        </p>
        <p class="text-xs text-ink-3">
            {{ t('menu.photo_hint', { max }) }}
        </p>
    </div>
</template>
