import { bindProfileForms } from './account-settings.js';
import { formatPaymentAmount, openBookingPayments, paymentBadge, paymentPreferenceLabel } from './booking-payments.js';
import { bindFragmentView } from './fragment-view.js';
import { bindReturnDate } from './departure-dates.js';
import { post, request } from './portal-api.js';
import { sweep, sweepReload } from '../../shared/js/motion.js';
import { bindWorkspaceMenu, renderWorkspaceIdentity } from './workspace-menu.js';
import './theme.js';

const byId = id => document.getElementById(id);
const workspaceRoutes = {
    departures: 'departureInventoryView',
    bookings: 'staffQueueView',
    overview: 'adminDashboardView',
    staff: 'staffManagementView',
    packages: 'packageInventoryView',
    passengers: 'passengerRecordsView',
    account: 'profileView'
};
const adminViews = ['adminDashboardView', 'staffManagementView', 'packageInventoryView', 'passengerRecordsView'];
const fragmentPages = { departures: 'departures.php', packages: 'packages.php', passengers: 'passengers.php' };
let directorKpis = null;

let currentUser = null;
let allBookings = [];
let allUsers = [];
let activeBookingRef = null;
let bookingDetailOrigin = 'staffQueueView';
let savingBooking = false;
let departureReview = null;

const today = new Date();
let calYear = today.getFullYear();
let calMonth = today.getMonth();
let selectedDateStr = calendarDate(calYear, calMonth, today.getDate());
let staffEditId = 0;
let calendarInitialized = false;

function calendarDate(year, month, day) {
    return [year, String(month + 1).padStart(2, '0'), String(day).padStart(2, '0')].join('-');
}

function showMessage(id, message = '', success = false) {
    const element = byId(id);
    element.textContent = message;
    element.className = message ? (success ? 'alert-box success' : 'alert-box') : 'alert-box hidden';
}

function setAuthFieldError(field, message) {
    byId(field.id + 'Error').textContent = message;
    if (message) field.setAttribute('aria-invalid', 'true');
    else field.removeAttribute('aria-invalid');
}

function validateAuthForm(email, password, creatingAccount = false) {
    const emailValue = email.value.trim();
    let emailError = '';
    if (!emailValue) emailError = 'Enter your work email.';
    else if (email.validity.typeMismatch || !emailValue.split('@').at(-1).includes('.') || emailValue.length > 254) {
        emailError = 'Enter a valid work email, such as name@teyvat.example.';
    }

    let passwordError = '';
    if (!password.value) passwordError = 'Enter your password.';
    else if (creatingAccount && ([...password.value].length < 8 || new TextEncoder().encode(password.value).length > 72)) {
        passwordError = 'Use at least 8 characters and at most 72 bytes.';
    }

    setAuthFieldError(email, emailError);
    setAuthFieldError(password, passwordError);
    if (emailError || passwordError) (emailError ? email : password).focus();
    return !emailError && !passwordError;
}

function setPasswordVisibility(input, button, visible) {
    input.type = visible ? 'text' : 'password';
    const label = visible ? 'Hide password' : 'Show password';
    button.setAttribute('aria-label', label);
    button.title = label;
}

function bindPasswordVisibility(form) {
    const toggles = [...form.querySelectorAll('.password-toggle')];
    const hidePasswords = () => {
        for (const button of toggles) {
            setPasswordVisibility(byId(button.getAttribute('aria-controls')), button, false);
        }
    };

    for (const button of toggles) {
        const input = byId(button.getAttribute('aria-controls'));
        button.addEventListener('click', () => setPasswordVisibility(input, button, input.type === 'password'));
    }
    form.addEventListener('reset', hidePasswords);
    return hidePasswords;
}

function bindAuthEvents() {
    const loginForm = byId('loginForm');
    const signupForm = byId('signupForm');
    const loginAlert = byId('loginAlert');
    const signupAlert = byId('signupAlert');
    const loginEmail = byId('loginEmail');
    const loginPassword = byId('loginPassword');
    const signupEmail = byId('signupEmail');
    const signupPassword = byId('signupPassword');
    for (const [form, alert, otherForm] of [
        [loginForm, loginAlert, signupForm],
        [signupForm, signupAlert, loginForm]
    ]) {
        const view = form.closest('.auth-card');
        const hidePassword = bindPasswordVisibility(form);
        form.addEventListener('input', event => {
            setAuthFieldError(event.target, '');
            alert.textContent = '';
        });
        view.querySelector('.auth-switch-link a').addEventListener('click', event => {
            event.preventDefault();
            hidePassword();
            view.classList.add('hidden');
            otherForm.closest('.auth-card').classList.remove('hidden');
            otherForm.querySelector('input[type="email"]').focus();
        });
    }

    loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        loginAlert.textContent = '';
        if (!validateAuthForm(loginEmail, loginPassword)) return;
        const button = loginForm.querySelector('[type=submit]');
        if (button.disabled) return;
        button.disabled = true;
        const data = await post('login', { email: loginEmail.value.trim(), password: loginPassword.value });
        button.disabled = false;
        if (!data.success) {
            loginAlert.textContent = data.message || data.error || 'Sign-in failed. Try again.';
            return;
        }
        loginForm.reset();
        currentUser = data.user;
        sweep(enterWorkspace);
    });

    const nameDialog = byId('signupNameDialog');
    const nameForm = byId('signupNameForm');
    signupForm.addEventListener('submit', (e) => {
        e.preventDefault();
        signupAlert.textContent = '';
        if (validateAuthForm(signupEmail, signupPassword, true)) nameDialog.showModal();
    });
    byId('cancelSignupName').addEventListener('click', () => nameDialog.close());
    nameForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const name = byId('signupName').value;
        const email = signupEmail.value.trim();
        const password = signupPassword.value;

        const button = e.submitter || nameForm.querySelector('[type=submit]');
        button.disabled = true;
        const data = await post('signup', { name, email, password });
        button.disabled = false;
        nameDialog.close();

        signupAlert.classList.toggle('success', Boolean(data.success));
        signupAlert.textContent = data.message || data.error || 'The request could not be sent.';
        if (data.success) {
            signupForm.reset();
            nameForm.reset();
        }
    });
}

