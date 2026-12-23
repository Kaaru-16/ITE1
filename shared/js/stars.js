// Four-point stars above the page: where you click, behind the mouse, around what you point at, behind the falling sand,
// and shooting stars now and then. ../css/motion.css has their colours.
export const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)');

const canvas = Object.assign(document.createElement('canvas'), { className: 'stars', popover: 'manual', ariaHidden: 'true' });
const pen = canvas.getContext('2d');
const shape = new Path2D('M0-40Q5-5 32 0 5 5 0 40-5 5-32 0-5-5 0-40');
const pictures = {};
let waiting = [];
let flying = [];
let last = 0;
let scrolled = 0;

export const random = (low, high) => low + Math.random() * (high - low);

// What belongs to a nation has the colour of its element, everything else those of --stars.
function colorsOf(item) {
    const style = getComputedStyle(item);
    const element = style.getPropertyValue('--element').trim();
    return element ? [element, element, '#fff6db'] : style.getPropertyValue('--stars').split(',').map(color => color.trim());
}

// Adds stars over some seconds, in the colours of an item. make(part) places each one when its turn comes; part runs from 0 to 1.
export function sparkle(count, seconds, make, item = document.body) {
    if (reduceMotion.matches || document.hidden) return;
    const now = performance.now();
    const colors = colorsOf(item);
    const idle = !waiting.length && !flying.length;
    for (let i = 0; i < count; i++) waiting.push({ time: now + seconds * 1000 * i / count, part: i / count, make, colors });
    if (!idle) return;
    if (!canvas.isConnected) document.body.append(canvas);
    canvas.showPopover?.(); // Above everything, open dialogs too.
    last = now;
    scrolled = scrollY;
    requestAnimationFrame(draw);
}

function draw(now) {
    if (now - last > 1000) waiting = []; // The page was hidden or left for a while.
    const passed = Math.min(now - last, 50) / 1000;
    last = now;
    for (const { part, make, colors } of waiting.filter(star => star.time <= now)) {
        flying.push({
            age: 0, life: random(.6, 1.3), size: random(4, 11), vx: random(-30, 30), vy: random(-30, 30),
            color: colors[Math.floor(random(0, colors.length))], ...make(part),
        });
    }
    waiting = waiting.filter(star => star.time > now);
    flying = flying.filter(star => (star.age += passed) < star.life);

    const [width, height] = [innerWidth, innerHeight].map(size => Math.round(size * devicePixelRatio));
    if (canvas.width !== width || canvas.height !== height) Object.assign(canvas, { width, height });
    pen.setTransform(devicePixelRatio, 0, 0, devicePixelRatio, 0, 0);
    pen.clearRect(0, 0, innerWidth, innerHeight);
    for (const star of flying) {
        star.y -= scrollY - scrolled; // They stay with the page.
        move(star, passed);
        paint(star);
    }
    cutOut(document.querySelector('.companion img, .photo-dialog[open] canvas'));
    scrolled = scrollY;
    if (waiting.length || flying.length) requestAnimationFrame(draw);
    else canvas.hidePopover?.();
}

function move(star, passed) {
    if (star.ring) return;
    star.x += star.vx * passed;
    star.y += star.vy * passed;
    if (star.tail) return; // Shooting stars keep their speed; the others slow down and sink.
    star.vx *= 1 - 3 * passed;
    star.vy += (40 - 3 * star.vy) * passed;
}

function paint(star) {
    const { x, y, age, life, tail, color } = star;
    const size = star.size * (.8 + .2 * Math.sin(age * 16 + life * 99)); // It twinkles.
    pen.globalAlpha = Math.min(1, age * 10, 2 - 2 * age / life);
    if (star.ring) return paintRing(star);
    if (tail) paintTail(star);
    pen.drawImage(pictures[color] ??= picture(color), x - size * 1.56, y - size * 1.87, size * 3.12, size * 3.75);
}

function paintTail({ x, y, vx, vy, size, tail, color }) {
    const reach = tail / Math.hypot(vx, vy);
    const end = [x - vx * reach, y - vy * reach];
    const light = pen.createLinearGradient(x, y, ...end);
    light.addColorStop(0, color);
    light.addColorStop(1, `${color}00`);
    pen.strokeStyle = light;
    pen.lineWidth = size / 4;
    pen.beginPath();
    pen.moveTo(x, y);
    pen.lineTo(...end);
    pen.stroke();
}

