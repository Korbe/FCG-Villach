<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import {
    ArrowDownIcon,
    ArrowUpIcon,
    ComputerDesktopIcon,
    DevicePhoneMobileIcon,
    DeviceTabletIcon,
    EyeIcon,
    PlayCircleIcon,
    UsersIcon,
    CalendarDaysIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    stats: { type: Object, required: true },
});

const ranges = [
    { value: 7, label: '7 Tage' },
    { value: 14, label: '14 Tage' },
    { value: 30, label: '1 Monat' },
    { value: 365, label: '1 Jahr' },
];

const number = (value) => new Intl.NumberFormat('de-AT').format(value);
const dateLabel = (iso) => (iso ? new Date(iso + 'T00:00:00').toLocaleDateString('de-AT') : '');

const delta = (current, previous) => {
    if (previous > 0) {
        return { pct: Math.round(((current - previous) / previous) * 100), isNew: false };
    }
    return { pct: null, isNew: current > 0 };
};

const cards = computed(() => {
    const { totals, previous } = props.stats;
    return [
        { label: 'Seitenaufrufe', value: number(totals.views), icon: EyeIcon, delta: delta(totals.views, previous.views) },
        { label: 'Besucher', value: number(totals.visitors), icon: UsersIcon, delta: delta(totals.visitors, previous.visitors), hint: 'pro Tag eindeutig, aufsummiert' },
        { label: 'Aufrufe pro Tag', value: number(totals.perDay), icon: CalendarDaysIcon },
        { label: 'Predigt-Wiedergaben', value: number(totals.plays), icon: PlayCircleIcon, delta: delta(totals.plays, previous.plays), hint: `${number(totals.completed)} bis zum Ende gehört` },
    ];
});

// Chart
const W = 800;
const H = 260;
const PAD = { top: 12, right: 12, bottom: 28, left: 40 };

const niceMax = computed(() => {
    const max = Math.max(1, ...props.stats.series.map((s) => s.views));
    const pow = Math.pow(10, Math.floor(Math.log10(max)));
    const step = [1, 2, 5, 10].map((m) => m * pow).find((s) => max / s <= 4) ?? pow * 10;
    return Math.ceil(max / step) * step;
});

const yTicks = computed(() => {
    const step = niceMax.value / 4;
    return [0, 1, 2, 3, 4].map((i) => ({ value: Math.round(step * i), y: PAD.top + (H - PAD.top - PAD.bottom) * (1 - i / 4) }));
});

const slot = computed(() => (W - PAD.left - PAD.right) / props.stats.series.length);

const bars = computed(() =>
    props.stats.series.map((s, i) => {
        const innerH = H - PAD.top - PAD.bottom;
        const h = (s.views / niceMax.value) * innerH;
        const vh = (s.visitors / niceMax.value) * innerH;
        return {
            ...s,
            x: PAD.left + i * slot.value + slot.value * 0.15,
            w: slot.value * 0.7,
            y: PAD.top + innerH - h,
            h,
            cx: PAD.left + i * slot.value + slot.value / 2,
            vy: PAD.top + innerH - vh,
        };
    }),
);

const line = computed(() => bars.value.map((b) => `${b.cx},${b.vy}`).join(' '));

const xLabels = computed(() => {
    const every = Math.max(1, Math.ceil(bars.value.length / 8));
    return bars.value.filter((_, i) => i % every === 0);
});

const deviceMeta = {
    desktop: { label: 'Desktop', icon: ComputerDesktopIcon },
    mobile: { label: 'Smartphone', icon: DevicePhoneMobileIcon },
    tablet: { label: 'Tablet', icon: DeviceTabletIcon },
};
const deviceName = (name) => deviceMeta[name]?.label ?? name;
const deviceIcon = (name) => deviceMeta[name]?.icon ?? ComputerDesktopIcon;
</script>