function bindWorkspaceNavigation() {
    const close = bindWorkspaceMenu({
        onEscape(event) {
            if (!byId('bookingDetailView').classList.contains('hidden')) {
                event.preventDefault();
                returnFromBookingDetail();
            }
        },
        afterSignOut: sweepReload
    });
    document.querySelectorAll('[data-workspace-view]').forEach(link => {
        link.addEventListener('click', () => {
            close();
            const section = link.dataset.workspaceView;
            const route = Object.keys(workspaceRoutes).find(key => workspaceRoutes[key] === section);
            if (!route || (adminViews.includes(section) && currentUser?.role !== 'admin')) return;
            const url = new URL(location.href);
            if (url.searchParams.get('view') !== route) {
                url.search = '';
                url.hash = '';
                url.searchParams.set('view', route);
                history.pushState(null, '', url);
            }
            openWorkspaceLocation();
        });
    });
    window.addEventListener('popstate', () => {
        if (!currentUser) return;
        close();
        openWorkspaceLocation();
    });
}

function openWorkspaceView(id, fragmentUrl, refresh = true) {
    switchSection(id, refresh);
    const route = Object.keys(workspaceRoutes).find(key => workspaceRoutes[key] === id);
    fragmentViews[route]?.(fragmentUrl);
    window.scrollTo(0, 0);
    const heading = byId(id).querySelector('.page-title');
    if (heading) {
        heading.tabIndex = -1;
        heading.focus({ preventScroll: true });
    }
}

function openWorkspaceLocation(refresh = true) {
    const url = new URL(location.href);
    const route = url.searchParams.get('view');
    const isAdmin = currentUser.role === 'admin';
    const view = Object.hasOwn(workspaceRoutes, route) ? workspaceRoutes[route] : null;
    const allowedView = view && (isAdmin || !adminViews.includes(view));
    const fragmentUrl = allowedView && fragmentPages[route] ? new URL(fragmentPages[route], url) : null;
    if (fragmentUrl) {
        url.searchParams.delete('view');
        fragmentUrl.search = url.search;
        fragmentUrl.hash = url.hash;
    }
    const id = allowedView ? view : workspaceRoutes[isAdmin ? 'overview' : 'bookings'];
    const open = () => openWorkspaceView(id, fragmentUrl, refresh);
    // Only a change from another view gets the sand sweep.
    if (document.querySelector(`#appWorkspace > .workspace-section:not(.hidden, #${id})`)) sweep(open);
    else open();
}

async function checkSession() {
    const data = await request('session');
    if (data.authenticated && data.user) {
        currentUser = data.user;
        enterWorkspace();
    } else if (!currentUser) {
        setAuthVisible(true);
        byId('loginAlert').textContent = data.error || '';
    }
}

function setAuthVisible(visible) {
    document.body.classList.toggle('auth-mode', visible);
    document.body.classList.toggle('workspace-mode', !visible);
    byId('authContainer').classList.toggle('hidden', !visible);
    byId('authThemeWrap').classList.toggle('hidden', !visible);
}

async function enterWorkspace() {
    setAuthVisible(false);
    byId('topNav').classList.remove('hidden');
    byId('workspaceSidebar').classList.remove('hidden');
    byId('appWorkspace').classList.remove('hidden');

    renderWorkspaceIdentity(currentUser);

    if (!await loadDashboardData() || document.querySelector('#appWorkspace > .workspace-section:not(.hidden)')) return;
    openWorkspaceLocation(false);
}

function switchSection(sectionId, refresh = true) {
    const sections = [...Object.values(workspaceRoutes), 'bookingDetailView'];
    if (!sections.includes(sectionId)) return;
    if (adminViews.includes(sectionId) && currentUser?.role !== 'admin') return;
    document.body.classList.toggle('figma-workspace', ['staffQueueView', 'bookingDetailView', 'profileView', 'departureInventoryView',
        'packageInventoryView', 'passengerRecordsView'].includes(sectionId));
    const activeView = sectionId === 'bookingDetailView' ? 'staffQueueView' : sectionId;
    document.querySelectorAll('[data-workspace-view]').forEach(link => {
        if (link.dataset.workspaceView === activeView) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
    });
    for (const id of sections) {
        byId(id).classList.toggle('hidden', id !== sectionId);
    }
    if (sectionId === 'profileView') resetProfileForms();
    if (refresh) refreshBookings();
}

function assigneeValue(booking) {
    return String(booking.assigned_user_id ?? 'Unassigned');
}

async function loadDashboardData() {
    const data = await request('dashboard_data');
    if (!data.user) {
        if (data.httpStatus === 401) location.reload();
        else window.alert(data.error || 'The workspace could not load.');
        return false;
    }
    renderDashboardData(data);
    return true;
}

