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

            <!-- With one or two photos a carousel would only repeat them, so they are shown side by side. -->
            <div v-if="photos.length < 3" class="mt-14 mx-auto flex max-w-4xl flex-col items-center justify-center gap-8 sm:flex-row">
                <button v-for="(photo, index) in photos" :key="photo.id" type="button"
                    class="group w-full max-w-md aspect-4/3 rounded-2xl overflow-hidden" @click="openLightbox(index)">
                    <img loading="lazy" :src="photo.thumb" :alt="altText(photo)"
                        class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105" />
                </button>
            </div>

            <Carousel v-else class="mt-14 max-w-7xl mx-auto" :items-to-show="1" :gap="40" :wrap-around="true" snap-align="start"
                :breakpoints="{ 768: { itemsToShow: 2, gap: 32 }, 1024: { itemsToShow: 3, gap: 40 } }">
                <Slide v-for="(photo, index) in photos" :key="photo.id">
                    <button type="button" class="group w-full aspect-4/3 rounded-2xl overflow-hidden" @click="openLightbox(index)">
                        <img loading="lazy" :src="photo.thumb" :alt="altText(photo)"
                            class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105" />
                    </button>
                </Slide>

                <template #addons>
                    <Navigation />
                    <Pagination />
                </template>
            </Carousel>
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
import { ref, onMounted, onBeforeUnmount } from "vue";
import { Carousel, Slide, Navigation, Pagination } from "vue3-carousel";
import { XMarkIcon, ChevronLeftIcon, ChevronRightIcon } from "@heroicons/vue/24/outline";

const props = defineProps({
    photos: { type: Array, default: () => [] },
});

const altText = (photo) => photo.caption || "Foto aus der Gemeinde";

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
