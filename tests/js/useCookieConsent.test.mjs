import assert from 'node:assert/strict';
import { beforeEach, describe, it } from 'node:test';

const GA_ID = 'G-PW8BBXXBKM';
const FLAG = `ga-disable-${GA_ID}`;
const MODULE = new URL('../../resources/js/Composables/useCookieConsent.js', import.meta.url).href;

let counter = 0;
let storage;
let scripts;
let cookies;
let throwOnStorage;

function installBrowser(stored) {
    storage = new Map(stored === undefined ? [] : [['cookie-consent', stored]]);
    scripts = [];
    cookies = [];
    throwOnStorage = false;

    globalThis.localStorage = {
        getItem: (key) => {
            if (throwOnStorage) throw new Error('blocked');
            return storage.has(key) ? storage.get(key) : null;
        },
        setItem: (key, value) => {
            if (throwOnStorage) throw new Error('blocked');
            storage.set(key, value);
        },
        removeItem: (key) => storage.delete(key),
    };
    globalThis.document = {
        head: { appendChild: (element) => scripts.push(element) },
        createElement: () => ({}),
        set cookie(value) {
            cookies.push(value);
        },
        get cookie() {
            return '';
        },
    };
    globalThis.window = globalThis;
    globalThis.window.location = { hostname: 'www.fcg-villach.at' };
    delete globalThis.gtag;
    delete globalThis.dataLayer;
    delete globalThis[FLAG];
}

// A fresh import gives a module instance with fresh state, like a page load.
async function pageLoad(stored) {
    installBrowser(stored);

    return (await import(`${MODULE}?load=${++counter}`)).useCookieConsent();
}

const stored = () => JSON.parse(storage.get('cookie-consent'));

describe('first visit', () => {
    it('asks and loads nothing', async () => {
        const c = await pageLoad();

        assert.equal(c.consent.value, null);
        assert.equal(c.bannerVisible.value, true);
        assert.equal(c.analyticsAllowed.value, false);
        assert.equal(c.mapsAllowed.value, false);
        assert.equal(scripts.length, 0);
        assert.equal(globalThis.gtag, undefined);
    });

    it('treats unreadable stored values as not decided', async () => {
        for (const value of ['', 'irgendwas', '{kaputt', 'null', '42']) {
            const c = await pageLoad(value);
            assert.equal(c.consent.value, null, `Wert: ${value}`);
        }
    });
});

describe('answers given before the choice was split in two', () => {
    it('"accepted" allows both', async () => {
        const c = await pageLoad('accepted');

        assert.deepEqual(c.consent.value, { analytics: true, maps: true });
        assert.equal(c.bannerVisible.value, false);
        assert.equal(scripts.length, 1);
    });

    it('"rejected" allows nothing and loads nothing', async () => {
        const c = await pageLoad('rejected');

        assert.deepEqual(c.consent.value, { analytics: false, maps: false });
        assert.equal(c.bannerVisible.value, false);
        assert.equal(scripts.length, 0);
    });
});