function renderDashboardData(data) {
    const changedRole = data.user.role !== currentUser.role;
    currentUser = data.user;
    if (changedRole) {
        renderWorkspaceIdentity(currentUser);
        if (currentUser.role !== 'admin' && adminViews.some(id => !byId(id).classList.contains('hidden'))) {
            openWorkspaceLocation(false);
        }
    }
    allBookings = data.bookings || [];
    allUsers = data.users || [];
    directorKpis = data.kpis || null;
    const admin = currentUser.role === 'admin';
    const canReview = admin || ['review', 'review_all'].includes(currentUser.booking_access);
    byId('assigneeFilter').classList.toggle('hidden', !admin);
    byId('detailAssigneeSelect').disabled = !admin;
    byId('detailStatusSelect').disabled = !canReview;
    byId('saveBookingBtn').classList.toggle('hidden', !canReview);
    populateStaffDropdowns();
    updateBookingButtons();
    renderStaffQueue();
    if (admin) {
        renderAdminDashboard();
        renderStaffApprovals();
    }
}

let refreshingBookings = false;

function showingBookingSummary() {
    return currentUser && document.visibilityState === 'visible'
        && ['staffQueueView', 'adminDashboardView'].some(id => !byId(id).classList.contains('hidden'));
}

async function refreshBookings() {
    if (refreshingBookings || !showingBookingSummary()) return;
    refreshingBookings = true;
    const previousBookings = allBookings;
    const previousUsers = allUsers;
    try {
        const data = await request('dashboard_data');
        // Leave active forms alone and discard results overtaken by a local save.
        if (!showingBookingSummary() || previousBookings !== allBookings || previousUsers !== allUsers) return;
        if (data.httpStatus === 401) {
            location.reload();
        } else if (data.user && (data.user.role !== currentUser.role || data.user.booking_access !== currentUser.booking_access
            || JSON.stringify(data.bookings) !== JSON.stringify(previousBookings)
            || JSON.stringify(data.users) !== JSON.stringify(previousUsers))) {
            renderDashboardData(data);
        }
    } finally {
        refreshingBookings = false;
    }
}

function bindWorkspaceEvents() {
    bindWorkspaceNavigation();
    byId('addStaffBtn').addEventListener('click', () => openStaffEditor());
    byId('cancelStaffBtn').addEventListener('click', () => byId('staffEditor').close());
    byId('staffEditorForm').addEventListener('submit', saveStaffEditor);
    byId('searchInput').addEventListener('input', renderStaffQueue);
    for (const id of ['nationFilter', 'statusFilter', 'assigneeFilter']) {
        byId(id).addEventListener('change', renderStaffQueue);
    }

    byId('reviewDeparture').addEventListener('change', () => {
        renderReviewCapacity();
        const feedback = byId('saveToast');
        if (feedback.classList.contains('alert-box')) feedback.classList.add('hidden');
    });
    byId('saveBookingBtn').addEventListener('click', saveBookingChanges);

    bindCalendarNavigation(byId('bookingCalendar'));
}

function canAssignBookings(user) {
    return user.role === 'staff' && user.status === 'approved' && user.booking_access !== 'none';
}

function updateBookingButtons() {
    byId('saveBookingBtn').disabled = savingBooking;
}

async function loadReviewCapacity(booking) {
    const view = { booking };
    departureReview = view;
    byId('reviewDepartureField').hidden = true;
    byId('reviewDeparture').replaceChildren();
    byId('reviewCapacity').textContent = 'Checking departure capacity…';
    Object.assign(byId('detailStatusSelect').querySelector('option[value="Confirmed"]'), { disabled: false, textContent: 'Confirmed' });
    const data = await post('booking_departures', { reference: booking.reference });
    if (departureReview !== view || activeBookingRef !== booking.reference) return;
    if (data.error) {
        byId('reviewCapacity').textContent = data.error;
        return;
    }
    Object.assign(view, data);
    const select = byId('reviewDeparture');
    // With no departure that fits, the Director can confirm onto a new one copied from the package's latest departure.
    const offerNew = view.template && !view.departures.some(d => d.slots >= booking.guests);
    if (!view.linked && (view.departures.length || offerNew) && booking.status !== 'Confirmed' && !byId('detailStatusSelect').disabled) {
        select.add(offerNew
            ? new Option(`New departure on ${formatDisplayDate(booking.travel_date)} · ${Math.max(view.template.capacity, booking.guests)} seats`, 'new', true, true)
            : new Option('Choose a departure', ''));
        for (const departure of view.departures) {
            const option = new Option(`${departure.code} · ${departure.slots} seats left`, departure.id);
            option.disabled = departure.slots < booking.guests;
            select.add(option);
        }
        byId('reviewDepartureField').hidden = false;
    }
    renderReviewCapacity();
}

function renderReviewCapacity() {
    const { booking, linked, departures, expired, other_price: otherPrice } = departureReview;
    const departure = linked ? departures[0] : departures.find(d => d.id === byId('reviewDeparture').value);
    const creating = !linked && byId('reviewDeparture').value === 'new';
    let message, canAdd = false;
    if (creating) {
        message = `No ${booking.package} departure fits on ${formatDisplayDate(booking.travel_date)}. Confirming adds one with the details of `
            + `${departureReview.template.code}; you can change it later in Departure inventory.`;
    } else if (departure) {
        message = `${departure.slots} of ${departure.capacity} seats available`;
        message += booking.status === 'Confirmed'
            ? ` · ${seatCount(booking.guests)} reserved for this booking.` : ` · ${seatCount(booking.guests)} needed.`;
    } else if (booking.status === 'Confirmed' && !linked) {
        message = 'This booking was confirmed without a scheduled departure.';
    } else if (departures.some(d => d.slots >= booking.guests)) {
        message = byId('detailStatusSelect').disabled
            ? `${seatCount(booking.guests)} needed. A matching departure has enough seats.`
            : `${seatCount(booking.guests)} needed. Select a departure to confirm.`;
    } else if (expired) {
        message = 'This travel date has passed, so no departure can be scheduled for it.';
    } else {
        // Confirming needs a departure on this exact date with enough seats.
        canAdd = currentUser.role === 'admin';
        // Departures priced differently from the invoice are not offered (the server would refuse them).
        message = (departures.length
            ? `${booking.package} departures on ${formatDisplayDate(booking.travel_date)} have too few seats left: ${seatCount(booking.guests)} needed.`
            : otherPrice
                ? `${booking.package} departures on ${formatDisplayDate(booking.travel_date)} have a different price from this booking's invoice.`
                : `No ${booking.package} departure is scheduled on ${formatDisplayDate(booking.travel_date)}.`)
            + (canAdd ? ' To confirm this booking,' : ' Ask the Director to add one before confirming.');
    }
    // Confirmed waits until the booking has a departure with enough seats.
    const status = byId('detailStatusSelect'), confirm = status.querySelector('option[value="Confirmed"]');
    confirm.disabled = booking.status !== 'Confirmed' && !linked && !creating && !(departure?.slots >= booking.guests);
    confirm.textContent = confirm.disabled ? 'Confirmed (needs a departure)' : 'Confirmed';
    if (confirm.disabled && confirm.selected) status.value = booking.status;
    const note = byId('reviewCapacity');
    note.textContent = message;
    if (canAdd) note.append(' ', addDepartureLink(booking, departureReview.package_id));
}

