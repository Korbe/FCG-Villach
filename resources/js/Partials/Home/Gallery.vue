<template>
    <section v-if="photos.length" class="py-24 sm:py-28 bg-linear-to-b from-white to-gray-100 dark:from-gray-800 dark:to-gray-800">
        <div class="px-4 sm:px-6 lg:px-8">
            <div class="text-lg max-w-prose mx-auto text-center">
                <span class="inline-flex items-center rounded-full bg-brand-primary-50 dark:bg-brand-primary-900 px-4 py-1.5 text-sm font-semibold text-brand-primary-700 dark:text-brand-primary-200">
                    Impressionen
                </span>
                <h2 class="mt-4 text-3xl font-extrabold tracking-tight text-gray-900 dark:text-white sm:text-4xl">
                    Einblicke in unsere Gemeinde
                </h2>
                <p class="mt-4 text-xl text-gray-500 dark:text-gray-400">
                    Ein paar Momente aus Gottesdienst, Gemeinschaft und Veranstaltungen.
                </p>
            </div>

            <!-- Masonry: photos keep their own aspect ratio, each one goes into the currently shortest column. -->
            <div class="mt-14 mx-auto flex items-start justify-center gap-4 sm:gap-6"
                :class="columns.length === 1 ? 'max-w-xl' : columns.length === 2 ? 'max-w-4xl' : 'max-w-7xl'">
                <div v-for="(column, columnIndex) in columns" :key="columnIndex" class="flex min-w-0 flex-1 flex-col gap-4 sm:gap-6">
                    <button v-for="{ photo, index } in column" :key="photo.id" type="button"
                        class="group relative block w-full overflow-hidden rounded-2xl bg-gray-200 dark:bg-gray-700 shadow-sm ring-1 ring-gray-900/5 dark:ring-white/10 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-brand-primary"
                        @click="openLightbox(index)">
                        <img loading="lazy" :src="photo.tile" :alt="altText(photo)" :width="photo.width" :height="photo.height"
                            class="block w-full h-auto transition-transform duration-500 group-hover:scale-105" />
                        <span v-if="photo.caption"
                            class="absolute inset-x-0 bottom-0 bg-linear-to-t from-black/70 to-transparent px-4 pb-3 pt-10 text-left text-sm font-medium text-white opacity-0 transition-opacity duration-300 group-hover:opacity-100 group-focus-visible:opacity-100">
                            {{ photo.caption }}
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Lightbox -->
        <Teleport to="body">
            <div v-if="lightboxIndex !== null"
                class="fixed inset-0 z-100 bg-black/90 flex flex-col items-center justify-center gap-4 p-4 sm:p-8"
                @click="closeLightbox" @touchstart="onTouchStart" @touchend="onTouchEnd">

                <button @click.stop="closeLightbox" type="button"
                    class="absolute top-4 right-4 sm:top-6 sm:right-6 text-white/80 hover:text-white p-2 rounded-full hover:bg-white/10">
                    <span class="sr-only">Schließen</span>
                    <XMarkIcon class="h-8 w-8" />
                </button>

                <button v-if="photos.length > 1" @click.stop="prevImage" type="button"
                    class="hidden sm:flex absolute left-4 top-1/2 -translate-y-1/2 text-white/80 hover:text-white p-2 rounded-full hover:bg-white/10">
                    <span class="sr-only">Vorheriges Bild</span>
                    <ChevronLeftIcon class="h-8 w-8" />
                </button>
                <button v-if="photos.length > 1" @click.stop="nextImage" type="button"
                    class="hidden sm:flex absolute right-4 top-1/2 -translate-y-1/2 text-white/80 hover:text-white p-2 rounded-full hover:bg-white/10">
                    <span class="sr-only">Nächstes Bild</span>
                    <ChevronRightIcon class="h-8 w-8" />
                </button>

                <img @click.stop :src="photos[lightboxIndex].large" :alt="altText(photos[lightboxIndex])"
                    class="min-h-0 max-w-full max-h-full object-contain rounded-lg select-none" />
                <p v-if="photos[lightboxIndex].caption" class="text-center text-sm text-white/90" @click.stop>
                    {{ photos[lightboxIndex].caption }}
                </p>
            </div>
        </Teleport>
    </section>
</template>

<script setup>
import { computed, ref, onMounted, onBeforeUnmount } from "vue";
import { XMarkIcon, ChevronLeftIcon, ChevronRightIcon } from "@heroicons/vue/24/outline";

const props = defineProps({
    photos: { type: Array, default: () => [] },
});

const altText = (photo) => photo.caption || "Foto aus der Gemeinde";

// Masonry columns: 1 on phones, 2 on tablets, 3 on larger screens, never more than there are photos.
const wide = window.matchMedia("(min-width: 1024px)");
const medium = window.matchMedia("(min-width: 640px)");
const screenColumns = () => (wide.matches ? 3 : medium.matches ? 2 : 1);

const maxColumns = ref(screenColumns());
const updateColumns = () => (maxColumns.value = screenColumns());

onMounted(() => {
    wide.addEventListener("change", updateColumns);
    medium.addEventListener("change", updateColumns);
});
onBeforeUnmount(() => {
    wide.removeEventListener("change", updateColumns);
    medium.removeEventListener("change", updateColumns);
});

const columns = computed(() => {
    const count = Math.max(1, Math.min(maxColumns.value, props.photos.length));
    const result = Array.from({ length: count }, () => []);
    const heights = Array(count).fill(0);

    props.photos.forEach((photo, index) => {
        const shortest = heights.indexOf(Math.min(...heights));
        result[shortest].push({ photo, index });
        heights[shortest] += photo.height / photo.width;
    });

    return result;
});

// Lightbox
const lightboxIndex = ref(null);

const openLightbox = (index) => {
    lightboxIndex.value = index;
};

const closeLightbox = () => {
    lightboxIndex.value = null;
};

const prevImage = () => {
    if (lightboxIndex.value === null) return;
    lightboxIndex.value = (lightboxIndex.value - 1 + props.photos.length) % props.photos.length;
};

const nextImage = () => {
    if (lightboxIndex.value === null) return;
    lightboxIndex.value = (lightboxIndex.value + 1) % props.photos.length;
};

const handleKeydown = (event) => {
    if (lightboxIndex.value === null) return;
    if (event.key === "Escape") closeLightbox();
    if (event.key === "ArrowLeft") prevImage();
    if (event.key === "ArrowRight") nextImage();
};

onMounted(() => window.addEventListener("keydown", handleKeydown));
onBeforeUnmount(() => window.removeEventListener("keydown", handleKeydown));

let touchStartX = 0;

const onTouchStart = (event) => {
    touchStartX = event.changedTouches[0].clientX;
};

const onTouchEnd = (event) => {
    const delta = event.changedTouches[0].clientX - touchStartX;
    if (Math.abs(delta) < 50) return;
    delta > 0 ? prevImage() : nextImage();
};
</script>
