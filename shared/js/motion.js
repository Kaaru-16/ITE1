// Page motion for the public site, the traveler pages and the Guild Portal. ../css/motion.css has the look and the timing.
import { reduceMotion, sparksBehindSand } from './stars.js';

const root = document.documentElement;
// Works out the styles before the first frame: until then Chromium has not read @view-transition and would drop the sweep.
void getComputedStyle(root).viewTransitionName;
// The sand pictures. Browsers load masks in CORS mode; only the same mode reuses the copy.
const sand = [['star-sand-mask', 'anonymous'], ['star-sand', null]].map(([name, crossOrigin]) =>
    Object.assign(new Image(), { crossOrigin, src: new URL(`../image/${name}.webp`, import.meta.url).href }));
// Until they are loaded the old view stays whole: a mask without its picture would hide it for a moment.
const showSand = () => Promise.all(sand.map(image => image.decode())).then(() => root.classList.add('sand-ready'), () => {});

// Entrances wait for the sand (--arrive) only while it falls. What opens later, such as filtered rows, comes in at once.
let settled;
function arrive(transition) {
    clearTimeout(settled);
    root.classList.add('swept');
    transition.ready.then(sparksBehindSand, () => {});
    transition.finished.finally(() => {
        settled = setTimeout(() => root.classList.remove('swept'), 1000);
    });
}

// Another click may stop a sweep before it starts; that is no error.
const allowSkip = transition => transition.ready.catch(() => {});

// Sand sweep: the old view breaks into sand from top to bottom, over the new one.
export function sweep(update) {
    if (reduceMotion.matches || !document.startViewTransition) return update();
    root.classList.add('page-out');
    const transition = document.startViewTransition(() => {
        root.classList.remove('page-out');
        showSand();
        arrive(transition);
        return update();
    });
    allowSkip(transition);
    return transition.updateCallbackDone;
}

// The same page again behind the sweep (signing out of the Guild Portal).
export function sweepReload() {
    root.classList.add('page-out');
    location.replace(location.pathname + location.search);
}

// The sweep from one page to the next. A page that only reloads itself (new filters, a saved form) fades instead.
const samePage = url => Boolean(url) && new URL(url).pathname === location.pathname;
addEventListener('pageswap', ({ activation, viewTransition }) => {
    if (!viewTransition) return;
    allowSkip(viewTransition);
    if (samePage(activation?.entry?.url)) return;
    root.classList.add('page-out');
    viewTransition.finished.finally(() => root.classList.remove('page-out'));
});
addEventListener('pagereveal', ({ viewTransition }) => {
    if (!viewTransition) return;
    allowSkip(viewTransition);
    showSand();
    if (!samePage(window.navigation?.activation?.from?.url)) arrive(viewTransition);
});

// Where the mouse is on a card, a picture or a scene: --x and --y go from -1 to 1. The style sheets tilt, move and light it from that.
addEventListener('pointermove', ({ pointerType, target, clientX, clientY }) => {
    const item = pointerType === 'mouse' && target.closest?.('.card, .journey-photo, .discovery-hero, .destination-scene, .account-card, .departure-panel, .kpi-card, .panel-card');
    if (!item) return;
    const { left, top, width, height } = item.getBoundingClientRect();
    item.style.setProperty('--x', (clientX - left) / width * 2 - 1);
    item.style.setProperty('--y', (clientY - top) / height * 2 - 1);
});

// The first page of a visit waits behind "Now loading" until its pictures are in.
async function showLoader() {
    try {
        if (reduceMotion.matches || sessionStorage.getItem('visited')) return;
        sessionStorage.setItem('visited', '1');
    } catch {
        return; // Without storage every page would look like the first one.
    }
    const loader = document.createElement('div');
    loader.className = 'page-loader';
    loader.setAttribute('role', 'status');
    loader.innerHTML = `Now loading<span class="seven-stars">${'<i></i>'.repeat(7)}</span>`;
    root.classList.add('first-visit', 'loading');
    document.body.append(loader);

    const wait = time => new Promise(done => setTimeout(done, time));
    const loaded = new Promise(done => addEventListener('load', done, { once: true }));
    await Promise.all([wait(1500), Promise.race([loaded, wait(5000)])]);
    sweep(() => {
        loader.remove();
        root.classList.remove('loading');
    });
}
showLoader();
