// Departure filters apply as soon as a choice changes; the search box applies on Enter or when it loses focus.
(() => {
    const form = document.querySelector('.departure-filters');
    if (!form) return;
    form.addEventListener('change', ({ target }) => {
        // Typing a date fires a change per digit; wait for a four-digit year.
        if (target.type === 'date' && target.value && target.value < '1000') return;
        // Destination cities belong to a nation, so a new nation starts from any city.
        if (target.name === 'nation') form.elements.city.value = '';
        form.requestSubmit();
    });
})();
