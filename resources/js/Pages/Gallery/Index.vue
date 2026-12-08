<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Sortable from 'sortablejs';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmationModal from '@/Jetstream/ConfirmationModal.vue';
import DangerButton from '@/Jetstream/DangerButton.vue';
import SecondaryButton from '@/Jetstream/SecondaryButton.vue';
import {
    ArrowLeftIcon,
    ArrowRightIcon,
    ArrowsRightLeftIcon,
    CheckIcon,
    CloudArrowUpIcon,
    PhotoIcon,
    TrashIcon,
} from '@heroicons/vue/24/outline';

const props = defineProps({
    photos: { type: Array, required: true },
    max: { type: Number, required: true },
});

const items = ref([...props.photos]);
watch(() => props.photos, (photos) => (items.value = [...photos]), { deep: true });

const free = computed(() => Math.max(0, props.max - items.value.length));

/* ---------- Upload ---------- */

const MAX_EDGE = 2400;
const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp'];

const fileInput = ref(null);
const dragging = ref(false);
const upload = ref(null); // { name, index, total, progress }
const errors = ref([]);

// Shrinks large camera photos in the browser: faster upload and less work for the server.
const shrink = async (file) => {
    try {
        const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const scale = Math.min(1, MAX_EDGE / Math.max(bitmap.width, bitmap.height));

        if (scale === 1 && file.size <= 2 * 1024 * 1024) {
            bitmap.close();
            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);

        const context = canvas.getContext('2d');
        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88));

        return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
    } catch (e) {
        return file;
    }
};

const send = (file, name) =>
    new Promise((resolve) => {
        router.post(route('dashboard.gallery.store'), { photo: file }, {
            forceFormData: true,
            preserveScroll: true,
            preserveState: true,
            onProgress: (event) => {
                if (upload.value) upload.value.progress = event.percentage ?? 0;
            },
            onError: (messages) => errors.value.push(`${name}: ${messages.photo ?? 'Hochladen fehlgeschlagen.'}`),
            onFinish: resolve,
        });
    });

const addFiles = async (fileList) => {
    if (upload.value) return;
    errors.value = [];

    const files = Array.from(fileList);
    const images = files.filter((file) => ACCEPTED.includes(file.type));
    files
        .filter((file) => !ACCEPTED.includes(file.type))
        .forEach((file) => errors.value.push(`${file.name}: Erlaubt sind JPG, PNG und WebP.`));

    const queue = images.slice(0, free.value);
    if (images.length > queue.length) {
        errors.value.push(`Es sind höchstens ${props.max} Fotos möglich, ${images.length - queue.length} Foto(s) wurden nicht hochgeladen.`);
    }

    for (const [index, file] of queue.entries()) {
        upload.value = { name: file.name, index: index + 1, total: queue.length, progress: 0 };
        await send(await shrink(file), file.name);
    }

    upload.value = null;
};

const onPick = (event) => {
    addFiles(event.target.files);
    event.target.value = '';
};

const onDrop = (event) => {
    dragging.value = false;
    if (free.value > 0) addFiles(event.dataTransfer.files);
};

/* ---------- Order ---------- */

const grid = ref(null);
let sortable = null;
let nextSibling = null;

const saveOrder = () => {
    router.put(route('dashboard.gallery.order'), { ids: items.value.map((photo) => photo.id) }, {
        preserveScroll: true,
        preserveState: true,
        onError: () => (items.value = [...props.photos]),
    });
};

const move = (from, to) => {
    if (from === to || to < 0 || to >= items.value.length) return;

    const list = [...items.value];
    list.splice(to, 0, list.splice(from, 1)[0]);
    items.value = list;
    saveOrder();
};

watch(grid, (element) => {
    sortable?.destroy();
    sortable = null;
    if (!element) return;

    sortable = Sortable.create(element, {
        animation: 150,
        handle: '.drag-handle',
        draggable: '[data-id]',
        onStart: (event) => (nextSibling = event.item.nextSibling),
        onEnd: (event) => {
            // Undo the DOM move, Vue re-renders the new order from the data.
            event.from.insertBefore(event.item, nextSibling);
            move(event.oldDraggableIndex, event.newDraggableIndex);
        },
    });
});

onBeforeUnmount(() => sortable?.destroy());

