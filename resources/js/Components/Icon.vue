<script setup>
// Линейные иконки 18×18, stroke = currentColor. Без эмодзи.
defineProps({
    name: { type: String, required: true },
    size: { type: Number, default: 18 },
});

const paths = {
    dashboard:
        '<rect x="2" y="2" width="6" height="6"/><rect x="10" y="2" width="6" height="4"/><rect x="10" y="8" width="6" height="8"/><rect x="2" y="10" width="6" height="6"/>',
    menu: '<path d="M3 4h12M3 9h12M3 14h8"/>',
    stop: '<circle cx="9" cy="9" r="6.5"/><path d="M4.5 13.5l9-9"/>',
    tables: '<circle cx="5" cy="5" r="2.5"/><rect x="10" y="2.5" width="6" height="5"/><rect x="2.5" y="10.5" width="13" height="5"/>',
    staff: '<circle cx="9" cy="6" r="3"/><path d="M3 16c0-3.3 2.7-5 6-5s6 1.7 6 5"/>',
    roles: '<path d="M9 2l6 2.5v4.5c0 3.5-2.6 6-6 7-3.4-1-6-3.5-6-7V4.5z"/><path d="M6.5 9l2 2 3.5-3.5"/>',
    settings:
        '<circle cx="9" cy="9" r="2.5"/><path d="M9 1.5v2M9 14.5v2M1.5 9h2M14.5 9h2M3.7 3.7l1.4 1.4M12.9 12.9l1.4 1.4M3.7 14.3l1.4-1.4M12.9 5.1l1.4-1.4"/>',
    log: '<path d="M4 2h10v14H4z"/><path d="M7 6h4M7 9h4M7 12h2"/>',
    waiter: '<rect x="4" y="1.5" width="10" height="15" rx="2"/><path d="M8 13.5h2"/>',
    // Кастрюля с крышкой (раньше рисовался замок).
    kitchen:
        '<path d="M3.5 8h11v4.5a3 3 0 0 1-3 3h-5a3 3 0 0 1-3-3z"/><path d="M2.5 6h13M1.5 10h2M14.5 10h2M7.5 6V4.5h3V6"/>',
    book: '<path d="M9 4.5C7.5 3.4 5.4 3 2.5 3v11c2.9 0 5 .4 6.5 1.5 1.5-1.1 3.6-1.5 6.5-1.5V3c-2.9 0-5 .4-6.5 1.5z"/><path d="M9 4.5v11"/>',
    calc: '<rect x="3.5" y="2" width="11" height="14" rx="1.5"/><path d="M6.5 5.5h5M6.5 9h0M9 9h0M11.5 9h0M6.5 12h0M9 12h0M11.5 12h0"/>',
    basket: '<path d="M2 7.5h14l-1.5 8h-11z"/><path d="M5.5 7.5 8 2.5M12.5 7.5 10 2.5M6.5 10.5V13M9 10.5V13M11.5 10.5V13"/>',
    box: '<path d="M2.5 5.5 9 2.5l6.5 3v7L9 15.5l-6.5-3z"/><path d="M2.5 5.5 9 8.5l6.5-3M9 8.5v7"/>',
    clock: '<circle cx="9" cy="9" r="6.5"/><path d="M9 5.5V9l2.5 1.5"/>',
    calendar_check:
        '<rect x="2.5" y="3.5" width="13" height="12" rx="1.5"/><path d="M2.5 7.5h13M6 2v3M12 2v3M6.5 11.5l1.8 1.8 3.2-3.3"/>',
    cashier:
        '<rect x="2" y="4" width="14" height="10" rx="1"/><path d="M2 8h14"/>',
    logout: '<path d="M7 3H3v12h4"/><path d="M11 6l3 3-3 3M14 9H7"/>',
    plus: '<path d="M9 3v12M3 9h12"/>',
    minus: '<path d="M3 9h12"/>',
    bag: '<path d="M3.5 6.5h11l-1 9h-9z"/><path d="M6.5 6.5V5a2.5 2.5 0 0 1 5 0v1.5"/>',
    pin: '<path d="M9 16s5-4.6 5-8.6a5 5 0 0 0-10 0C4 11.4 9 16 9 16z"/><circle cx="9" cy="7.4" r="1.8"/>',
    phone: '<path d="M4.2 2.5h2.6l1.4 3.6-1.8 1.1a8 8 0 0 0 4.4 4.4l1.1-1.8 3.6 1.4v2.6a1.6 1.6 0 0 1-1.7 1.6C7.6 14.9 3.1 10.4 2.6 4.2a1.6 1.6 0 0 1 1.6-1.7z"/>',
    sun: '<circle cx="9" cy="9" r="3.2"/><path d="M9 1.5v1.8M9 14.7v1.8M1.5 9h1.8M14.7 9h1.8M3.7 3.7L5 5M13 13l1.3 1.3M3.7 14.3L5 13M13 5l1.3-1.3"/>',
    moon: '<path d="M15 10.6A6.5 6.5 0 0 1 7.4 3 6.5 6.5 0 1 0 15 10.6z"/>',
    back: '<path d="M11 3 5 9l6 6"/>',
    check: '<path d="M3.5 9.5 7.5 13.5 14.5 5"/>',
    bell: '<path d="M4.5 12.5V8a4.5 4.5 0 0 1 9 0v4.5l1.5 1.5h-12z"/><path d="M7.5 15.5a1.5 1.5 0 0 0 3 0"/>',
    print: '<path d="M5 6V2h8v4"/><rect x="2" y="6" width="14" height="7" rx="1"/><path d="M5 11h8v5H5z"/>',
    qr: '<rect x="2" y="2" width="5" height="5"/><rect x="11" y="2" width="5" height="5"/><rect x="2" y="11" width="5" height="5"/><path d="M11 11h2v2h-2zM14 14h2v2h-2zM11 15h1M15 11h1"/>',
    trash: '<path d="M3 5h12M7 5V3h4v2M5 5l1 11h6l1-11"/>',
    edit: '<path d="M12 2.5l3.5 3.5L6 15.5H2.5V12z"/>',
    more: '<circle cx="4" cy="9" r="1"/><circle cx="9" cy="9" r="1"/><circle cx="14" cy="9" r="1"/>',
    calendar:
        '<rect x="2.5" y="3.5" width="13" height="12" rx="1.5"/><path d="M2.5 7.5h13M6 2v3M12 2v3"/>',
    guests: '<circle cx="6.5" cy="6" r="2.5"/><path d="M2 15c0-2.6 2-4 4.5-4s4.5 1.4 4.5 4"/><circle cx="12.5" cy="6.5" r="2"/><path d="M12.5 11c2 0 3.5 1.1 3.5 3.3"/>',
    star: '<path d="M9 2.2l2.1 4.3 4.7.7-3.4 3.3.8 4.7L9 13l-4.2 2.2.8-4.7-3.4-3.3 4.7-.7z"/>',
    chart: '<path d="M2.5 15.5h13"/><path d="M4.5 12.5V9M8 12.5V5M11.5 12.5V7.5M15 12.5V3.5"/>',
    search: '<circle cx="8" cy="8" r="5"/><path d="m12 12 3.5 3.5"/>',
    upload: '<path d="M9 12V3M5.5 6.5 9 3l3.5 3.5"/><path d="M3 11.5V15h12v-3.5"/>',
    download:
        '<path d="M9 3v9M5.5 8.5 9 12l3.5-3.5"/><path d="M3 11.5V15h12v-3.5"/>',
    image: '<rect x="2.5" y="3" width="13" height="12" rx="1.5"/><circle cx="6.5" cy="7" r="1.3"/><path d="M15.5 12 11.5 8 4 15"/>',
    excel: '<path d="M4 2h7l3 3v11H4z"/><path d="M11 2v3h3"/><path d="M6.5 9l3 4M9.5 9l-3 4"/>',
    orders: '<path d="M4 2.5h10v13l-1.7-1.2-1.6 1.2L9 14.3l-1.7 1.2-1.6-1.2L4 15.5z"/><path d="M6.5 6h5M6.5 9h5M6.5 12h3"/>',
};
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 18 18"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        v-html="paths[name] ?? ''"
    />
</template>
