<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { useUnsavedGuard } from '@/composables/useUnsavedGuard';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Btn from '@/Components/Btn.vue';
import Field from '@/Components/Field.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';

const props = defineProps({
    roles: { type: Array, default: () => [] },
    permissions: { type: Array, default: () => [] },
    discountLimit: { type: Number, default: null },
});

const { t, loc } = useI18n();

// Права, бесполезные без другого: удаление — кнопка на странице «Все заказы», экспорт — на странице «Гости».
const REQUIRES = { delete_orders: 'orders', export_guests: 'guests' };

const permLabel = (key) =>
    key === 'discount_up_to_k' && props.discountLimit
        ? t('roles.discount_up_to', { k: props.discountLimit })
        : t(`perm.${key}`);

/** Галочка с учётом связей: включили зависимое — включается основное; сняли основное — снимается зависимое. */
function flip(set, key) {
    if (set.has(key)) {
        set.delete(key);
        Object.entries(REQUIRES).forEach(([dep, base]) => {
            if (base === key) set.delete(dep);
        });
    } else {
        set.add(key);
        if (REQUIRES[key]) set.add(REQUIRES[key]);
    }
}

// Локальная копия матрицы: галочки сохраняются по кнопке у каждой роли.
const matrix = reactive({});
const dirty = ref(new Set());

// Страница не перезагружается после создания, переименования или удаления роли —
// сверяем матрицу с сервером, не трогая несохранённые галочки.
watch(
    () => props.roles,
    (roles) => {
        const ids = new Set(roles.map((r) => r.id));
        roles.forEach((r) => {
            if (!matrix[r.id] || !dirty.value.has(r.id)) {
                matrix[r.id] = new Set(r.permissions);
            }
        });
        Object.keys(matrix).forEach((id) => {
            if (!ids.has(Number(id))) delete matrix[id];
        });
        dirty.value = new Set([...dirty.value].filter((id) => ids.has(id)));
    },
    { immediate: true },
);

const groups = computed(() =>
    ['areas', 'operations', 'management', 'control']
        .map((g) => ({
            key: g,
            items: props.permissions.filter((p) => p.group === g),
        }))
        .filter((g) => g.items.length),
);

function toggle(role, key) {
    if (role.is_owner) return;
    flip(matrix[role.id], key);
    dirty.value = new Set(dirty.value).add(role.id);
}

const saving = ref(null);
function save(role) {
    router.put(
        route('roles.update', role.id),
        {
            name_tm: role.name_tm,
            name_ru: role.name_ru,
            permissions: [...matrix[role.id]],
        },
        {
            preserveScroll: true,
            onStart: () => (saving.value = role.id),
            onFinish: () => (saving.value = null),
            onSuccess: () => {
                const d = new Set(dirty.value);
                d.delete(role.id);
                dirty.value = d;
            },
        },
    );
}

// Несохранённые галочки не теряются молча при уходе со страницы.
useUnsavedGuard(
    () => dirty.value.size > 0,
    () => t('roles.unsaved'),
);

const deleting = ref(null);
const deleteError = ref('');
function openDelete(role) {
    deleting.value = role;
    deleteError.value = '';
}
function remove() {
    router.delete(route('roles.destroy', deleting.value.id), {
        preserveScroll: true,
        onSuccess: () => (deleting.value = null),
        onError: (errors) => (deleteError.value = errors.role ?? ''),
    });
}

// Одно окно: новая роль (название + права) или переименование своей роли.
const modal = ref(null); // null | 'create' | role
const form = useForm({ name_tm: '', name_ru: '', permissions: [] });
function openCreate() {
    form.reset();
    form.clearErrors();
    modal.value = 'create';
}
function openRename(role) {
    form.clearErrors();
    form.name_tm = role.name_tm;
    form.name_ru = role.name_ru;
    // Переименование не сохраняет попутно несохранённые галочки — только то, что уже на сервере.
    form.permissions = [...role.permissions];
    modal.value = role;
}
function flipNew(key) {
    const set = new Set(form.permissions);
    flip(set, key);
    form.permissions = [...set];
}
const close = () => (modal.value = null);
function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            close();
            form.reset();
        },
    };
    if (modal.value === 'create') form.post(route('roles.store'), options);
    else form.put(route('roles.update', modal.value.id), options);
}
</script>

