// Pop-up messages (public site and Guild Portal) fade out 1.5 seconds after they appear: saved notices,
// warnings and errors alike. Messages shown later by scripts or loaded pages are caught too. Field errors stay.
(() => {
    const POPUPS = '.account-flash, .departure-notice, .alert-box, .save-toast, [data-payment-message]';
    const SHOWN_FOR = 1500;
    const FADE = 400; // matches .popup-hiding in shared/css/motion.css
    const scheduled = new WeakMap(); // element -> { text } of its latest message

    function hide(el) {
        el.classList.add('popup-hiding');
        setTimeout(() => {
            el.classList.remove('popup-hiding');
            // Page messages go away; script-owned ones are emptied so the script can show them again.
            if (el.matches('.account-flash, .departure-notice')) el.remove();
            else {
                el.textContent = '';
                el.classList.add('hidden');
            }
        }, FADE);
    }

    function check() {
        for (const el of document.querySelectorAll(POPUPS)) {
            const text = el.textContent.trim();
            if (!text || !el.getClientRects().length || scheduled.get(el)?.text === text) continue;
            const message = { text };
            scheduled.set(el, message);
            setTimeout(() => {
                if (scheduled.get(el) !== message) return; // a newer message started its own wait
                scheduled.delete(el);
                if (el.textContent.trim() === text) hide(el);
            }, SHOWN_FOR);
        }
    }

    check();
    new MutationObserver(check).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['class', 'hidden'] });
})();