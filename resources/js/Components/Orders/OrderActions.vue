<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Btn from '@/Components/Btn.vue';
import Field from '@/Components/Field.vue';
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';
import { useI18n } from '@/i18n';

/* Удалить в корзину, вернуть в работу, восстановить, удалить окончательно. */
const props = defineProps({
    order: { type: Object, required: true },
    // Что разрешено вошедшему: { delete, reopen, purge }.
    abilities: { type: Object, required: true },
});
// removed — заказ ушёл из этого списка; changed — карточку надо перечитать.
const emit = defineEmits(['removed', 'changed']);

const { t } = useI18n();

const canReopen = computed(
    () =>
        !props.order.deleted &&
        props.abilities.reopen &&
        ['paid', 'refunded'].includes(props.order.status),
);
const paid = computed(() => props.order.status === 'paid');

const asking = ref(null); // 'delete' | 'reopen'
const form = useForm({ reason: '' });
function ask(action) {
    form.reset();
    form.clearErrors();
    asking.value = action;
}
function submit() {
    const deleting = asking.value === 'delete';
    const options = {
        preserveScroll: true,
        onSuccess: (page) => {
            // Нет прав или другая ошибка приходит сообщением — карточку не закрываем.
            if (page.props.flash?.error) return;
            asking.value = null;
            emit(deleting ? 'removed' : 'changed');
        },
    };
    if (deleting) form.delete(route('orders.destroy', props.order.id), options);
    else form.post(route('orders.reopen', props.order.id), options);
}

const error = ref('');
const trashOptions = {
    preserveScroll: true,
    onSuccess: () => emit('removed'),
    onError: (errors) => {
        error.value = errors.order ?? '';
    },
};
const restore = () =>
    router.post(route('orders.restore', props.order.id), {}, trashOptions);
function purge() {
    if (!confirm(t('orders.confirm_purge', { n: props.order.id }))) return;
    router.delete(route('orders.purge', props.order.id), trashOptions);
}
</script>

<template>
    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap gap-2">
            <template v-if="order.deleted">
                <Btn v-if="abilities.delete" size="sm" @click="restore">{{
                    t('orders.restore')
                }}</Btn>
                <Btn
                    v-if="abilities.purge"
                    variant="danger"
                    size="sm"
                    @click="purge"
                    >{{ t('orders.purge') }}</Btn
                >
            </template>
            <template v-else>
                <Btn
                    v-if="canReopen"
                    variant="secondary"
                    size="sm"
                    @click="ask('reopen')"
                    >{{ t('orders.reopen') }}</Btn
                >
                <Btn
                    v-if="abilities.delete"
                    variant="danger"
                    size="sm"
                    @click="ask('delete')"
                    >{{ t('orders.delete') }}</Btn
                >
            </template>
        </div>
        <p v-if="error" role="alert" class="text-sm text-danger">
            {{ error }}
        </p>

        <Modal
            :show="asking !== null"
            :title="
                asking
                    ? `${t(`orders.${asking}`)}: ${t('orders.order')} №${order.id}`
                    : ''
            "
            @close="asking = null"
        >
            <form
                id="order-action-form"
                class="flex flex-col gap-3"
                @submit.prevent="submit"
            >
                <p class="text-sm text-ink-2">
                    {{
                        asking === 'delete'
                            ? t('orders.delete_hint')
                            : t('orders.reopen_hint')
                    }}
                </p>
                <p v-if="paid" class="text-sm font-medium text-danger">
                    {{ t('orders.paid_warning') }}
                </p>
                <Field
                    :label="t('shifts.reason')"
                    for="oa-reason"
                    :error="form.errors.reason ?? form.errors.order"
                    :hint="t('cashier.reason_min')"
                >
                    <TextInput
                        id="oa-reason"
                        v-model="form.reason"
                        maxlength="200"
                    />
                </Field>
            </form>
            <template #footer>
                <Btn variant="ghost" @click="asking = null">{{
                    t('common.cancel')
                }}</Btn>
                <Btn
                    type="submit"
                    form="order-action-form"
                    :variant="asking === 'delete' ? 'danger' : 'primary'"
                    :disabled="form.reason.trim().length < 3"
                    :loading="form.processing"
                    >{{ asking ? t(`orders.${asking}`) : '' }}</Btn
                >
            </template>
        </Modal>
    </div>
</template>
