<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import { useI18n } from '@/i18n';
import { money } from '@/utils/format';

/*
 * Гость меняет свою отправку, пока официант её не принял:
 * количество, комментарий или отмена целиком.
 */
const props = defineProps({
    token: { type: String, required: true },
    // Отправка в том виде, в каком гость её открыл.
    batch: { type: Object, required: true },
    // Официант принял отправку, пока экран был открыт.
    locked: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'saved', 'stale']);

const { t, loc } = useI18n();

const quantities = ref(
    Object.fromEntries(props.batch.items.map((i) => [i.id, i.quantity])),
);
const comment = ref(props.batch.comment ?? '');
const saving = ref(false);
const error = ref('');
const confirming = ref(false);

const total = computed(() =>
    props.batch.items.reduce(
        (sum, i) => sum + i.price * quantities.value[i.id],
        0,
    ),
);
const changed = computed(
    () =>
        comment.value.trim() !== (props.batch.comment ?? '') ||
        props.batch.items.some((i) => quantities.value[i.id] !== i.quantity),
);
const empty = computed(() =>
    props.batch.items.every((i) => quantities.value[i.id] === 0),
);

// Блюдо в стопе или подорожало — вернуть можно только то, что уже заказано.
const canAdd = (item) =>
    quantities.value[item.id] <
    (item.can_increase ? 30 : Math.min(item.quantity, 30));

function step(item, delta) {
    quantities.value = {
        ...quantities.value,
        [item.id]: quantities.value[item.id] + delta,
    };
    confirming.value = false;
}

async function save(values = quantities.value) {
    if (saving.value || props.locked) return;
    saving.value = true;
    error.value = '';
    try {
        const { data } = await axios.put(
            route('guest.order.update', [props.token, props.batch.batch]),
            {
                items: props.batch.items.map((i) => ({
                    id: i.id,
                    quantity: values[i.id],
                })),
                comment: comment.value.trim() || null,
            },
        );
        emit('saved', data);
    } catch (e) {
        if ([409, 422].includes(e.response?.status)) {
            error.value = e.response.data.message;
            emit('stale');
        } else {
            error.value = e.response
                ? t('guest.edit_error')
                : t('guest.edit_offline');
        }
    } finally {
        saving.value = false;
    }
}

function cancelAll() {
    if (!confirming.value) {
        confirming.value = true;
        return;
    }
    save(Object.fromEntries(props.batch.items.map((i) => [i.id, 0])));
}
</script>