function seatCount(count) {
    return `${count} seat${count === 1 ? '' : 's'}`;
}

// Director shortcut: the Add departure form prefilled with this booking's package, date and rate.
function addDepartureLink(booking, packageId) {
    const link = document.createElement('a');
    link.className = 'action-link';
    link.href = 'index.php?' + new URLSearchParams({ view: 'departures', new: 1, package_id: packageId,
        start_date: booking.travel_date, price: booking.rate.toFixed(2) }) + '#departure-editor';
    link.textContent = 'add a departure for this date.';
    return link;
}

async function saveBookingChanges() {
    if (savingBooking || !activeBookingRef) return;
    const reference = activeBookingRef;
    const status = byId('detailStatusSelect').value;
    const assigned_to = byId('detailAssigneeSelect').value;

    savingBooking = true;
    updateBookingButtons();
    const data = await post('update_booking', { reference, status, assigned_to, departure_id: byId('reviewDeparture').value });
    savingBooking = false;
    updateBookingButtons();
    if (data.success) {
        allBookings = data.bookings;
        renderStaffQueue();
        renderAdminDashboard();
    }

    if (reference !== activeBookingRef || byId('bookingDetailView').classList.contains('hidden')) return;
    if (data.success) {
        const badge = byId('detailStatusBadge');
        badge.textContent = status;
        badge.className = `status-badge status-${status.replace(/\s+/g, '-')}`;
        const booking = allBookings.find(item => item.reference === reference);
        if (booking?.departure_code && byId('detailDeparture').hidden) openBookingDetail(reference, bookingDetailOrigin);
        else if (booking) loadReviewCapacity(booking);
    } else if (data.httpStatus === 409) {
        const booking = allBookings.find(item => item.reference === reference);
        if (booking) loadReviewCapacity(booking);
    }
    const toast = byId('saveToast');
    toast.className = data.success ? 'save-toast' : 'alert-box';
    toast.textContent = data.success
        ? 'Changes saved.'
        : (data.error || 'The changes could not be saved.');
}

function moveCalendar(offset) {
    const month = new Date(calYear, calMonth + offset, 1);
    calYear = month.getFullYear();
    calMonth = month.getMonth();
    selectedDateStr = calendarDate(calYear, calMonth, 1);
    renderAdminCalendar();
}