/* ---------- Captions ---------- */

const drafts = reactive({});
const saved = ref(null);

const saveCaption = (photo) => {
    const caption = drafts[photo.id];
    if (caption === undefined || caption.trim() === photo.caption) return;

    router.patch(route('dashboard.gallery.update', photo.id), { caption }, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            delete drafts[photo.id];
            saved.value = photo.id;
            setTimeout(() => saved.value === photo.id && (saved.value = null), 2000);
        },
        onError: (messages) => (errors.value = [messages.caption]),
    });
};

/* ---------- Delete ---------- */

const toDelete = ref(null);
const deleting = ref(false);

const destroy = () => {
    deleting.value = true;
    router.delete(route('dashboard.gallery.destroy', toDelete.value.id), {
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            deleting.value = false;
            toDelete.value = null;
        },
    });
};
</script>

<template>
    <AppLayout title="Galerie">
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <h2 class="font-semibold text-xl text-gray-800 dark:text-gray-100 leading-tight">
                    Galerie
                </h2>
                <span class="inline-flex items-center rounded-full px-3 py-1 text-sm font-semibold"
                    :class="free === 0
                        ? 'bg-brand-secondary-100 text-brand-secondary-900'
                        : 'bg-brand-primary-50 text-brand-primary-800 dark:bg-brand-primary-900 dark:text-brand-primary-200'">
                    {{ items.length }} / {{ max }} Fotos
                </span>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Diese Fotos erscheinen auf der Startseite unter „Einblicke in unsere Gemeinde“. Ohne Fotos wird der Abschnitt ausgeblendet.
                </p>

                <!-- Upload -->
                <div class="rounded-2xl border-2 border-dashed p-8 text-center transition-colors"
                    :class="[
                        dragging && free > 0
                            ? 'border-brand-primary bg-brand-primary-50 dark:bg-brand-primary-900/40'
                            : 'border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800',
                        free === 0 ? 'opacity-60' : '',
                    ]"
                    @dragenter.prevent="dragging = true" @dragover.prevent="dragging = true"
                    @dragleave.self="dragging = false" @drop.prevent="onDrop">

                    <template v-if="upload">
                        <p class="text-sm font-medium text-gray-700 dark:text-gray-200">
                            Foto {{ upload.index }} von {{ upload.total }} wird hochgeladen …
                        </p>
                        <p class="mt-1 truncate text-xs text-gray-500 dark:text-gray-400">{{ upload.name }}</p>
                        <div class="mx-auto mt-4 h-2 max-w-md rounded-full bg-gray-200 dark:bg-gray-700">
                            <div class="h-2 rounded-full bg-brand-primary transition-all" :style="{ width: upload.progress + '%' }"></div>
                        </div>
                    </template>

                    <template v-else>
                        <CloudArrowUpIcon class="mx-auto h-12 w-12 text-gray-400" aria-hidden="true" />
                        <p v-if="free > 0" class="mt-3 text-base font-medium text-gray-700 dark:text-gray-200">
                            Fotos hierher ziehen
                        </p>
                        <p v-else class="mt-3 text-base font-medium text-gray-700 dark:text-gray-200">
                            Die Galerie ist voll. Lösche ein Foto, um ein neues hochzuladen.
                        </p>
                        <button type="button" :disabled="free === 0" @click="fileInput.click()"
                            class="mt-4 inline-flex items-center rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white shadow-xs hover:bg-brand-primary-600 focus:outline-hidden focus:ring-2 focus:ring-brand-primary focus:ring-offset-2 dark:focus:ring-offset-gray-800 disabled:cursor-not-allowed disabled:opacity-50">
                            Fotos auswählen
                        </button>
                        <p v-if="free > 0" class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                            JPG, PNG oder WebP · noch {{ free }} {{ free === 1 ? 'Platz' : 'Plätze' }} frei
                        </p>
                    </template>

                    <input ref="fileInput" type="file" multiple :accept="ACCEPTED.join(',')" class="hidden" @change="onPick" />
                </div>

                <ul v-if="errors.length" role="alert"
                    class="rounded-lg bg-red-50 dark:bg-red-900/30 p-4 text-sm text-red-700 dark:text-red-300 space-y-1">
                    <li v-for="(error, index) in errors" :key="index">{{ error }}</li>
                </ul>

                <!-- Photos -->
                <div v-if="!items.length" class="py-12 text-center text-gray-500 dark:text-gray-400">
                    <PhotoIcon class="mx-auto h-12 w-12 text-gray-300 dark:text-gray-600" aria-hidden="true" />
                    <p class="mt-3 text-sm">Noch keine Fotos in der Galerie.</p>
                </div>

                <template v-else>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Reihenfolge ändern: Foto mit der Maus oder dem Finger ziehen, oder die Pfeile benutzen.
                    </p>

                    <ul ref="grid" class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        <li v-for="(photo, index) in items" :key="photo.id" :data-id="photo.id"
                            class="overflow-hidden rounded-xl bg-white dark:bg-gray-800 shadow-xs ring-1 ring-gray-900/5 dark:ring-white/10">
                            <div class="drag-handle relative aspect-4/3 cursor-move touch-none select-none">
                                <img :src="photo.thumb" :alt="photo.caption || `Foto ${index + 1}`" draggable="false"
                                    class="h-full w-full object-cover" />
                                <span class="absolute left-2 top-2 inline-flex h-7 min-w-7 items-center justify-center rounded-full bg-black/60 px-2 text-sm font-semibold text-white">
                                    {{ index + 1 }}
                                </span>
                                <span class="absolute right-2 top-2 rounded-full bg-black/60 p-1.5 text-white">
                                    <ArrowsRightLeftIcon class="h-4 w-4" aria-hidden="true" />
                                </span>
                            </div>

                            <div class="space-y-3 p-3">
                                <div class="relative">
                                    <label :for="`caption-${photo.id}`" class="sr-only">Bildunterschrift für Foto {{ index + 1 }}</label>
                                    <input :id="`caption-${photo.id}`" type="text" maxlength="100" placeholder="Bildunterschrift (optional)"
                                        :value="drafts[photo.id] ?? photo.caption"
                                        @input="drafts[photo.id] = $event.target.value"
                                        @change="saveCaption(photo)" @keydown.enter.prevent="saveCaption(photo)"
                                        class="block w-full rounded-md border-gray-300 pr-8 text-sm shadow-xs focus:border-brand-primary focus:ring-brand-primary dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100" />
                                    <CheckIcon v-if="saved === photo.id" class="absolute right-2 top-2.5 h-4 w-4 text-green-600" aria-label="Gespeichert" />
                                </div>

                                <div class="flex items-center justify-between">
                                    <div class="flex gap-1">
                                        <button type="button" :disabled="index === 0" @click="move(index, index - 1)"
                                            class="rounded-md p-1.5 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700 disabled:opacity-30">
                                            <span class="sr-only">Foto {{ index + 1 }} nach vorne</span>
                                            <ArrowLeftIcon class="h-5 w-5" aria-hidden="true" />
                                        </button>
                                        <button type="button" :disabled="index === items.length - 1" @click="move(index, index + 1)"
                                            class="rounded-md p-1.5 text-gray-500 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-700 disabled:opacity-30">
                                            <span class="sr-only">Foto {{ index + 1 }} nach hinten</span>
                                            <ArrowRightIcon class="h-5 w-5" aria-hidden="true" />
                                        </button>
                                    </div>
                                    <button type="button" @click="toDelete = photo"
                                        class="rounded-md p-1.5 text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-900/30">
                                        <span class="sr-only">Foto {{ index + 1 }} löschen</span>
                                        <TrashIcon class="h-5 w-5" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>
                </template>
            </div>
        </div>

        <ConfirmationModal :show="toDelete !== null" @close="toDelete = null">
            <template #title>Foto löschen</template>
            <template #content>
                <p>Dieses Foto wirklich löschen? Das lässt sich nicht rückgängig machen.</p>
                <img v-if="toDelete" :src="toDelete.thumb" alt="" class="mt-4 w-48 rounded-lg" />
            </template>
            <template #footer>
                <SecondaryButton @click="toDelete = null">Abbrechen</SecondaryButton>
                <DangerButton class="ml-3" :disabled="deleting" @click="destroy">Löschen</DangerButton>
            </template>
        </ConfirmationModal>
    </AppLayout>
</template>