<template>
    <AdminLayout :title="t('nav.roles')">
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1
                        class="text-[32px] leading-[38px] font-semibold tracking-tight"
                    >
                        {{ t('nav.roles') }}
                    </h1>
                    <p class="mt-1 text-sm text-ink-2">{{ t('roles.hint') }}</p>
                </div>
                <Btn @click="openCreate"
                    ><Icon name="plus" />{{ t('roles.add') }}</Btn
                >
            </div>

            <div
                class="overflow-x-auto rounded-lg border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-line">
                            <th
                                class="sticky left-0 z-10 min-w-56 bg-surface px-4 py-3 text-left text-xs font-medium text-ink-2"
                            >
                                {{ t('roles.permission') }}
                            </th>
                            <th
                                v-for="role in roles"
                                :key="role.id"
                                class="min-w-32 px-3 py-3 text-center align-bottom"
                            >
                                <div class="flex flex-col items-center gap-1.5">
                                    <button
                                        v-if="!role.is_system"
                                        type="button"
                                        class="inline-flex items-center gap-1 text-[13px] font-semibold hover:underline"
                                        :aria-label="`${t('roles.rename')}: ${loc(role, 'name')}`"
                                        @click="openRename(role)"
                                    >
                                        {{ loc(role, 'name') }}
                                        <Icon
                                            name="edit"
                                            class="size-3 text-ink-3"
                                        />
                                    </button>
                                    <span
                                        v-else
                                        class="text-[13px] font-semibold"
                                        >{{ loc(role, 'name') }}</span
                                    >
                                    <span
                                        class="font-mono text-[11px] text-ink-3"
                                        >{{ role.users_count }}
                                        {{ t('roles.people') }}</span
                                    >
                                    <Btn
                                        v-if="dirty.has(role.id)"
                                        size="sm"
                                        :loading="saving === role.id"
                                        @click="save(role)"
                                        >{{ t('common.save') }}</Btn
                                    >
                                    <button
                                        v-else-if="
                                            !role.is_system && !role.users_count
                                        "
                                        type="button"
                                        class="text-[11px] text-danger hover:underline"
                                        @click="openDelete(role)"
                                    >
                                        {{ t('common.delete') }}
                                    </button>
                                </div>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="group in groups" :key="group.key">
                            <tr>
                                <td
                                    :colspan="roles.length + 1"
                                    class="bg-surface-2 px-4 py-1.5 font-mono text-[10px] tracking-[0.08em] text-ink-3 uppercase"
                                >
                                    <!-- Подпись группы остаётся видна, когда таблицу прокрутили вбок. -->
                                    <span class="sticky left-4">{{
                                        t(`perm_group.${group.key}`)
                                    }}</span>
                                </td>
                            </tr>
                            <tr
                                v-for="p in group.items"
                                :key="p.key"
                                class="h-11 border-t border-line"
                            >
                                <td class="sticky left-0 bg-surface px-4">
                                    {{ permLabel(p.key) }}
                                    <span
                                        v-if="REQUIRES[p.key]"
                                        class="block text-[11px] text-ink-3"
                                        >{{
                                            t('roles.requires', {
                                                name: permLabel(
                                                    REQUIRES[p.key],
                                                ),
                                            })
                                        }}</span
                                    >
                                </td>
                                <td
                                    v-for="role in roles"
                                    :key="role.id"
                                    class="text-center"
                                >
                                    <input
                                        type="checkbox"
                                        class="size-[18px] accent-[var(--color-brand)]"
                                        :checked="matrix[role.id].has(p.key)"
                                        :disabled="role.is_owner"
                                        :aria-label="`${loc(role, 'name')}: ${permLabel(p.key)}`"
                                        @change="toggle(role, p.key)"
                                    />
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <p class="text-xs text-ink-3">{{ t('roles.owner_note') }}</p>
        </div>

        <Modal
            :show="modal !== null"
            :title="modal === 'create' ? t('roles.add') : t('roles.rename')"
            @close="close"
        >
            <form
                id="role-form"
                class="flex flex-col gap-4"
                @submit.prevent="submit"
            >
                <Field
                    :label="t('menu.name_tm')"
                    for="r-tm"
                    :error="form.errors.name_tm"
                    ><TextInput
                        id="r-tm"
                        v-model="form.name_tm"
                        :placeholder="t('roles.name_ph')"
                        maxlength="80"
                        autocomplete="off"
                /></Field>
                <Field
                    :label="t('menu.name_ru')"
                    for="r-ru"
                    :error="form.errors.name_ru"
                    ><TextInput
                        id="r-ru"
                        v-model="form.name_ru"
                        :placeholder="t('roles.name_ph')"
                        maxlength="80"
                        autocomplete="off"
                /></Field>
                <div v-if="modal === 'create'" class="flex flex-col gap-3">
                    <fieldset
                        v-for="group in groups"
                        :key="group.key"
                        class="flex flex-col gap-2"
                    >
                        <legend
                            class="mb-1 font-mono text-[10px] tracking-[0.08em] text-ink-3 uppercase"
                        >
                            {{ t(`perm_group.${group.key}`) }}
                        </legend>
                        <label
                            v-for="p in group.items"
                            :key="p.key"
                            class="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                :checked="form.permissions.includes(p.key)"
                                class="size-4 accent-[var(--color-brand)]"
                                @change="flipNew(p.key)"
                            />{{ permLabel(p.key) }}
                        </label>
                    </fieldset>
                </div>
            </form>
            <template #footer>
                <Btn variant="ghost" @click="close">{{
                    t('common.cancel')
                }}</Btn>
                <Btn
                    type="submit"
                    form="role-form"
                    :loading="form.processing"
                    >{{ t('common.save') }}</Btn
                >
            </template>
        </Modal>

        <Modal
            :show="deleting !== null"
            :title="t('common.delete')"
            @close="deleting = null"
        >
            <p v-if="deleting" class="text-sm">
                {{ t('roles.confirm_delete', { name: loc(deleting, 'name') }) }}
            </p>
            <p v-if="deleteError" class="mt-3 text-sm text-danger" role="alert">
                {{ deleteError }}
            </p>
            <template #footer>
                <Btn variant="ghost" @click="deleting = null">{{
                    t('common.cancel')
                }}</Btn>
                <Btn variant="danger" @click="remove">{{
                    t('common.delete')
                }}</Btn>
            </template>
        </Modal>
    </AdminLayout>
</template>
