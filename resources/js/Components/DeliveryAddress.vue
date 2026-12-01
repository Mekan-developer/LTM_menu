<script setup>
// Подробности адреса из приложения клиента: подъезд, этаж, квартира, ориентир, сдача и точка на карте.
import { computed } from 'vue';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';
import { money } from '@/utils/format';

const props = defineProps({
    delivery: { type: Object, required: true },
});
const { t } = useI18n();

const parts = computed(() =>
    ['entrance', 'floor', 'apartment']
        .filter((key) => props.delivery[key])
        .map((key) => t(`delivery.${key}_n`, { n: props.delivery[key] }))
        .join(' · '),
);
// geo: открывает навигатор или карты на телефоне курьера.
const mapUrl = computed(() => {
    const { latitude, longitude } = props.delivery;
    if (latitude === null || longitude === null) return null;
    if (latitude === undefined || longitude === undefined) return null;
    return `geo:${latitude},${longitude}?q=${latitude},${longitude}`;
});
</script>

<template>
    <div
        v-if="parts || delivery.landmark || delivery.change_from || mapUrl"
        class="flex flex-col items-start gap-0.5 text-sm text-ink-2"
    >
        <span v-if="parts">{{ parts }}</span>
        <span v-if="delivery.landmark">{{
            t('delivery.landmark_v', { v: delivery.landmark })
        }}</span>
        <span v-if="delivery.change_from" class="font-medium text-ink">{{
            t('delivery.change_from', {
                sum: money(delivery.change_from, true),
            })
        }}</span>
        <a
            v-if="mapUrl"
            :href="mapUrl"
            class="inline-flex items-center gap-1.5 py-1 font-medium underline underline-offset-2"
            ><Icon name="pin" :size="14" />{{ t('delivery.open_navigator') }}</a
        >
    </div>
</template>