function bindCalendarNavigation(calendar) {
    let lastWheel = -Infinity;
    let wheelDirection = 0;
    let wheelDistance = 0;
    let wheelMoved = false;
    calendar.addEventListener('wheel', event => {
        const { deltaX, deltaY, deltaMode, timeStamp } = event;
        const delta = Math.abs(deltaY) >= Math.abs(deltaX) ? deltaY : deltaX;
        if (!delta || event.ctrlKey || event.metaKey || !event.cancelable) return;
        event.preventDefault();
        const direction = Math.sign(delta);
        // A trackpad sends several events for one gesture, including its momentum.
        if (timeStamp - lastWheel > 180 || direction !== wheelDirection) {
            wheelDistance = 0;
            wheelMoved = false;
        }
        wheelDirection = direction;
        lastWheel = timeStamp;
        wheelDistance += Math.abs(delta) * (deltaMode === 0 ? 1 : deltaMode === 1 ? 16 : 64);
        if (!wheelMoved && wheelDistance >= 40) {
            wheelMoved = true;
            moveCalendar(direction);
        }
    }, { passive: false });

    calendar.addEventListener('keydown', event => {
        const offset = { PageUp: -1, PageDown: 1 }[event.key];
        if (!offset || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        const focusedDay = event.target.closest('.cal-day');
        moveCalendar(offset);
        if (focusedDay) calendar.querySelector('.cal-day.selected')?.focus({ preventScroll: true });
    });

    let swipe;
    calendar.addEventListener('pointerdown', event => {
        if (event.pointerType === 'touch' && event.isPrimary) {
            swipe = {
                id: event.pointerId,
                x: event.clientX,
                y: event.clientY,
                started: event.timeStamp,
                day: event.target.closest('.cal-day[data-date]')
            };
        }
    });
    calendar.addEventListener('pointerup', event => {
        if (swipe?.id !== event.pointerId) return;
        const { x, y, day, started } = swipe;
        const dx = event.clientX - x;
        const dy = event.clientY - y;
        swipe = null;
        if (Math.abs(dx) >= 55 && Math.abs(dx) > Math.abs(dy)) {
            moveCalendar(dx < 0 ? 1 : -1);
        } else if (day && Math.hypot(dx, dy) < 10 && event.timeStamp - started < 450
            && day.contains(document.elementFromPoint(event.clientX, event.clientY))) {
            selectCalendarDay(day.dataset.date, calendar);
        }
    });
    calendar.addEventListener('pointercancel', event => {
        if (swipe?.id === event.pointerId) swipe = null;
    });
}

function selectCalendarDay(date, calendar) {
    if (date === selectedDateStr) return;
    selectedDateStr = date;
    renderAdminCalendar();
    calendar.querySelector('.cal-day.selected')?.focus({ preventScroll: true });
}

function populateStaffDropdowns() {
    const approvedStaff = allUsers.filter(canAssignBookings);
    const staffValue = user => String(user.id);
    const assignees = new Map(approvedStaff.map(user => [staffValue(user), user.name]));
    for (const booking of allBookings) {
        const value = assigneeValue(booking);
        if (value !== 'Unassigned') assignees.set(value, booking.assigned_to);
    }

    const filterSelect = byId('assigneeFilter');
    const selected = filterSelect.value;
    filterSelect.replaceChildren(new Option('All assignees', ''), new Option('Unassigned'));
    for (const [value, name] of [...assignees].sort((a, b) => a[1].localeCompare(b[1]))) {
        filterSelect.add(new Option(name, value));
    }
    filterSelect.value = assignees.has(selected) || selected === 'Unassigned' ? selected : '';

    const detailSelect = byId('detailAssigneeSelect');
    detailSelect.replaceChildren(new Option('Unassigned', 'Unassigned'));
    for (const person of approvedStaff) {
        const duplicate = allUsers.some(user => user.id !== person.id && user.name === person.name);
        detailSelect.add(new Option(duplicate ? `${person.name} (${person.email})` : person.name, staffValue(person)));
    }
}

function renderStaffQueue() {
    const isStaff = currentUser.role === 'staff';
    const access = currentUser.booking_access;
    if (isStaff) {
        const descriptions = {
            review_all: 'Review any booking in the queue and update its status.',
            view_all: 'View all bookings in the queue.',
            review: 'Review bookings assigned to you and update their status.',
            view: 'View bookings assigned to you.',
            none: 'The Director manages booking access.'
        };
        byId('bookingQueueSubtitle').textContent = descriptions[access] || descriptions.view;
    }
    const bookingAction = isStaff && ['review', 'review_all'].includes(access) ? 'Review' : 'View';
    const search = byId('searchInput').value.toLowerCase();
    const nation = byId('nationFilter').value;
    const status = byId('statusFilter').value;
    const assignee = byId('assigneeFilter').value;

    byId('kpiPending').textContent = allBookings.filter(b => b.status === 'Pending').length;
    byId('kpiReview').textContent = allBookings.filter(b => b.status === 'In review').length;
    byId('kpiConfirmed').textContent = allBookings.filter(b => b.status === 'Confirmed').length;

    const statusOrder = { 'Pending': 1, 'In review': 2, 'Confirmed': 3 };

    const filtered = allBookings
        .filter(b => {
            const matchesSearch = !search || [b.reference, b.invoice_no, b.traveler, b.email, b.departure_code]
                .some(value => String(value ?? '').toLowerCase().includes(search));
            const matchesNation = !nation || b.nation === nation;
            const matchesStatus = !status || b.status === status;
            const matchesAssignee = !assignee || assigneeValue(b) === assignee;
            return matchesSearch && matchesNation && matchesStatus && matchesAssignee;
        })
        .sort((a, b) => (statusOrder[a.status] || 9) - (statusOrder[b.status] || 9));

    const tbody = byId('bookingsTableBody');
    tbody.innerHTML = '';

    for (const b of filtered) {
        const tr = tbody.insertRow();
        tr.dataset.nation = b.nation;
        const days = daysUntil(b.travel_date);
        queueCell(tr, b.reference, b.invoice_no, true);
        queueCell(tr, b.traveler, b.email, true);
        queueCell(tr, b.nation, b.package !== b.nation ? b.package : '');
        const when = days > 0 ? `in ${days} day${days === 1 ? '' : 's'}` : days === 0 ? 'today' : 'departed';
        const date = queueCell(tr, formatDisplayDate(b.travel_date), [b.departure_code, when].filter(Boolean).join(' · '));
        // Within a week and not confirmed yet: the date line turns gold.
        date.classList.toggle('due-soon', days >= 0 && days <= 7 && b.status !== 'Confirmed');
        queueCell(tr, b.guests);
        // Booking status, and for the Director the payment status beside it.
        const badge = document.createElement('span');
        badge.className = 'status-badge status-' + b.status.replace(/\s+/g, '-');
        badge.textContent = b.status;
        const pills = document.createElement('div');
        pills.className = 'pill-stack';
        pills.append(badge, ...(b.payment ? [paymentBadge(b.payment)] : []));
        tr.insertCell().append(pills);
        const assignee = document.createElement('span');
        assignee.textContent = b.assigned_to;
        if (b.assigned_to === 'Unassigned') assignee.className = 'assignee-pill';
        tr.insertCell().append(assignee);
        const view = makeButton(bookingAction, 'action-link', () => openBookingDetail(b.reference));
        view.setAttribute('aria-label', bookingAction + ' booking ' + b.reference);
        view.dataset.bookingReference = b.reference;
        tr.insertCell().append(view);
    }
    if (!filtered.length) {
        const cell = tbody.insertRow().insertCell();
        cell.colSpan = 8;
        if (isStaff && access === 'none') {
            cell.textContent = 'Your account has no booking access.';
        } else {
            cell.textContent = isStaff && ['view', 'review'].includes(access) && !allBookings.length
                ? 'No bookings have been assigned to you yet.'
                : 'No bookings match these filters.';
        }
    }

    byId('tableFooterCount').textContent = `Showing ${filtered.length} ${filtered.length === 1 ? 'booking' : 'bookings'}`;
}

function returnFromBookingDetail() {
    switchSection(bookingDetailOrigin);
    const fromOverview = bookingDetailOrigin === 'adminDashboardView';
    const rows = byId(fromOverview ? 'paymentFollowUpRows' : 'bookingsTableBody');
    const previousRow = rows.querySelector(`[data-booking-reference="${CSS.escape(activeBookingRef ?? '')}"]`);
    (previousRow || byId(fromOverview ? 'paymentFollowUpHeading' : 'searchInput')).focus();
}

function openBookingDetail(ref, origin = 'staffQueueView') {
    const b = allBookings.find(item => item.reference === ref);
    if (!b) return;

    activeBookingRef = ref;
    bookingDetailOrigin = origin;
    byId('detailRefTitle').textContent = `Booking ${b.reference}`;
    byId('detailSubTitle').textContent = `${b.traveler} · ${b.nation}`;

    const badge = byId('detailStatusBadge');
    badge.textContent = b.status;
    badge.className = `status-badge status-${b.status.replace(/\s+/g, '-')}`;

    byId('detailNation').textContent = b.package && b.package !== b.nation ? `${b.nation} · ${b.package}` : b.nation;
    byId('detailDate').textContent = formatDisplayDate(b.travel_date);
    const returnDate = byId('detailReturnDate');
    returnDate.hidden = !b.return_date;
    returnDate.textContent = b.return_date
        ? (b.departure_code ? 'Return: ' : 'Estimated return: ') + formatDisplayDate(b.return_date)
        : '';
    byId('detailGuests').textContent = `${b.guests} ${b.guests === 1 ? 'guest' : 'guests'}`;
    byId('detailRate').textContent = `PHP ${Number(b.rate).toLocaleString()} per person`;
    byId('detailTotal').textContent = `PHP ${b.total.toLocaleString()}`;
    byId('detailRequests').textContent = b.requests || 'None';
    byId('detailDeparture').hidden = !b.departure_code;
    byId('detailDepartureCode').textContent = b.departure_code || '';
    byId('detailDownpayment').textContent = b.downpayment === null ? '' : `PHP ${Number(b.downpayment).toLocaleString()}`;

    byId('detailContactName').textContent = b.traveler;
    byId('detailContactEmail').textContent = b.email;
    byId('detailContactPhone').textContent = b.phone;

    byId('detailStatusSelect').value = b.status;
    populateStaffDropdowns();
    const assignee = byId('detailAssigneeSelect');
    const value = assigneeValue(b);
    if (![...assignee.options].some(o => o.value === value)) assignee.add(new Option(b.assigned_to, value));
    assignee.value = value;
    updateBookingButtons();
    byId('saveToast').classList.add('hidden');

    switchSection('bookingDetailView');
    loadReviewCapacity(b);
    openBookingPayments(ref, (reference, payment) => {
        if (currentUser?.role !== 'admin') return;
        allBookings = allBookings.map(booking => booking.reference === reference ? { ...booking, payment } : booking);
        renderPaymentFollowUps();
    });
}

function renderPaymentFollowUps() {
    const tbody = byId('paymentFollowUpRows');
    const outstanding = allBookings.filter(b => b.payment && b.payment.balance !== '0.00');
    outstanding.sort((a, b) => (a.payment.due_date ?? '9999-12-31').localeCompare(b.payment.due_date ?? '9999-12-31'));
    tbody.replaceChildren();
    for (const { reference, traveler, nation, payment } of outstanding) {
        const row = tbody.insertRow();
        row.dataset.nation = nation;
        const button = makeButton(reference, 'action-link', () => openBookingDetail(reference, 'adminDashboardView'));
        button.setAttribute('aria-label', `View booking ${reference}`);
        button.dataset.bookingReference = reference;
        row.insertCell().append(button);
        for (const value of [traveler, formatPaymentAmount(payment.balance),
            payment.overdue ? `${payment.status} · Overdue` : payment.status,
            payment.due_date ? formatDisplayDate(payment.due_date) : 'No due date',
            paymentPreferenceLabel(payment) || '—']) {
            row.insertCell().textContent = value;
        }
    }
    byId('emptyPaymentFollowUps').hidden = outstanding.length > 0;
    tbody.closest('.table-responsive').hidden = outstanding.length === 0;
}

function renderDirectorKpis() {
    if (!directorKpis) return;
    const k = directorKpis;
    const peso = value => 'PHP ' + Number(value).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    byId('kpiTotalBookings').textContent = k.total_bookings;
    byId('kpiPassengers').textContent = `${k.passengers} passengers recorded`;
    byId('kpiPendingReview').textContent = k.pending + k.in_review;
    byId('kpiPendingSplit').textContent = `${k.pending} pending · ${k.in_review} in review`;
    byId('kpiConfirmedTotal').textContent = k.confirmed;
    byId('kpiActivePackages').textContent = k.active_packages;
    byId('kpiOpenDepartures').textContent = `${k.open_departures} open departures`;
    byId('kpiRevenue').textContent = peso(k.revenue_collected);
    byId('kpiRevenueBooked').textContent = `${peso(k.revenue_booked)} booked from confirmed`;
}

function renderAdminDashboard() {
    if (currentUser?.role !== 'admin') return;
    renderDirectorKpis();
    renderPaymentFollowUps();
    renderAdminCalendar();
}

function renderAdminCalendar() {
    const confirmed = allBookings.filter(b => b.status === 'Confirmed');
    if (!calendarInitialized) {
        calendarInitialized = true;
        const upcoming = confirmed.map(b => b.travel_date).filter(d => d >= selectedDateStr).sort()[0];
        if (upcoming && !confirmed.some(b => b.travel_date.startsWith(selectedDateStr.slice(0, 7)))) {
            selectedDateStr = upcoming;
            [calYear, calMonth] = upcoming.split('-').map(Number);
            calMonth--;
        }
    }
    const monthNames = [
        'January', 'February', 'March', 'April', 'May', 'June',
        'July', 'August', 'September', 'October', 'November', 'December'
    ];
    const month = monthNames[calMonth];
    const monthLabel = `${month} ${calYear}`;
    const calendarMonth = byId('currentMonthLabel');
    if (calendarMonth.textContent !== monthLabel) calendarMonth.textContent = monthLabel;
    byId('selectedMonthShort').textContent = monthLabel;

    const monthPrefix = `${calYear}-${String(calMonth + 1).padStart(2, '0')}`;
    const monthBookings = confirmed.filter(b => b.travel_date.startsWith(monthPrefix));

    const monthlyAmount = bookingsTotal(monthBookings);
    byId('adminMonthlyTotal').textContent = `PHP ${monthlyAmount.toLocaleString()}`;
    byId('adminMonthlyCount').textContent = `${monthBookings.length} confirmed in ${month}`;

    const dayBookings = confirmed.filter(b => b.travel_date === selectedDateStr);
    const dailyAmount = bookingsTotal(dayBookings);
    byId('selectedDayLabel').textContent = formatDisplayDate(selectedDateStr);
    byId('adminDailyTotal').textContent = `PHP ${dailyAmount.toLocaleString()}`;
    byId('adminDailyCount').textContent = `${dayBookings.length} confirmed on this day`;

    const firstDayIndex = new Date(calYear, calMonth, 1).getDay();
    const daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();
    const calGrid = byId('calendarGrid');
    calGrid.innerHTML = '';

    // Reporting periods start on the first of the month regardless of the calendar weekday.
    const selectedDay = Number(selectedDateStr.slice(-2));
    const periodStart = Math.floor((selectedDay - 1) / 7) * 7 + 1;
    const periodEnd = Math.min(periodStart + 6, daysInMonth);
    const periodBookings = monthBookings.filter(booking => {
        const day = Number(booking.travel_date.slice(-2));
        return day >= periodStart && day <= periodEnd;
    });
    const periodTotal = bookingsTotal(periodBookings);
    byId('selectedWeekLabel').textContent = `Days ${periodStart}–${periodEnd}`;
    byId('adminWeeklyTotal').textContent = `PHP ${periodTotal.toLocaleString()}`;
    byId('adminWeeklyCount').textContent = `${periodBookings.length} confirmed in this period`;

    for (let i = 0; i < firstDayIndex; i++) {
        const emptyCell = document.createElement('div');
        emptyCell.className = 'cal-day empty';
        calGrid.appendChild(emptyCell);
    }

    for (let d = 1; d <= daysInMonth; d++) {
        const dateStr = `${monthPrefix}-${String(d).padStart(2, '0')}`;
        const items = monthBookings.filter(b => b.travel_date === dateStr);
        const dayTotal = bookingsTotal(items);

        const cell = document.createElement('button');
        cell.type = 'button';
        cell.setAttribute('aria-pressed', String(dateStr === selectedDateStr));
        cell.dataset.date = dateStr;
        cell.className = `cal-day ${dateStr === selectedDateStr ? 'selected' : ''}`;
        cell.innerHTML = `
            <div class="cal-day-num">${d}</div>
            <div>
                ${items.length > 0 ? `<span class="cal-badge-count">${items.length} booked</span>` : ''}
                ${dayTotal > 0 ? `<div class="cal-badge-amount">PHP ${dayTotal.toLocaleString()}</div>` : ''}
            </div>
        `;
        cell.addEventListener('click', () => selectCalendarDay(dateStr, calGrid));
        calGrid.appendChild(cell);
    }

}

const accessLabels = { pending: 'Pending', approved: 'Approved', rejected: 'Rejected', disabled: 'Deactivated', deleted: 'Deleted' };

function makeButton(label, className, handler) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.textContent = label;
    button.addEventListener('click', handler);
    return button;
}