<template>
    <div
        class="fixed inset-0 z-40 flex flex-col bg-g-bg"
        role="dialog"
        aria-modal="true"
        :aria-label="t('guest.edit_title')"
    >
        <header class="border-b border-g-line">
            <div class="mx-auto flex max-w-xl items-center px-4 py-3">
                <button
                    type="button"
                    class="flex h-10 items-center rounded-xl border border-g-line bg-g-card px-4 text-[15px] font-medium transition active:scale-[0.97]"
                    @click="emit('close')"
                >
                    ← {{ t('guest.edit_back') }}
                </button>
            </div>
        </header>

        <div class="flex-1 overflow-y-auto">
            <div class="mx-auto flex max-w-xl flex-col gap-4 px-4 pt-6 pb-6">
                <h2 class="px-1 font-serif text-[32px] leading-9 font-semibold">
                    {{ t('guest.edit_title') }}
                </h2>

                <p
                    v-if="locked"
                    role="alert"
                    class="rounded-2xl border border-g-accent/50 bg-g-card p-4 font-semibold text-g-accent-dark"
                >
                    {{ t('guest.edit_locked') }}
                </p>

                <article
                    v-for="i in batch.items"
                    :key="i.id"
                    class="flex flex-col gap-3 rounded-2xl border border-g-line bg-g-card p-4 pl-5"
                >
                    <div class="flex flex-col gap-0.5">
                        <h3
                            class="font-serif text-[22px] leading-[26px] font-semibold"
                            :class="
                                quantities[i.id]
                                    ? ''
                                    : 'text-g-muted line-through'
                            "
                        >
                            {{ loc(i, 'name') }}
                        </h3>
                        <span class="text-[15px] text-g-muted num">{{
                            money(i.price, true)
                        }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <span
                            v-if="quantities[i.id]"
                            class="text-[20px] font-bold whitespace-nowrap text-g-accent num"
                            >{{ money(quantities[i.id] * i.price, true) }}</span
                        >
                        <span v-else class="text-[15px] text-g-muted">{{
                            t('guest.edit_removed')
                        }}</span>
                        <div
                            class="flex h-12 items-center rounded-xl bg-g-ink p-1 text-g-bg"
                        >
                            <button
                                type="button"
                                class="flex h-10 w-11 items-center justify-center rounded-lg bg-white/10 text-xl active:bg-white/20 disabled:opacity-30"
                                :aria-label="t('guest.less')"
                                :disabled="locked || !quantities[i.id]"
                                @click="step(i, -1)"
                            >
                                −
                            </button>
                            <span
                                class="w-9 text-center font-semibold num"
                                aria-live="polite"
                                >{{ quantities[i.id] }}</span
                            >
                            <button
                                type="button"
                                class="flex h-10 w-11 items-center justify-center rounded-lg bg-white/10 text-xl active:bg-white/20 disabled:opacity-30"
                                :aria-label="t('guest.more')"
                                :disabled="locked || !canAdd(i)"
                                @click="step(i, 1)"
                            >
                                +
                            </button>
                        </div>
                    </div>
                </article>

                <label class="mt-2 flex flex-col gap-2">
                    <span class="px-1 text-[15px] font-semibold">{{
                        t('guest.comment')
                    }}</span>
                    <textarea
                        v-model="comment"
                        rows="3"
                        maxlength="250"
                        :disabled="locked"
                        class="resize-none rounded-2xl border border-g-line bg-g-card px-4 py-3.5 text-base leading-6 outline-none placeholder:text-g-muted/70 focus:outline-2 focus:outline-offset-0 focus:outline-g-accent disabled:opacity-50"
                        :placeholder="t('guest.comment_ph')"
                    />
                </label>

                <button
                    v-if="!locked && !empty"
                    type="button"
                    class="h-12 rounded-xl border text-[15px] font-semibold text-g-accent-dark transition active:scale-[0.98] disabled:opacity-50"
                    :class="
                        confirming
                            ? 'border-g-accent-dark bg-g-card'
                            : 'border-transparent'
                    "
                    :disabled="saving"
                    @click="cancelAll"
                >
                    {{
                        confirming
                            ? t('guest.edit_cancel_confirm')
                            : t('guest.edit_cancel_order')
                    }}
                </button>

                <p
                    v-if="error"
                    class="px-1 text-sm text-g-accent-dark"
                    role="alert"
                >
                    {{ error }}
                </p>
            </div>
        </div>

        <footer class="border-t border-g-line bg-g-card">
            <div
                class="mx-auto flex max-w-xl flex-col gap-3 px-4 pt-4 pb-[max(env(safe-area-inset-bottom),16px)]"
            >
                <div class="flex items-baseline justify-between px-1">
                    <span class="text-[17px]">{{ t('guest.total') }}</span
                    ><span class="text-[28px] leading-8 font-bold num">{{
                        money(total, true)
                    }}</span>
                </div>
                <button
                    type="button"
                    class="h-14 rounded-xl bg-g-accent text-[17px] font-semibold text-white transition active:scale-[0.98] active:bg-g-accent-dark disabled:opacity-50"
                    :disabled="locked || saving || !changed"
                    @click="save()"
                >
                    {{
                        saving
                            ? t('guest.sending')
                            : empty
                              ? t('guest.edit_cancel_order')
                              : t('guest.edit_save')
                    }}
                </button>
            </div>
        </footer>
    </div>
</template>
