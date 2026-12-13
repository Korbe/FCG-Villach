import { computed, ref } from 'vue';

const STORAGE_KEY = 'cookie-consent';
const GA_ID = 'G-PW8BBXXBKM';
const GA_DISABLE_FLAG = `ga-disable-${GA_ID}`;

function getStored() {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch (e) {
        return null;
    }
}

/**
 * Stored value -> { analytics, maps } or null (= not decided yet).
 * Visitors who answered before the choice was split into two have "accepted" / "rejected" stored.
 */
function parse(value) {
    if (value === 'accepted') return { analytics: true, maps: true };
    if (value === 'rejected') return { analytics: false, maps: false };

    try {
        const parsed = JSON.parse(value);
        if (parsed && typeof parsed === 'object') {
            return { analytics: parsed.analytics === true, maps: parsed.maps === true };
        }
    } catch (e) {}

    return null;
}

function persist(choice) {
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(choice));
    } catch (e) {}
}

function deleteCookie(name) {
    const host = window.location.hostname;
    const parts = host.split('.');
    const domains = [null, host, `.${host}`];
    if (parts.length > 2) domains.push(`.${parts.slice(-2).join('.')}`);

    domains.forEach((domain) => {
        document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/${domain ? `; domain=${domain}` : ''}`;
    });
}

function initAnalytics() {
    window[GA_DISABLE_FLAG] = false;

    if (window.gtag) return;

    const script = document.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtag/js?id=${GA_ID}`;
    document.head.appendChild(script);

    window.dataLayer = window.dataLayer || [];
    function gtag() {
        window.dataLayer.push(arguments);
    }
    window.gtag = gtag;

    gtag('js', new Date());
    gtag('config', GA_ID, { anonymize_ip: true });
}

// A loaded Google script cannot be unloaded: switch it off and remove its cookies.
function disableAnalytics() {
    window[GA_DISABLE_FLAG] = true;

    ['_ga', '_gid', `_ga_${GA_ID.replace('G-', '')}`].forEach(deleteCookie);
}

function apply(choice) {
    if (choice?.analytics) {
        initAnalytics();
    } else {
        disableAnalytics();
    }
}

// Module-level state: shared by every component that imports this composable.
const consent = ref(parse(getStored()));
const settingsOpen = ref(false);

const analyticsAllowed = computed(() => consent.value?.analytics === true);
const mapsAllowed = computed(() => consent.value?.maps === true);
const bannerVisible = computed(() => consent.value === null || settingsOpen.value);

apply(consent.value);

export function useCookieConsent() {
    const save = ({ analytics, maps }) => {
        consent.value = { analytics: analytics === true, maps: maps === true };
        settingsOpen.value = false;
        persist(consent.value);
        apply(consent.value);
    };

    const acceptAll = () => save({ analytics: true, maps: true });

    const rejectAll = () => save({ analytics: false, maps: false });

    // From the "load map" button: allows only the map and leaves the analytics choice as it is.
    const allowMaps = () => save({ analytics: analyticsAllowed.value, maps: true });

    const openSettings = () => {
        settingsOpen.value = true;
    };

    return {
        consent,
        analyticsAllowed,
        mapsAllowed,
        bannerVisible,
        save,
        acceptAll,
        rejectAll,
        allowMaps,
        openSettings,
    };
}