describe('separate choices', () => {
    it('analytics only loads Google Analytics and no map', async () => {
        const c = await pageLoad();
        c.save({ analytics: true, maps: false });

        assert.equal(c.analyticsAllowed.value, true);
        assert.equal(c.mapsAllowed.value, false);
        assert.equal(scripts.length, 1);
        assert.match(scripts[0].src, /googletagmanager\.com\/gtag\/js\?id=G-PW8BBXXBKM/);
        assert.deepEqual(stored(), { analytics: true, maps: false });
        assert.equal(c.bannerVisible.value, false);
    });

    it('maps only loads no analytics', async () => {
        const c = await pageLoad();
        c.save({ analytics: false, maps: true });

        assert.equal(c.mapsAllowed.value, true);
        assert.equal(c.analyticsAllowed.value, false);
        assert.equal(scripts.length, 0);
        assert.equal(globalThis.gtag, undefined);
        assert.deepEqual(stored(), { analytics: false, maps: true });
    });

    it('accept all and reject all', async () => {
        const c = await pageLoad();

        c.acceptAll();
        assert.deepEqual(stored(), { analytics: true, maps: true });

        c.rejectAll();
        assert.deepEqual(stored(), { analytics: false, maps: false });
    });

    it('only the value true counts as consent', async () => {
        const c = await pageLoad();
        c.save({ analytics: 'yes', maps: 1 });

        assert.deepEqual(stored(), { analytics: false, maps: false });
    });

    it('the map button keeps the analytics choice', async () => {
        const c = await pageLoad();
        c.save({ analytics: true, maps: false });
        c.allowMaps();

        assert.deepEqual(stored(), { analytics: true, maps: true });

        const other = await pageLoad();
        other.allowMaps();
        assert.deepEqual(stored(), { analytics: false, maps: true });
        assert.equal(scripts.length, 0);
    });

    it('a stored choice is restored on the next visit', async () => {
        const first = await pageLoad();
        first.save({ analytics: false, maps: true });
        const kept = storage.get('cookie-consent');

        const next = await pageLoad(kept);

        assert.deepEqual(next.consent.value, { analytics: false, maps: true });
        assert.equal(next.bannerVisible.value, false);
        assert.equal(scripts.length, 0);
    });
});

describe('Google Analytics', () => {
    it('is loaded only once, however often it is allowed', async () => {
        const c = await pageLoad();
        c.save({ analytics: true, maps: false });
        c.save({ analytics: true, maps: true });
        c.acceptAll();

        assert.equal(scripts.length, 1);
    });

    it('is anonymised', async () => {
        const c = await pageLoad();
        c.acceptAll();

        const config = globalThis.dataLayer.map((entry) => Array.from(entry)).find((entry) => entry[0] === 'config');
        assert.deepEqual(config, ['config', GA_ID, { anonymize_ip: true }]);
    });

    it('is switched off and its cookies are deleted when the choice is withdrawn', async () => {
        const c = await pageLoad();
        c.acceptAll();
        assert.equal(globalThis[FLAG], false);

        cookies.length = 0;
        c.save({ analytics: false, maps: true });

        assert.equal(globalThis[FLAG], true);
        const names = new Set(cookies.map((cookie) => cookie.split('=')[0]));
        assert.deepEqual([...names].sort(), ['_ga', '_ga_PW8BBXXBKM', '_gid']);
        assert.ok(cookies.every((cookie) => cookie.includes('expires=Thu, 01 Jan 1970')));
        assert.ok(cookies.some((cookie) => cookie.includes('domain=.fcg-villach.at')));
    });

    it('can be allowed again later without loading the script twice', async () => {
        const c = await pageLoad();
        c.acceptAll();
        c.rejectAll();
        c.acceptAll();

        assert.equal(globalThis[FLAG], false);
        assert.equal(scripts.length, 1);
    });

    it('is blocked from the start for visitors who never agreed', async () => {
        await pageLoad();

        assert.equal(globalThis[FLAG], true);
    });
});

describe('settings from the footer', () => {
    it('reopens the banner without losing the saved choice', async () => {
        const c = await pageLoad();
        c.save({ analytics: false, maps: true });
        assert.equal(c.bannerVisible.value, false);

        c.openSettings();

        assert.equal(c.bannerVisible.value, true);
        assert.deepEqual(c.consent.value, { analytics: false, maps: true });
        assert.equal(c.mapsAllowed.value, true);

        c.save({ analytics: false, maps: true });
        assert.equal(c.bannerVisible.value, false);
    });
});

describe('browsers without storage', () => {
    it('still work for the current visit', async () => {
        installBrowser();
        throwOnStorage = true;
        const c = (await import(`${MODULE}?load=${++counter}`)).useCookieConsent();

        assert.equal(c.consent.value, null);

        c.save({ analytics: false, maps: true });

        assert.equal(c.mapsAllowed.value, true);
        assert.equal(c.bannerVisible.value, false);
    });
});
