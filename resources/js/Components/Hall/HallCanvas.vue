<script setup>
// Полотно зала в режиме «Работа»: точечная сетка 20 px, абсолютное позиционирование.
// На узком экране полотно уменьшается под ширину (transform: scale), иначе — прокрутка.
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import HallTable from './HallTable.vue';
import HallElementView from './HallElementView.vue';
import { box, useFitScale } from './hall';

const props = defineProps({
    hall: { type: Object, required: true },
    tables: { type: Array, default: () => [] },
    elements: { type: Array, default: () => [] },
    selectedId: { type: Number, default: null },
    picking: { type: Boolean, default: false },
    // Обрезать пустое поле справа и снизу — на телефоне столы крупнее.
    crop: { type: Boolean, default: false },
});
defineEmits(['select']);

// Видимая область: всё полотно или только занятая часть (+ поле 40 px).
const area = computed(() => {
    if (!props.crop) return { w: props.hall.width, h: props.hall.height };
    const boxes = [...props.tables.map(box), ...props.elements.map(box)];
    const right = Math.max(200, ...boxes.map((b) => b.x + b.w)) + 40;
    const bottom = Math.max(160, ...boxes.map((b) => b.y + b.h)) + 40;
    return {
        w: Math.min(props.hall.width, right),
        h: Math.min(props.hall.height, bottom),
    };
});

const wrap = ref(null);
const { scale } = useFitScale(wrap, () => area.value.w, 0.6);

// Время «занят N мин» обновляется раз в 30 секунд.
const now = ref(Date.now());
let timer = null;
onMounted(() => (timer = setInterval(() => (now.value = Date.now()), 30000)));
onUnmounted(() => clearInterval(timer));

// Схема шире экрана — тень у края, за которым есть ещё столы: иначе не видно, что её можно прокрутить.
const more = ref({ left: false, right: false });
function updateMore() {
    const el = wrap.value;
    if (!el) return;
    more.value = {
        left: el.scrollLeft > 4,
        right: el.scrollLeft + el.clientWidth < el.scrollWidth - 4,
    };
}
let ro = null;
onMounted(() => {
    updateMore();
    ro = new ResizeObserver(updateMore);
    if (wrap.value) ro.observe(wrap.value);
});
onUnmounted(() => ro?.disconnect());
watch([scale, area], () => nextTick(updateMore));

const outer = computed(() => ({
    width: `${area.value.w * scale.value}px`,
    height: `${area.value.h * scale.value}px`,
}));
</script>

<template>
    <div class="relative w-full">
        <div
            ref="wrap"
            class="w-full overflow-auto"
            @scroll.passive="updateMore"
        >
            <div :style="outer" class="relative">
                <div
                    class="hall-grid absolute top-0 left-0 origin-top-left overflow-hidden rounded-lg border border-line"
                    :style="{
                        width: `${area.w}px`,
                        height: `${area.h}px`,
                        transform: `scale(${scale})`,
                    }"
                >
                    <HallElementView
                        v-for="e in elements"
                        :key="`e${e.id}`"
                        :element="e"
                    />
                    <HallTable
                        v-for="tb in tables"
                        :key="tb.id"
                        :table="tb"
                        :selected="tb.id === selectedId"
                        :picking="picking"
                        :now="now"
                        @select="$emit('select', $event)"
                    />
                </div>
            </div>
        </div>
        <div
            v-if="more.left"
            class="pointer-events-none absolute inset-y-0 left-0 w-8 bg-gradient-to-r from-paper to-transparent"
            aria-hidden="true"
        />
        <div
            v-if="more.right"
            class="pointer-events-none absolute inset-y-0 right-0 w-8 bg-gradient-to-l from-paper to-transparent"
            aria-hidden="true"
        />
    </div>
</template>

<style scoped>
.hall-grid {
    background-color: var(--color-surface);
    background-image: radial-gradient(
        circle,
        var(--color-line) 1px,
        transparent 1.2px
    );
    background-size: 20px 20px;
}
</style>
