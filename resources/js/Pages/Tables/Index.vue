<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Btn from '@/Components/Btn.vue';
import Badge from '@/Components/Badge.vue';
import Field from '@/Components/Field.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import Icon from '@/Components/Icon.vue';
import { useI18n } from '@/i18n';
import Select from '@/Components/Select.vue';

const props = defineProps({
    tables: { type: Array, default: () => [] },
    halls: { type: Array, default: () => [] },
});

const { t, loc } = useI18n();
const editing = ref(null);
const form = useForm({
    number: '',
    hall_id: props.halls[0]?.id ?? null,
    seats: 4,
    is_active: true,
});
const qr = ref({});

// По залам, внутри — по номеру как числу: «9» перед «10».
const byNumber = (a, b) =>
    a.number.localeCompare(b.number, undefined, { numeric: true });
const groups = computed(() => {
    const list = props.halls
        .map((h) => ({
            key: h.id,
            name: loc(h, 'name'),
            tables: props.tables.filter((tb) => tb.hall_id === h.id),
        }))
        .filter((g) => g.tables.length);
    const orphans = props.tables.filter(
        (tb) => !props.halls.some((h) => h.id === tb.hall_id),
    );
    if (orphans.length) list.push({ key: 'none', name: '—', tables: orphans });
    return list.map((g) => ({ ...g, tables: [...g.tables].sort(byNumber) }));
});

// QR, который с телефона гостя не откроется: адрес сервера задан как localhost.
const qrHost = computed(() => {
    try {
        return new URL(props.tables[0]?.qr_url).host;
    } catch {
        return null;
    }
});
const qrHostLocal = computed(() =>
    /^(localhost|127\.|0\.0\.0\.0|\[::1\])/.test(qrHost.value ?? ''),
);
const shortUrl = (url) => url.replace(/^https?:\/\//, '');

async function renderQr() {
    const entries = await Promise.all(
        props.tables.map(async (tb) => [
            tb.id,
            await QRCode.toDataURL(tb.qr_url, {
                margin: 1,
                width: 240,
                color: { dark: '#1D2420', light: '#FFFFFF' },
            }),
        ]),
    );
    qr.value = Object.fromEntries(entries);
}
onMounted(renderQr);
watch(() => props.tables, renderQr);

function open(table = null) {
    editing.value = table ?? 'new';
    form.clearErrors();
    form.number = table?.number ?? '';
    form.hall_id = table?.hall_id ?? props.halls[0]?.id ?? null;
    form.seats = table?.seats ?? 4;
    form.is_active = table?.is_active ?? true;
}

function save() {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
    };
    if (editing.value === 'new') form.post(route('tables.store'), opts);
    else form.put(route('tables.update', editing.value.id), opts);
}

// PNG для печати: карточка с названием ресторана, крупным QR и номером стола.
const page = usePage();
const FONTS = {
    name: (px) => `italic ${px}px Spectral, Georgia, serif`,
    table: (px) => `600 ${px}px Geologica, Arial, sans-serif`,
    hint: (px) => `${px}px Onest, Arial, sans-serif`,
};
// Длинную строку (туркменский длиннее) уменьшаем, чтобы влезла в поля карточки.
function fitText(c, text, font, size, maxWidth, x, y) {
    let px = size;
    c.font = font(px);
    while (px > 16 && c.measureText(text).width > maxWidth) {
        px -= 2;
        c.font = font(px);
    }
    c.fillText(text, x, y);
}
async function download(table) {
    const W = 1200;
    const H = 1500;
    const QR = 900;
    // Шрифты интерфейса могли ещё не загрузиться — без них canvas рисует системным.
    await Promise.all(
        [FONTS.name(56), FONTS.table(110), FONTS.hint(40)].map((f) =>
            document.fonts.load(f).catch(() => null),
        ),
    );
    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const c = canvas.getContext('2d');
    c.fillStyle = '#FFFFFF';
    c.fillRect(0, 0, W, H);
    c.fillStyle = '#1D2420';
    c.textAlign = 'center';
    fitText(
        c,
        page.props.app?.restaurant_name ?? '',
        FONTS.name,
        56,
        W - 160,
        W / 2,
        140,
    );
    const qrCanvas = document.createElement('canvas');
    await QRCode.toCanvas(qrCanvas, table.qr_url, {
        margin: 1,
        width: QR,
        color: { dark: '#1D2420', light: '#FFFFFF' },
    });
    c.drawImage(qrCanvas, (W - QR) / 2, 210);
    fitText(
        c,
        `${t('tables.table')} ${table.number}`,
        FONTS.table,
        110,
        W - 160,
        W / 2,
        1270,
    );
    c.fillStyle = '#4A524D';
    fitText(c, t('tables.scan_hint'), FONTS.hint, 40, W - 160, W / 2, 1360);

    const a = document.createElement('a');
    a.href = canvas.toDataURL('image/png');
    a.download = `stol-${table.number}.png`;
    a.click();
}

