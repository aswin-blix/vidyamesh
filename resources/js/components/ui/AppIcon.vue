<template>
    <svg class="vm-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path v-for="(d, i) in paths" :key="i" :d="d" />
    </svg>
</template>

<script>
// A small inline icon set, so no icon font or library is downloaded. Decorative: always aria-hidden.
const ICONS = {
    home: ['M3 10.5 12 3l9 7.5', 'M5 9.5V21h14V9.5', 'M10 21v-6h4v6'],
    shield: ['M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6l-8-3z', 'm9 12 2 2 4-4'],
    user: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M4 21c0-4 3.6-6 8-6s8 2 8 6'],
    users: ['M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', 'M2 21c0-3.5 3-5.5 7-5.5s7 2 7 5.5', 'M16 3.5a4 4 0 0 1 0 7.5', 'M18 15.5c2.4.6 4 2.4 4 5.5'],
    menu: ['M4 6h16', 'M4 12h16', 'M4 18h16'],
    close: ['M6 6l12 12', 'M18 6 6 18'],
    chevronDown: ['m6 9 6 6 6-6'],
    chevronLeft: ['m15 6-6 6 6 6'],
    chevronRight: ['m9 6 6 6-6 6'],
    sortUp: ['m8 14 4-4 4 4'],
    sortDown: ['m8 10 4 4 4-4'],
    sort: ['m8 9 4-4 4 4', 'm8 15 4 4 4-4'],
    search: ['M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14z', 'm20 20-4-4'],
    bell: ['M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2z', 'M10 20a2 2 0 0 0 4 0'],
    logout: ['M15 4h4v16h-4', 'M10 16l4-4-4-4', 'M14 12H4'],
    calendar: ['M4 6h16v15H4z', 'M4 10h16', 'M8 3v4', 'M16 3v4'],
    // A calendar page with a marked day: the school calendar.
    calendarDay: ['M4 6h16v15H4z', 'M4 10h16', 'M8 3v4', 'M16 3v4', 'm12 12.5 1.2 2.3 2.5.4-1.8 1.8.4 2.5-2.3-1.2-2.3 1.2.4-2.5-1.8-1.8 2.5-.4z'],
    upload: ['M12 16V4', 'm7 9 5-5 5 5', 'M4 16v4h16v-4'],
    check: ['m5 12 5 5 9-10'],
    alert: ['M12 3 2 20h20L12 3z', 'M12 10v4', 'M12 17h.01'],
    inbox: ['M3 13h5l2 3h4l2-3h5', 'M5 5h14l2 8v6H3v-6l2-8z'],
    columns: ['M4 4h16v16H4z', 'M10 4v16', 'M16 4v16'],
    download: ['M12 4v12', 'm7 11 5 5 5-5', 'M4 20h16'],
    grid: ['M4 4h7v7H4z', 'M13 4h7v7h-7z', 'M4 13h7v7H4z', 'M13 13h7v7h-7z'],
    swap: ['M7 4 3 8l4 4', 'M3 8h14', 'm17 12 4 4-4 4', 'M21 16H7'],
    file: ['M6 3h8l4 4v14H6z', 'M14 3v4h4', 'M9 12h6', 'M9 16h6'],
    // A bank building: roof, pillars, base.
    bank: ['M3 10 12 4l9 6', 'M4 10h16', 'M6 10v8', 'M10 10v8', 'M14 10v8', 'M18 10v8', 'M3 20h18'],
    school: ['M3 21h18', 'M5 21V9l7-5 7 5v12', 'M10 21v-5h4v5', 'M12 11h.01'],
    checklist: ['m4 6 1.5 1.5L8 5', 'M11 6h9', 'm4 12 1.5 1.5L8 11', 'M11 12h9', 'M4 18h4', 'M11 18h9'],
    history: ['M3 12a9 9 0 1 0 3-6.7', 'M3 4v4h4', 'M12 7v5l3 2'],
    // A receipt with a torn foot and lines of charges: fees.
    receipt: ['M6 3h12v18l-2-1.5-2 1.5-2-1.5-2 1.5-2-1.5L6 21z', 'M9 8h6', 'M9 12h6', 'M9 16h3'],
    layers: ['m12 3 9 5-9 5-9-5 9-5z', 'm3 13 9 5 9-5', 'm3 17.5 9 5 9-5'],
};

export const ICON_NAMES = Object.keys(ICONS);

export default {
    name: 'AppIcon',

    props: {
        name: { type: String, required: true, validator: (value) => value in ICONS },
    },

    computed: {
        paths() {
            return ICONS[this.name];
        },
    },
};
</script>
