<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';
import { useI18n } from '@/i18n';

/* «Позвать официанта»: принести счёт или другая просьба. */
const props = defineProps({
    token: { type: String, required: true },
    // Просьбы, которые официант ещё не выполнил: { type, comment }.
    calls: { type: Array, default: () => [] },
    billRequested: { type: Boolean, default: false },
});
const emit = defineEmits(['sent']);

const { t } = useI18n();

const open = ref(false);
const type = ref('bill');
const comment = ref('');
const sending = ref(false);
const error = ref('');

const types = computed(() =>
    props.billRequested ? ['other'] : ['bill', 'other'],
);

function show() {
    type.value = types.value[0];
    error.value = '';
    open.value = true;
}

async function send() {
    if (sending.value) return;
    sending.value = true;
    error.value = '';
    try {
        await axios.post(route('guest.order.call', props.token), {
            // Пока форма была открыта, счёт мог запросить официант.
            type: types.value.includes(type.value) ? type.value : 'other',
            comment: comment.value.trim() || null,
        });
        open.value = false;
        comment.value = '';
        emit('sent');
    } catch (e) {
        if (!e.response) error.value = t('guest.call_offline');
        else if (e.response.status === 429) error.value = t('guest.call_wait');
        else if ([409, 422].includes(e.response.status))
            error.value = e.response.data.message;
        else error.value = t('guest.call_error');
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            v-if="calls.length"
            role="status"
            class="flex flex-col gap-1 rounded-2xl border border-g-accent/50 bg-g-card px-5 py-4"
        >
            <span class="text-[17px] font-semibold text-g-accent">{{
                t('guest.call_sent')
            }}</span>
            <span
                v-for="c in calls"
                :key="c.type"
                class="text-[15px] text-g-muted"
            >
                {{ t(`guest.call_${c.type}`)
                }}<template v-if="c.comment"> — «{{ c.comment }}»</template>
            </span>
        </div>

        <p
            v-if="billRequested"
            class="px-1 text-center text-[15px] text-g-muted"
        >
            {{ t('guest.call_bill_requested') }}
        </p>

        <button
            v-if="!open"
            type="button"
            class="h-14 rounded-xl bg-g-accent text-[17px] font-semibold text-white shadow-[0_10px_24px_-10px_rgba(126,53,25,0.6)] transition active:scale-[0.98] active:bg-g-accent-dark"
            @click="show"
        >
            {{ t('guest.call_waiter') }}
        </button>

        <form
            v-else
            class="flex flex-col gap-4 rounded-2xl border border-g-line bg-g-card p-4"
            @submit.prevent="send"
        >
            <span class="px-1 text-[17px] font-semibold">{{
                t('guest.call_title')
            }}</span>
            <div role="radiogroup" class="flex gap-2">
                <button
                    v-for="option in types"
                    :key="option"
                    type="button"
                    role="radio"
                    :aria-checked="type === option"
                    class="min-h-12 flex-1 rounded-xl px-3 text-[15px] font-medium transition"
                    :class="
                        type === option
                            ? 'border-2 border-g-accent bg-g-bg text-g-ink'
                            : 'border border-g-line text-g-muted'
                    "
                    @click="type = option"
                >
                    {{ t(`guest.call_${option}`) }}
                </button>
            </div>
            <textarea
                v-model="comment"
                rows="2"
                maxlength="200"
                class="resize-none rounded-xl border border-g-line bg-g-bg px-4 py-3 text-base leading-6 outline-none placeholder:text-g-muted/70 focus:outline-2 focus:outline-offset-0 focus:outline-g-accent"
                :aria-label="t('guest.call_comment')"
                :placeholder="t(`guest.call_${type}_ph`)"
            />
            <p
                v-if="error"
                class="px-1 text-sm text-g-accent-dark"
                role="alert"
            >
                {{ error }}
            </p>
            <div class="grid grid-cols-[auto_1fr] gap-2">
                <button
                    type="button"
                    class="h-12 rounded-xl border border-g-line px-5 text-[15px] font-medium"
                    @click="open = false"
                >
                    {{ t('guest.call_close') }}
                </button>
                <button
                    type="submit"
                    class="h-12 rounded-xl bg-g-accent text-base font-semibold text-white transition active:scale-[0.98] active:bg-g-accent-dark disabled:opacity-50"
                    :disabled="sending"
                >
                    {{ sending ? t('guest.sending') : t('guest.call_send') }}
                </button>
            </div>
        </form>
    </div>
</template>