// Ошибка действия (стол занят и т. п.) — прямо в карточке стола.
const cardErrors = ref({});
const failed = (table) => (errors) => {
    cardErrors.value = {
        ...cardErrors.value,
        [table.id]: Object.values(errors)[0],
    };
};

function regenerate(table) {
    if (confirm(t('tables.confirm_regenerate', { n: table.number }))) {
        router.post(
            route('tables.regenerate', table.id),
            {},
            { preserveScroll: true, onError: failed(table) },
        );
    }
}

function remove(table) {
    if (confirm(t('tables.confirm_delete', { n: table.number }))) {
        router.delete(route('tables.destroy', table.id), {
            preserveScroll: true,
            onError: failed(table),
        });
    }
}
</script>

<template>
    <AdminLayout :title="t('nav.tables')">
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1
                        class="text-[32px] leading-[38px] font-semibold tracking-tight"
                    >
                        {{ t('nav.tables') }}
                    </h1>
                    <p class="mt-1 text-sm text-ink-2">
                        {{ t('tables.hint') }}
                    </p>
                </div>
                <div class="flex gap-2">
                    <Btn variant="secondary" :href="route('tables.print')"
                        ><Icon name="print" />{{ t('tables.print_all') }}</Btn
                    >
                    <Btn @click="open()"
                        ><Icon name="plus" />{{ t('tables.add') }}</Btn
                    >
                </div>
            </div>

            <div
                v-if="qrHostLocal"
                class="rounded-lg border border-danger bg-danger-soft px-4 py-3 text-sm"
                role="alert"
            >
                <p class="font-semibold">
                    {{ t('tables.local_host_title', { host: qrHost }) }}
                </p>
                <p class="mt-1 text-ink-2">{{ t('tables.local_host_hint') }}</p>
            </div>

            <section
                v-for="group in groups"
                :key="group.key"
                class="flex flex-col gap-3"
            >
                <h2 class="flex items-baseline gap-2 text-lg font-semibold">
                    {{ group.name }}
                    <span class="font-mono text-xs font-normal text-ink-3">{{
                        group.tables.length
                    }}</span>
                </h2>
                <div
                    class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4"
                >
                    <article
                        v-for="table in group.tables"
                        :key="table.id"
                        class="flex flex-col gap-3 rounded-lg border border-line bg-surface p-4"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex flex-col">
                                <span class="text-2xl font-semibold"
                                    >{{ t('tables.table') }}
                                    {{ table.number }}</span
                                >
                                <span class="text-xs text-ink-3"
                                    >{{ table.seats }}
                                    {{ t('tables.seats_short') }}</span
                                >
                            </div>
                            <Badge v-if="table.busy" tone="brand">{{
                                t('tables.busy')
                            }}</Badge>
                            <Badge v-else-if="!table.is_active" tone="muted">{{
                                t('tables.off')
                            }}</Badge>
                        </div>
                        <div
                            class="flex flex-col items-center gap-1.5"
                            :class="!table.is_active ? 'opacity-40' : ''"
                        >
                            <img
                                v-if="qr[table.id]"
                                :src="qr[table.id]"
                                :alt="`QR ${t('tables.table')} ${table.number}`"
                                class="size-36 rounded-xs border border-line"
                            />
                            <span
                                v-else
                                class="size-36 animate-pulse rounded-xs bg-surface-2"
                            />
                            <span
                                class="max-w-full truncate font-mono text-[11px] text-ink-3"
                                :title="table.qr_url"
                                >{{ shortUrl(table.qr_url) }}</span
                            >
                        </div>
                        <p v-if="!table.is_active" class="text-xs text-ink-2">
                            {{ t('tables.off_hint') }}
                        </p>
                        <div class="grid grid-cols-2 gap-2">
                            <Btn
                                variant="secondary"
                                size="sm"
                                :disabled="!table.is_active || !qr[table.id]"
                                :title="t('tables.png_hint')"
                                @click="download(table)"
                                ><Icon name="download" :size="15" />PNG</Btn
                            >
                            <Btn
                                variant="secondary"
                                size="sm"
                                :disabled="!table.is_active"
                                :title="t('tables.pdf_hint')"
                                :href="
                                    table.is_active
                                        ? route('tables.print', {
                                              table: table.id,
                                              auto: 1,
                                          })
                                        : undefined
                                "
                                ><Icon name="print" :size="15" />PDF</Btn
                            >
                            <Btn variant="ghost" size="sm" @click="open(table)"
                                ><Icon name="edit" :size="15" />{{
                                    t('common.edit')
                                }}</Btn
                            >
                            <Btn
                                variant="ghost"
                                size="sm"
                                @click="regenerate(table)"
                                ><Icon name="qr" :size="15" />{{
                                    t('tables.regenerate')
                                }}</Btn
                            >
                        </div>
                        <p
                            v-if="cardErrors[table.id]"
                            class="text-xs text-danger"
                            role="alert"
                        >
                            {{ cardErrors[table.id] }}
                        </p>
                        <div
                            class="mt-auto flex items-center justify-between gap-2 border-t border-line pt-3"
                        >
                            <button
                                type="button"
                                class="text-xs text-danger underline-offset-4 hover:underline disabled:cursor-not-allowed disabled:text-ink-3 disabled:no-underline"
                                :disabled="table.busy"
                                :aria-describedby="
                                    table.busy ? `busy-${table.id}` : undefined
                                "
                                @click="remove(table)"
                            >
                                {{ t('common.delete') }}
                            </button>
                            <span
                                v-if="table.busy"
                                :id="`busy-${table.id}`"
                                class="text-right text-xs text-ink-3"
                                >{{ t('tables.busy_delete_hint') }}</span
                            >
                        </div>
                    </article>
                </div>
            </section>
            <p
                v-if="!tables.length"
                class="rounded-lg border border-dashed border-ink-3 bg-surface p-8 text-center text-sm text-ink-2"
            >
                {{ t('tables.empty') }}
            </p>
        </div>

        <Modal
            :show="editing !== null"
            :title="editing === 'new' ? t('tables.add') : t('tables.edit')"
            width="max-w-md"
            @close="editing = null"
        >
            <form
                id="table-form"
                class="grid grid-cols-2 gap-4"
                @submit.prevent="save"
            >
                <Field
                    :label="t('tables.number')"
                    for="t-n"
                    :error="form.errors.number"
                    ><TextInput
                        id="t-n"
                        v-model="form.number"
                        mono
                        :placeholder="t('tables.number_ph')"
                        maxlength="16"
                        autocomplete="off"
                /></Field>
                <Field
                    :label="t('tables.seats')"
                    for="t-s"
                    :error="form.errors.seats"
                    ><TextInput
                        id="t-s"
                        v-model="form.seats"
                        type="number"
                        min="1"
                        mono
                        :placeholder="t('tables.seats_ph')"
                        max="50"
                        inputmode="numeric"
                /></Field>
                <div class="col-span-2">
                    <Field
                        :label="t('tables.hall')"
                        for="t-h"
                        :error="form.errors.hall_id"
                        ><Select id="t-h" v-model="form.hall_id">
                            <option
                                v-for="h in halls"
                                :key="h.id"
                                :value="h.id"
                            >
                                {{ loc(h, 'name') }}
                            </option>
                        </Select></Field
                    >
                </div>
                <label class="col-span-2 flex items-center gap-2 text-sm"
                    ><input
                        v-model="form.is_active"
                        type="checkbox"
                        class="size-4 accent-[var(--color-brand)]"
                    />{{ t('tables.active') }}</label
                >
            </form>
            <template #footer>
                <Btn variant="ghost" @click="editing = null">{{
                    t('common.cancel')
                }}</Btn>
                <Btn
                    type="submit"
                    form="table-form"
                    :loading="form.processing"
                    >{{ t('common.save') }}</Btn
                >
            </template>
        </Modal>
    </AdminLayout>
</template>
