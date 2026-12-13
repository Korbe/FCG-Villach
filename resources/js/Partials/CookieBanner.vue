<template>
    <Transition name="fade">
        <div v-if="bannerVisible" role="dialog" aria-labelledby="cookie-banner-title"
            class="fixed bottom-6 left-1/2 z-9999 w-[95%] max-w-2xl -translate-x-1/2">
            <div
                class="max-h-[90vh] overflow-y-auto border border-neutral-800 bg-neutral-900/95 backdrop-blur-sm rounded-2xl shadow-2xl">

                <div class="p-6">

                    <!-- Top -->
                    <div class="flex items-start gap-4 mb-5">
                        <div
                            class="flex items-center justify-center h-14 w-14 rounded-xl bg-neutral-800 border border-neutral-700 shrink-0">
                            🍪
                        </div>

                        <div>
                            <h2 id="cookie-banner-title" class="text-white text-lg font-semibold mb-2">
                                Cookies & Datenschutz
                            </h2>

                            <p class="text-neutral-400 text-sm leading-relaxed">
                                Wähle selbst, welche Dienste von Google wir einbinden dürfen. Ohne deine Zustimmung
                                werden keine Daten an Google übertragen.
                            </p>
                        </div>
                    </div>

                    <!-- Choices -->
                    <fieldset class="mb-5 space-y-3">
                        <legend class="sr-only">Auswahl der Dienste</legend>

                        <label class="flex items-start gap-3 rounded-xl border border-neutral-800 p-3 opacity-70">
                            <input type="checkbox" checked disabled
                                class="mt-0.5 h-5 w-5 shrink-0 rounded border-neutral-600 bg-neutral-800 text-brand-primary" />
                            <span>
                                <span class="block text-sm font-medium text-white">Notwendig</span>
                                <span class="block text-xs leading-relaxed text-neutral-400">
                                    Speichert deine Auswahl hier und das Design (hell oder dunkel). Immer aktiv.
                                </span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-neutral-800 p-3 hover:border-neutral-600">
                            <input v-model="draft.analytics" type="checkbox"
                                class="mt-0.5 h-5 w-5 shrink-0 rounded border-neutral-600 bg-neutral-800 text-brand-primary focus:ring-brand-primary focus:ring-offset-neutral-900" />
                            <span>
                                <span class="block text-sm font-medium text-white">Statistik (Google Analytics)</span>
                                <span class="block text-xs leading-relaxed text-neutral-400">
                                    Hilft uns zu verstehen, welche Seiten genutzt werden. Die IP-Adresse wird anonymisiert.
                                </span>
                            </span>
                        </label>

                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-neutral-800 p-3 hover:border-neutral-600">
                            <input v-model="draft.maps" type="checkbox"
                                class="mt-0.5 h-5 w-5 shrink-0 rounded border-neutral-600 bg-neutral-800 text-brand-primary focus:ring-brand-primary focus:ring-offset-neutral-900" />
                            <span>
                                <span class="block text-sm font-medium text-white">Karten (Google Maps)</span>
                                <span class="block text-xs leading-relaxed text-neutral-400">
                                    Zeigt auf den Seiten Kontakt und Heferl Café die Karte an.
                                </span>
                            </span>
                        </label>
                    </fieldset>

                    <!-- Buttons: all three look the same on purpose, so no choice is pushed. -->
                    <div class="flex flex-col sm:flex-row gap-3">
                        <button type="button" @click="rejectAll" :class="buttonClass">Alle ablehnen</button>
                        <button type="button" @click="save(draft)" :class="buttonClass">Auswahl speichern</button>
                        <button type="button" @click="acceptAll" :class="buttonClass">Alle akzeptieren</button>
                    </div>

                    <!-- Footer -->
                    <div class="mt-4 text-xs text-neutral-500 text-center">
                        Mehr Infos findest du in der <a href="/datenschutz" class="text-brand underline">Datenschutzerklärung</a>.
                        Du kannst deine Auswahl jederzeit im Footer ändern.
                    </div>

                </div>

            </div>
        </div>
    </Transition>
</template>

<script setup>
import { reactive, watch } from 'vue'
import { useCookieConsent } from '@/Composables/useCookieConsent'

const { consent, bannerVisible, save, acceptAll, rejectAll } = useCookieConsent()

const buttonClass =
    'flex-1 px-4 py-3 text-sm font-medium text-white bg-brand-primary rounded-md shadow-xs border border-transparent hover:bg-brand-primary-400 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-white transition'

// Nothing is preselected for new visitors; when the banner is reopened it shows the saved choice.
const draft = reactive({ analytics: false, maps: false })

watch(
    bannerVisible,
    (visible) => {
        if (visible) {
            draft.analytics = consent.value?.analytics === true
            draft.maps = consent.value?.maps === true
        }
    },
    { immediate: true },
)
</script>
