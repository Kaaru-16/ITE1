// Departure editor: the return date follows the chosen package's tour length.
export function bindReturnDate(view) {
    const addDays = (iso, days) => {
        const date = new Date(iso + 'T00:00:00Z');
        date.setUTCDate(date.getUTCDate() + days);
        return date.toISOString().slice(0, 10);
    };

    view.addEventListener('input', event => {
        const form = event.target.closest('.departure-editor form');
        if (!form || !['start_date', 'package_id'].includes(event.target.name)) return;
        const { start_date: start, package_id: pkg, end_date: end } = form.elements;
        const days = JSON.parse(pkg.dataset.packageDays || '{}')[pkg.value];
        // Day one is the departure date.
        end.value = start.value && days ? addDays(start.value, days - 1) : '';
    });
}