function renderStaffApprovals() {
    const list = byId('staffApprovalList');
    list.replaceChildren();
    const staff = allUsers.filter(u => u.role === 'staff').sort((a,b) =>
        Number(b.status === 'pending') - Number(a.status === 'pending') || a.name.localeCompare(b.name));
    const active = staff.filter(user => user.status !== 'deleted');
    const deleted = staff.filter(user => user.status === 'deleted');
    if (!active.length) list.append('No staff accounts yet.');
    for (const user of active) {
        const decide = (label, className, decision) => makeButton(label, className, () => handleStaffDecision(user, decision));
        const buttons = {
            pending: [decide('Approve', 'btn-approve', 'approved'), decide('Reject', 'btn-reject', 'rejected')],
            approved: [decide('Deactivate', 'btn-reject', 'disabled')],
        }[user.status] || [decide('Restore access', 'btn-approve', 'approved'), decide('Delete', 'btn-reject', 'deleted')];
        list.append(staffRow(user, makeButton('Edit', 'btn-ghost-sm', () => openStaffEditor(user)), ...buttons));
    }
    // Deleted accounts stay in the database and can be brought back as deactivated.
    if (deleted.length) {
        const section = Object.assign(document.createElement('details'), {className: 'staff-deleted'});
        section.append(Object.assign(document.createElement('summary'), {textContent: `Deleted accounts (${deleted.length})`}));
        for (const user of deleted) {
            section.append(staffRow(user, makeButton('Restore account', 'btn-ghost-sm', () => handleStaffDecision(user, 'disabled')),
                makeButton('Delete permanently', 'btn-reject', () => handleStaffDecision(user, 'purge'))));
        }
        list.append(section);
    }
}