// The ring of a click: it grows fast, then slower, and gets thinner.
function paintRing({ x, y, age, life, ring, color }) {
    const left = 1 - age / life;
    pen.strokeStyle = color;
    pen.lineWidth = 4 * left;
    pen.beginPath();
    pen.arc(x, y, ring * (1 - left ** 3), 0, 2 * Math.PI);
    pen.stroke();
}

// Paimon and the photo in the photo editor stand in front of the stars: their shape is cut out of them.
function cutOut(image) {
    if (!image || image.naturalWidth === 0) return; // On other pages, or still loading.
    const { x, y, width, height } = image.getBoundingClientRect();
    pen.globalAlpha = 1;
    pen.globalCompositeOperation = 'destination-out';
    pen.drawImage(image, x, y, width, height);
    pen.globalCompositeOperation = 'source-over';
}

// A star with its glow, drawn once for each colour.
function picture(color) {
    const image = Object.assign(document.createElement('canvas'), { width: 100, height: 120 });
    const brush = image.getContext('2d');
    brush.translate(50, 60);
    Object.assign(brush, { fillStyle: color, shadowColor: color, shadowBlur: 18 });
    brush.fill(shape);
    brush.fill(shape);
    brush.scale(.7, .7);
    brush.fillStyle = '#fffdf4';
    brush.fill(shape);
    return image;
}

// What the falling sand leaves behind (--sand in motion.css goes from -480px to 100vh; its edge is 190px lower).
export function sparksBehindSand() {
    const seconds = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--sweep')) / 1000;
    sparkle(Math.max(60, innerWidth / 8), seconds, part => ({
        life: random(.6, 1.7),
        size: random(4, 15),
        x: random(0, innerWidth),
        y: part * (innerHeight + 480) - 290 + random(-130, 30),
        vy: random(60, 420),
    }));
}

addEventListener('pointerdown', ({ clientX: x, clientY: y, target }) => {
    sparkle(1, 0, () => ({ x, y, life: .7, ring: 70 }), target);
    sparkle(18, 0, () => {
        const turn = random(0, 2 * Math.PI);
        const speed = random(80, 420);
        return { x, y, vx: Math.cos(turn) * speed, vy: Math.sin(turn) * speed };
    }, target);
}, true);

// Stars around the edge of an item; a big one has more.
export function sparkleAround(item) {
    const { width, height } = item.getBoundingClientRect();
    sparkle(Math.min(30, (width + height) / 20), .4, () => {
        const { left, top, width, height } = item.getBoundingClientRect();
        const flat = Math.random() < width / (width + height); // on the top or bottom edge, else on a side
        const [along, edge] = [Math.random(), Math.round(Math.random())];
        return { x: left + (flat ? along : edge) * width, y: top + (flat ? edge : along) * height };
    }, item);
}

// A page title brings stars along when it comes in, and so does a new profile photo.
addEventListener('animationstart', ({ animationName, target }) => {
    if (animationName === 'rise' && target.matches('h1') || target.matches('.profile-photo-pick img')) sparkleAround(target);
});

// The staff workspace is calmer, so its tables stay easy to read: no trail, no shooting stars, and only the main buttons sparkle.
const atWork = () => document.body.classList.contains('workspace-mode');
addEventListener('pointerover', ({ pointerType, target, relatedTarget }) => {
    if (pointerType !== 'mouse') return;
    const item = target.closest?.(atWork() ? '.btn-gold-full, .departure-button' : 'a, button, summary, article, .story-panel, .journey-photo, .profile-photo-pick');
    if (item && !item.contains(relatedTarget)) sparkleAround(item);
});

// A dialog opens above the stars, so they come back on top and sparkle around it.
addEventListener('toggle', ({ target, newState }) => {
    if (newState !== 'open' || !target.matches('dialog')) return;
    if (canvas.isConnected) {
        canvas.hidePopover();
        canvas.showPopover();
    }
    sparkleAround(target);
}, true);

let trail = [0, 0];
addEventListener('pointermove', ({ pointerType, clientX: x, clientY: y, target }) => {
    if (pointerType !== 'mouse' || Math.hypot(x - trail[0], y - trail[1]) < 10 || atWork()) return;
    trail = [x, y];
    sparkle(1, 0, () => ({ x: x + random(-6, 6), y: y + random(-6, 6), size: random(3, 8), life: random(.4, 1) }), target);
});
setInterval(() => atWork() || sparkle(random(1, 4), 2, () => ({
    life: random(.8, 1.3),
    size: random(8, 14),
    tail: random(150, 320),
    x: random(.25, 1.2) * innerWidth,
    y: random(-.1, .4) * innerHeight,
    vx: -random(550, 900),
    vy: random(280, 460),
})), 4000);