<template>
    <AppLayout title="Statistik">
        <template #header>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-100 leading-tight">
                    Statistik
                </h2>

                <nav class="inline-flex rounded-md shadow-xs" aria-label="Zeitraum">
                    <Link v-for="(r, i) in ranges" :key="r.value"
                        :href="route('dashboard.statistics', { range: r.value })" preserve-scroll
                        :aria-current="stats.range === r.value ? 'page' : undefined"
                        class="px-4 py-2 text-sm font-medium border border-gray-300 dark:border-gray-600 focus:z-10 focus:outline-hidden focus:ring-2 focus:ring-brand-primary"
                        :class="[
                            i === 0 ? 'rounded-l-md' : '-ml-px',
                            i === ranges.length - 1 ? 'rounded-r-md' : '',
                            stats.range === r.value
                                ? 'bg-brand-primary text-white border-brand-primary dark:border-brand-primary'
                                : 'bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700',
                        ]">
                        {{ r.label }}
                    </Link>
                </nav>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <p class="px-4 sm:px-0 text-sm text-gray-500 dark:text-gray-400">
                    {{ dateLabel(stats.from) }} bis {{ dateLabel(stats.to) }}
                    <span v-if="stats.trackingSince"> · Daten seit {{ dateLabel(stats.trackingSince) }}</span>
                    · eigene, anonyme Zählung ohne Cookies (keine IP-Adressen gespeichert, Team-Besuche und Bots werden nicht gezählt)
                </p>

                <div v-if="!stats.trackingSince" class="mx-4 sm:mx-0 rounded-lg bg-brand-secondary-50 dark:bg-gray-800 ring-1 ring-brand-secondary-200 dark:ring-gray-700 p-4 text-sm text-gray-700 dark:text-gray-300">
                    Es wurden noch keine Seitenaufrufe aufgezeichnet. Sobald Besucher die öffentliche Website nutzen, erscheinen hier die Zahlen.
                </div>

                <!-- Kennzahlen -->
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4 px-4 sm:px-0">
                    <div v-for="card in cards" :key="card.label"
                        class="bg-white dark:bg-gray-800 rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ card.label }}</p>
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-primary-50 dark:bg-brand-primary-900">
                                <component :is="card.icon" class="h-5 w-5 text-brand-primary-600 dark:text-brand-primary-300" />
                            </span>
                        </div>
                        <p class="mt-2 text-3xl font-semibold text-gray-900 dark:text-white">{{ card.value }}</p>
                        <p v-if="card.delta" class="mt-1 flex items-center text-sm"
                            :class="card.delta.isNew || card.delta.pct > 0 ? 'text-green-600 dark:text-green-400' : card.delta.pct < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400'">
                            <template v-if="card.delta.isNew">
                                <ArrowUpIcon class="h-4 w-4 mr-1" /> neu
                            </template>
                            <template v-else-if="card.delta.pct !== null">
                                <ArrowUpIcon v-if="card.delta.pct > 0" class="h-4 w-4 mr-1" />
                                <ArrowDownIcon v-else-if="card.delta.pct < 0" class="h-4 w-4 mr-1" />
                                {{ card.delta.pct > 0 ? '+' : '' }}{{ card.delta.pct }} %
                            </template>
                            <span class="ml-1 text-gray-400 dark:text-gray-500">zur Vorperiode</span>
                        </p>
                        <p v-if="card.hint" class="mt-1 text-xs text-gray-400 dark:text-gray-500">{{ card.hint }}</p>
                    </div>
                </div>

                <!-- Verlauf -->
                <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">
                            Seitenaufrufe {{ stats.bucket === 'month' ? 'pro Monat' : 'pro Tag' }}
                        </h3>
                        <div class="flex items-center gap-4 text-xs text-gray-500 dark:text-gray-400">
                            <span class="flex items-center"><span class="inline-block h-3 w-3 rounded-sm bg-brand-primary mr-1.5"></span>Aufrufe</span>
                            <span class="flex items-center"><span class="inline-block h-0.5 w-4 bg-brand-secondary-600 mr-1.5"></span>Besucher</span>
                        </div>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <svg :viewBox="`0 0 ${W} ${H}`" class="w-full min-w-[480px] h-auto" role="img"
                            aria-label="Verlauf der Seitenaufrufe und Besucher">
                            <g v-for="t in yTicks" :key="t.y">
                                <line :x1="PAD.left" :x2="W - PAD.right" :y1="t.y" :y2="t.y"
                                    class="stroke-gray-200 dark:stroke-gray-700" stroke-width="1" />
                                <text :x="PAD.left - 6" :y="t.y + 4" text-anchor="end"
                                    class="fill-gray-400 dark:fill-gray-500" font-size="11">{{ number(t.value) }}</text>
                            </g>

                            <g v-for="b in bars" :key="b.key">
                                <rect :x="b.x" :y="b.y" :width="b.w" :height="Math.max(b.h, b.views > 0 ? 1 : 0)" rx="2"
                                    class="fill-brand-primary hover:fill-brand-primary-600">
                                    <title>{{ b.label }}: {{ number(b.views) }} Aufrufe, {{ number(b.visitors) }} Besucher</title>
                                </rect>
                            </g>

                            <polyline :points="line" fill="none" stroke-width="2" stroke-linejoin="round"
                                class="stroke-brand-secondary-600" />

                            <text v-for="b in xLabels" :key="'x' + b.key" :x="b.cx" :y="H - 8" text-anchor="middle"
                                class="fill-gray-400 dark:fill-gray-500" font-size="11">{{ b.label }}</text>
                        </svg>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Seiten -->
                    <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Beliebteste Seiten</h3>
                        <p v-if="!stats.pages.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Daten im Zeitraum.</p>
                        <ul v-else class="mt-4 space-y-3">
                            <li v-for="page in stats.pages" :key="page.path">
                                <div class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-medium text-gray-700 dark:text-gray-200" :title="page.path">{{ page.label }}</span>
                                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ number(page.views) }} · {{ page.share }} %</span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                    <div class="h-2 rounded-full bg-brand-primary" :style="{ width: page.share + '%' }"></div>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <!-- Predigten -->
                    <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Beliebteste Predigten</h3>
                        <p v-if="!stats.sermons.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Wiedergaben im Zeitraum.</p>
                        <ul v-else class="mt-4 space-y-4">
                            <li v-for="sermon in stats.sermons" :key="sermon.id">
                                <div class="flex items-baseline justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-medium text-gray-700 dark:text-gray-200">
                                        {{ sermon.title }}
                                        <span v-if="sermon.author" class="font-normal text-gray-400 dark:text-gray-500">· {{ sermon.author }}</span>
                                    </span>
                                    <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ number(sermon.plays) }} Wiedergaben</span>
                                </div>
                                <div class="mt-1 flex items-center gap-2">
                                    <div class="h-2 grow rounded-full bg-gray-100 dark:bg-gray-700">
                                        <div class="h-2 rounded-full bg-brand-secondary-600" :style="{ width: sermon.rate + '%' }"></div>
                                    </div>
                                    <span class="shrink-0 text-xs text-gray-400 dark:text-gray-500">{{ sermon.rate }} % bis zum Ende</span>
                                </div>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <!-- Geräte -->
                    <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Geräte</h3>
                        <p v-if="!stats.devices.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Daten im Zeitraum.</p>
                        <ul v-else class="mt-4 space-y-4">
                            <li v-for="device in stats.devices" :key="device.name">
                                <div class="flex items-center justify-between text-sm">
                                    <span class="flex items-center font-medium text-gray-700 dark:text-gray-200">
                                        <component :is="deviceIcon(device.name)" class="h-5 w-5 mr-2 text-gray-400" />
                                        {{ deviceName(device.name) }}
                                    </span>
                                    <span class="text-gray-500 dark:text-gray-400">{{ number(device.count) }} · {{ device.share }} %</span>
                                </div>
                                <div class="mt-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                    <div class="h-2 rounded-full bg-brand-primary" :style="{ width: device.share + '%' }"></div>
                                </div>
                            </li>
                        </ul>
                    </div>

                    <!-- Browser -->
                    <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Browser</h3>
                        <p v-if="!stats.browsers.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Daten im Zeitraum.</p>
                        <ul v-else class="mt-4 space-y-3">
                            <li v-for="browser in stats.browsers" :key="browser.name" class="flex items-center justify-between text-sm">
                                <span class="font-medium text-gray-700 dark:text-gray-200">{{ browser.name }}</span>
                                <span class="text-gray-500 dark:text-gray-400">{{ number(browser.count) }} · {{ browser.share }} %</span>
                            </li>
                        </ul>
                    </div>

                    <!-- Betriebssysteme -->
                    <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                        <h3 class="text-base font-semibold text-gray-900 dark:text-white">Betriebssysteme</h3>
                        <p v-if="!stats.systems.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Daten im Zeitraum.</p>
                        <ul v-else class="mt-4 space-y-3">
                            <li v-for="system in stats.systems" :key="system.name" class="flex items-center justify-between text-sm">
                                <span class="font-medium text-gray-700 dark:text-gray-200">{{ system.name }}</span>
                                <span class="text-gray-500 dark:text-gray-400">{{ number(system.count) }} · {{ system.share }} %</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Herkunft -->
                <div class="bg-white dark:bg-gray-800 sm:rounded-lg shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10 p-5">
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Woher kommen die Besucher?</h3>
                    <p v-if="!stats.referrers.length" class="mt-4 text-sm text-gray-500 dark:text-gray-400">Keine Daten im Zeitraum.</p>
                    <ul v-else class="mt-4 grid gap-x-8 gap-y-3 sm:grid-cols-2">
                        <li v-for="ref in stats.referrers" :key="ref.name">
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="min-w-0 truncate font-medium text-gray-700 dark:text-gray-200">{{ ref.name }}</span>
                                <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ number(ref.count) }} · {{ ref.share }} %</span>
                            </div>
                            <div class="mt-1 h-2 rounded-full bg-gray-100 dark:bg-gray-700">
                                <div class="h-2 rounded-full bg-brand-primary" :style="{ width: ref.share + '%' }"></div>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