function staffRow(user, ...buttons) {
    const row = Object.assign(document.createElement('div'), {className: 'staff-row'});
    const identity = Object.assign(document.createElement('div'), {className: 'staff-identity'});
    identity.append(Object.assign(document.createElement('strong'), {textContent: user.name}),
        Object.assign(document.createElement('small'), {textContent: user.email}));
    const status = Object.assign(document.createElement('span'), {
        className: 'status-badge status-' + ({pending:'Pending', approved:'Confirmed'}[user.status] || 'neutral'),
        textContent: accessLabels[user.status] || user.status
    });
    const actions = Object.assign(document.createElement('div'), {className: 'staff-actions'});
    actions.append(...buttons);
    row.append(identity, status, actions);
    return row;
}

function openStaffEditor(user) {
    if (currentUser?.role !== 'admin') return;
    staffEditId = user?.id || 0;
    byId('staffEditorTitle').textContent = user ? 'Edit staff' : 'Add staff';
    byId('staffName').value = user?.name || '';
    byId('staffEmail').value = user?.email || '';
    const password = byId('staffPassword');
    password.value = '';
    password.required = !user;
    password.placeholder = user ? 'Leave blank to keep the current password' : 'At least 8 characters';
    byId('staffStatus').value = user?.status || 'approved';
    byId('staffBookingAccess').value = user?.booking_access || 'review';
    byId('staffEditorError').classList.add('hidden');
    byId('staffEditor').showModal();
}

