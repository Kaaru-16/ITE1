import { post } from './portal-api.js';

const panel = document.getElementById('bookingPayments');
const part = name => panel.querySelector(`[data-payment-${name}]`);
const dueForm = part('due-form');
const recordForm = part('record-form');
const retry = part('retry');
const formatDate = new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'UTC' });
let active;

function dateLabel(date) {
    return formatDate.format(new Date(date + 'T00:00:00Z'));
}

export function formatPaymentAmount(amount) {
    const [pesos, cents] = amount.split('.');
    return `PHP ${BigInt(pesos).toLocaleString('en-PH')}.${cents}`;
}

export function paymentPreferenceLabel({ preference, preferred_method }) {
    if (preference === 'later') return 'Pay later';
    if (preference !== 'instructions') return '';
    return preferred_method
        ? `Payment instructions requested · ${preferred_method}`
        : 'Payment instructions requested';
}

// Payment status pill: Unpaid, Partially paid, Paid, or red Overdue once the due date has passed (portal.css).
export function paymentBadge(payment, badge = document.createElement('span')) {
    badge.textContent = payment.status;
    badge.className = `status-badge payment-${payment.overdue ? 'Overdue' : payment.status.replace(/\s+/g, '-')}`;
    return badge;
}

function feedback(message, error = false) {
    const notice = part('message');
    notice.textContent = message;
    notice.className = error ? 'alert-box' : 'field-value';
}

function renderPayments(data, populateDueDate = true) {
    const { payment, can_edit, today } = data;
    for (const name of ['total', 'paid', 'balance']) {
        part(name).textContent = formatPaymentAmount(payment[name]);
    }
    paymentBadge(payment, part('status'));
    part('due').textContent = payment.due_date && payment.balance !== '0.00'
        ? `${payment.overdue ? 'Overdue since' : 'Balance due'} ${dateLabel(payment.due_date)}`
        : '';
    const preference = paymentPreferenceLabel(payment);
    part('preference').textContent = preference;
    part('preference').hidden = !preference;
    if (populateDueDate) dueForm.elements.due_date.value = payment.due_date ?? '';
    recordForm.elements.amount.max = payment.balance;
    // Start on the method the traveler asked instructions for (e.g. GCash); staff can still change it.
    if (!recordForm.elements.method.value) recordForm.elements.method.value = payment.preferred_method_code ?? '';
    recordForm.elements.received_on.max = today;
    dueForm.elements.due_date.min = [today, payment.due_date].filter(Boolean).sort()[0];
    dueForm.hidden = !can_edit;
    recordForm.hidden = !can_edit || payment.balance === '0.00';
    part('empty').hidden = payment.entries.length > 0;
    const entries = payment.entries.map(entry => {
        const item = document.createElement('li');
        item.className = 'field-value';
        item.textContent = [dateLabel(entry.received_on), formatPaymentAmount(entry.amount), entry.method, entry.receipt_reference]
            .filter(Boolean).join(' · ');
        return item;
    });
    part('history').replaceChildren(...entries);
    part('content').hidden = false;
}

export async function openBookingPayments(reference, onChange) {
    const view = { reference, onChange, requestKey: null, pending: false };
    active = view;
    dueForm.reset();
    recordForm.reset();
    for (const form of [dueForm, recordForm]) form.querySelector('button').disabled = false;
    retry.hidden = true;
    part('content').hidden = true;
    feedback('Loading payments…');
    const data = await post('booking_payments', { reference });
    if (active !== view) return;
    if (data.error) {
        feedback(data.error, true);
        retry.hidden = false;
        return;
    }
    feedback('');
    renderPayments(data);
    recordForm.elements.received_on.value = data.today;
}

retry.addEventListener('click', () => openBookingPayments(active.reference, active.onChange));

async function save(event, action, successMessage) {
    event.preventDefault();
    const view = active;
    if (!view || view.pending) return;
    const form = event.currentTarget;
    const fields = Object.fromEntries(new FormData(form));
    const recording = form === recordForm;
    if (recording) {
        // Reuse this key if a response goes missing after the receipt was saved.
        view.requestKey ??= Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        fields.request_key = view.requestKey;
    }
    view.pending = true;
    for (const item of [dueForm, recordForm]) item.querySelector('button').disabled = true;
    feedback('Saving…');
    const data = await post(action, { ...fields, reference: view.reference });
    if (data.success) {
        const { entries, ...summary } = data.payment;
        view.onChange(view.reference, summary);
    }
    if (active !== view) return;
    view.pending = false;
    for (const item of [dueForm, recordForm]) item.querySelector('button').disabled = false;
    if (!data.success) {
        feedback(data.error || 'The payment change could not be saved.', true);
        return;
    }
    if (recording) {
        view.requestKey = null;
        recordForm.reset();
        recordForm.elements.received_on.value = data.today;
    }
    renderPayments(data, !recording);
    feedback(successMessage);
}

dueForm.addEventListener('submit', event => save(event, 'set_payment_due_date', 'Due date saved.'));
recordForm.addEventListener('submit', event => save(event, 'record_payment', 'Payment recorded.'));
