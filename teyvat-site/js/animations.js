// Public site motion; css/motion.css does the rest.
import { sweep } from "../../shared/js/motion.js";
import { random, reduceMotion, sparkle } from "../../shared/js/stars.js";

const slides = new WeakMap();
const titles = ".section-head, .guild-story h2, .faq-intro, .journey-gallery h2";
const sections = titles + ", .card, .card-note, .story-panel, .guild-founder, .faq-item, .journey-places figure, .journey-day, .package-inclusions";

function slideIn(element, distance, { duration = 800, delay = 0 } = {}) {
    if (!element || reduceMotion.matches) return;

    slides.get(element)?.cancel();
    const animation = element.animate(
        [{ opacity: 0, translate: "0 " + distance + "px" }, { opacity: 1, translate: "none" }],
        { duration, delay, easing: "ease", fill: "backwards" }
    );
    slides.set(element, animation);
}

// A link to another part of this page sweeps there. Its title then rises from far below and the other blocks follow.
document.addEventListener("click", event => {
    const link = event.target.closest("a[href*='#']");
    if (!link || !document.startViewTransition || event.defaultPrevented) return;
    if (event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    if (link.pathname !== location.pathname || !document.getElementById(link.hash.slice(1))) return;

    event.preventDefault();
    sweep(() => {
        location.assign(link.href);
        const visible = [...document.querySelectorAll(sections)].filter(item => {
            const { top, bottom } = item.getBoundingClientRect();
            return bottom > 0 && top < innerHeight;
        });
        visible.forEach((item, index) => {
            const title = item.matches(titles);
            slideIn(item, title ? innerHeight * .28 : 12, { duration: title ? 1000 : 640, delay: 500 + index * 80 });
        });
    });
});

// "Our Guild and Story" writes itself each time it comes into view (.unseen in css/motion.css), and stars fly off the pen.
const story = new IntersectionObserver(parts => {
    parts.forEach(({ target, isIntersecting }) => target.parentElement.classList.toggle("unseen", !isIntersecting));
}, { rootMargin: "0px 0px -15%" });
document.querySelectorAll(".guild-story h2 > span, .story-panel > p, .founder-art > img, .founder-signature").forEach(part => story.observe(part));
document.addEventListener("animationstart", ({ animationName, target }) => {
    if (animationName !== "write") return;
    const seconds = parseFloat(getComputedStyle(target).animationDuration);
    sparkle(seconds * 36, seconds, part => {
        const { left, top, width, height } = target.getBoundingClientRect();
        const [x, y] = target.matches("p") ? [Math.random(), part] : [part, Math.random()]; // down the text, or along the line
        return { x: left + x * width, y: top + y * height, vy: random(-60, 60) };
    });
});

// Page sections slide in by script only where scroll-driven CSS is missing.
if (!CSS.supports("(animation-timeline: view()) and (animation-range: entry)")) {
    const items = document.querySelectorAll(sections);
    const revealThreshold = .12;
    const maxSlideDistance = 64;
    const stagger = 600 / Math.max(items.length, 1);
    let previousScrollY = window.scrollY;
    let direction = 1;

    window.addEventListener("scroll", () => {
        const scrollY = window.scrollY;
        if (scrollY === previousScrollY) return;
        direction = scrollY < previousScrollY ? -1 : 1;
        previousScrollY = scrollY;
    }, { passive: true });

    const revealObserver = new IntersectionObserver(entries => {
        const entering = entries.filter(entry => entry.intersectionRatio >= revealThreshold);
        entering.sort((a, b) => direction * (a.boundingClientRect.top - b.boundingClientRect.top));

        entering.forEach(({ target, boundingClientRect }, index) => {
            revealObserver.unobserve(target);
            const exitObserver = direction > 0 ? exitBelowObserver : exitAboveObserver;
            exitObserver.observe(target);
            if (target.contains(document.activeElement)) return;

            const distance = Math.min(boundingClientRect.height * .3, maxSlideDistance);
            const delay = Math.min(index * stagger, 240);
            slideIn(target, direction * distance, { delay });
        });
    }, { threshold: revealThreshold });

    function rearmReveal(entries, observer) {
        for (const { target, isIntersecting } of entries) {
            if (isIntersecting) continue;
            observer.unobserve(target);
            revealObserver.observe(target);
        }
    }

    // Buffer the side the slide moves toward so its own movement cannot trigger a replay.
    const slideBuffer = (maxSlideDistance + 8) + "px";
    const exitBelowObserver = new IntersectionObserver(rearmReveal, { rootMargin: "0px 0px " + slideBuffer });
    const exitAboveObserver = new IntersectionObserver(rearmReveal, { rootMargin: slideBuffer + " 0px 0px" });

    items.forEach(element => revealObserver.observe(element));
    document.addEventListener("focusin", event => {
        const target = event.target.closest(sections);
        slides.get(target)?.finish();
    });
}

const menu = document.querySelector(".nation-menu");
menu?.addEventListener("toggle", () => {
    if (menu.open) slideIn(menu.querySelector(".nation-options"), -12, { duration: 360 });
});

document.addEventListener("ui:open", event => {
    const popup = event.target;
    if (popup.matches(".inquiry-code-list")) {
        const distance = popup.classList.contains("opens-above") ? 8 : -8;
        slideIn(popup, distance, { duration: 360 });
    } else {
        slideIn(popup, 24);
    }
});

function pressControl(event) {
    if (reduceMotion.matches) return;
    const control = event.target.closest("button:not(:disabled), a[href], summary");
    if (!control || control.closest("footer")) return;

    control.animate(
        [{ filter: "brightness(.82)" }, { filter: "brightness(1)" }],
        { duration: 160, easing: "ease-out" }
    );
}

document.addEventListener("pointerdown", event => {
    if (event.button === 0) pressControl(event);
});
document.addEventListener("click", event => {
    if (event.detail === 0) pressControl(event);
}, true);