async function saveStaffEditor(event) {
    event.preventDefault();
    const submit = event.submitter || event.currentTarget.querySelector('[type="submit"]');
    submit.disabled = true;
    const data = await post('save_staff', {
        user_id: staffEditId,
        name: byId('staffName').value,
        email: byId('staffEmail').value,
        password: byId('staffPassword').value,
        status: byId('staffStatus').value,
        booking_access: byId('staffBookingAccess').value
    });
    submit.disabled = false;
    if (!data.success) {
        const error = byId('staffEditorError');
        error.textContent = data.error || data.message;
        error.classList.remove('hidden');
        return;
    }
    byId('staffEditor').close();
    await loadDashboardData();
    showMessage('staffAccessMessage', data.message, true);
}

async function handleStaffDecision(user, decision) {
    const assigned = allBookings.filter(booking => booking.assigned_user_id === user.id).length;
    const question = {
        disabled: user.status === 'approved' && 'Deactivate access for ' + user.name + '?',
        deleted: 'Delete ' + user.name + '? The account stays in the database and can be restored from Deleted accounts.',
        purge: 'Permanently delete ' + user.name + '? This removes the account from the database and cannot be undone.'
            + (assigned ? ` Their ${assigned} assigned booking${assigned === 1 ? '' : 's'} will become unassigned.` : '')
    }[decision];
    if (question && !window.confirm(question)) return;
    const data = await post('approve_staff', {user_id: user.id, decision});
    if (data.success) await loadDashboardData();
    const done = {
        deleted: 'Staff account deleted. Restore it from Deleted accounts.',
        purge: 'Staff account permanently deleted.' + (data.unassigned ? ` ${data.unassigned} booking${data.unassigned === 1 ? ' is' : 's are'} now unassigned.` : '')
    }[decision] || (user.status === 'deleted' ? 'Staff account restored as deactivated.' : 'Staff access updated.');
    showMessage('staffAccessMessage', data.success ? done : (data.error || 'Staff access could not be updated.'), data.success);
}

// Queue cell: a main value with an optional smaller line under it (invoice, email, package, tour code).
function queueCell(row, value, note, strong = false) {
    const cell = row.insertCell();
    cell.textContent = value;
    if (strong) cell.className = 'strong-cell';
    if (note) {
        const small = document.createElement('small');
        small.className = 'cell-note';
        small.textContent = small.title = note; // one line, cut with … when narrow; the full text shows on hover
        cell.append(small);
    }
    return cell;
}

// Whole calendar days from today to an ISO date (negative once it has passed).
function daysUntil(isoDate) {
    const now = new Date();
    return Math.round((Date.parse(isoDate) - Date.parse(calendarDate(now.getFullYear(), now.getMonth(), now.getDate()))) / 864e5);
}

// Invoice totals with add-ons, for the dashboard figures.
function bookingsTotal(bookings) {
    return bookings.reduce((sum, booking) => sum + booking.total, 0);
}

function formatDisplayDate(isoDate) {
    if (!isoDate) return '-';
    const [y, m, d] = isoDate.split('-');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return `${d} ${months[parseInt(m, 10) - 1]} ${y}`;
}

const resetProfileForms = bindProfileForms({
    getUser: () => currentUser,
    updateUser(user) {
        currentUser = user;
        renderWorkspaceIdentity(currentUser);
    },
    post,
    showMessage
});
const fragmentViews = {
    departures: bindFragmentView(byId('departureInventoryView'), 'departures.php', 'departures', 'Departure inventory'),
    packages: bindFragmentView(byId('packageInventoryView'), 'packages.php', 'packages', 'Tour packages'),
    passengers: bindFragmentView(byId('passengerRecordsView'), 'passengers.php', 'passengers', 'Passenger records')
};

bindReturnDate(byId('departureInventoryView'));
bindAuthEvents();
bindPasswordVisibility(byId('passwordForm'));
bindWorkspaceEvents();
document.addEventListener('visibilitychange', refreshBookings);
setInterval(refreshBookings, 30000);
checkSession();