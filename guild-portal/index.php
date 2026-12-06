<?php
require_once dirname(__DIR__) . '/shared/session.php';
if (!startTeyvatSession(TEYVAT_GUILD_SESSION)) {
    http_response_code(503);
    exit('Guild Portal sessions are temporarily unavailable.');
}
header('Cache-Control: no-store');
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
$resumeWorkspace = isset($_SESSION['live_user_id'], $_SESSION['live_credential']);
$authVisibility = $resumeWorkspace ? ' hidden' : '';
require_once dirname(__DIR__) . '/shared/passwords.php';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
    <title>Teyvat Travel Services — Guild Portal</title>
    <link rel="icon" href="../teyvat-site/image/site-icon.png" type="image/png">
    <?php require __DIR__ . '/includes/portal-styles.php'; ?>
    <link rel="stylesheet" href="../shared/css/departures.css?v=<?= filemtime(dirname(__DIR__) . '/shared/css/departures.css') ?>">
    <link rel="stylesheet" href="css/departures.css?v=<?= filemtime(__DIR__ . '/css/departures.css') ?>">
</head>
<body class="<?= $resumeWorkspace ? 'workspace-mode' : 'auth-mode' ?>">

    <!-- Background Layers -->
    <div class="bg-layer auth-bg"></div>
    <div class="bg-layer app-bg"></div>
    <div class="bg-overlay"></div>

    <?php require __DIR__ . '/includes/workspace-chrome.php'; ?>

    <!-- Floating Theme Toggle for Auth Screens -->
    <div id="authThemeWrap" class="auth-theme-wrap<?= $authVisibility ?>">
        <button id="themeToggleAuth" class="theme-switch" type="button" title="Toggle Theme">
            <span class="sun-icon"><img src="../shared/image/portal-sun.svg" alt="Light mode"></span>
            <span class="moon-icon"><img src="../shared/image/portal-moon.svg" alt="Dark mode"></span>
        </button>
    </div>

    <!-- AUTHENTICATION VIEWS (Centered Card) -->
    <main id="authContainer" class="auth-container<?= $authVisibility ?>">
        <!-- Login Card -->
        <section id="loginView" class="auth-card">
            <h1 class="auth-heading">Guild <span>Portal</span></h1>
            <p class="auth-sub">Sign in to review booking inquiries.</p>

            <form id="loginForm" novalidate>
                <div class="form-group">
                    <label for="loginEmail">Work email</label>
                    <input type="email" id="loginEmail" autocomplete="username" maxlength="254" placeholder="name@teyvat.example" aria-describedby="loginEmailError" required>
                    <p id="loginEmailError" class="auth-field-error" role="status"></p>
                </div>
                <div class="form-group">
                    <label for="loginPassword">Password</label>
                    <div class="password-field">
                        <input type="password" id="loginPassword" autocomplete="current-password" placeholder="Enter your password" aria-describedby="loginPasswordError loginAlert" required>
                        <?= passwordVisibilityButton('loginPassword') ?>
                    </div>
                    <p id="loginPasswordError" class="auth-field-error" role="status"></p>
                    <p id="loginAlert" class="auth-field-error" role="alert"></p>
                </div>
                <button type="submit" class="btn-gold-full">Sign in</button>
            </form>

            <p class="auth-switch-link">
                <a href="#" id="goToSignup">Request a staff account</a>
            </p>

        </section>

        <!-- Staff Sign-Up Card -->
        <section id="signupView" class="auth-card hidden">
            <h1 class="auth-heading">Staff sign-up</h1>
            <p class="auth-sub">Use your work email to request access.</p>

            <form id="signupForm" novalidate>
                <div class="form-group">
                    <label for="signupEmail">Work email</label>
                    <input type="email" id="signupEmail" autocomplete="username" maxlength="254" placeholder="name@teyvat.example" aria-describedby="signupEmailError" required>
                    <p id="signupEmailError" class="auth-field-error" role="status"></p>
                </div>
                <div class="form-group">
                    <label for="signupPassword">Password</label>
                    <div class="password-field">
                        <input type="password" id="signupPassword" autocomplete="new-password" minlength="8" placeholder="Create a password" aria-describedby="signupPasswordError signupAlert" required>
                        <?= passwordVisibilityButton('signupPassword') ?>
                    </div>
                    <p id="signupPasswordError" class="auth-field-error" role="status"></p>
                    <p id="signupAlert" class="auth-field-error" role="status"></p>
                </div>
                <button type="submit" class="btn-gold-full">Create account</button>
            </form>

            <p class="auth-switch-link">
                <a href="#" id="goToLogin">Back to sign in</a>
            </p>
            <dialog id="signupNameDialog" class="signup-name-dialog" aria-labelledby="signupNameTitle">
                <h2 id="signupNameTitle">Your full name</h2>
                <p>An admin will use this name to review your request and assign bookings.</p>
                <form id="signupNameForm">
                    <div class="form-group">
                        <label for="signupName">Full name</label>
                        <input type="text" id="signupName" autocomplete="name" maxlength="120" required>
                    </div>
                    <div class="signup-dialog-actions">
                        <button id="cancelSignupName" class="btn-ghost-sm" type="button">Back</button>
                        <button class="btn-gold-full" type="submit">Send request</button>
                    </div>
                </form>
            </dialog>
        </section>
    </main>

    <!-- FULL-WIDTH WORKSPACE (Occupies full space when logged in) -->
    <main id="appWorkspace" class="app-workspace hidden">

        <!-- STAFF VIEW: BOOKING QUEUE -->
        <section id="staffQueueView" class="workspace-section booking-font hidden">
            <div class="section-header">
                <div>
                    <h1 class="page-title">Booking queue</h1>
                    <p id="bookingQueueSubtitle" class="page-subtitle">Pending inquiries appear first. Search or filter to find a booking.</p>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="kpi-grid">
                <div class="kpi-card">
                    <span class="kpi-label"><i class="dot dot-pending"></i> Pending</span>
                    <div id="kpiPending" class="kpi-value text-gold">0</div>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label"><i class="dot dot-review"></i> In review</span>
                    <div id="kpiReview" class="kpi-value text-blue">0</div>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label"><i class="dot dot-confirmed"></i> Confirmed</span>
                    <div id="kpiConfirmed" class="kpi-value text-green">0</div>
                </div>
            </div>

            <!-- Filter Bar & Table Panel -->
            <div class="panel-card">
                <div class="filter-bar">
                    <input type="text" id="searchInput" class="search-input" aria-label="Search by reference, invoice, traveler or email" placeholder="Search by reference, invoice, traveler or email">
                    <select id="nationFilter" class="filter-select" aria-label="Filter by nation">
                        <option value="">All nations</option>
                        <option value="Mondstadt">Mondstadt</option>
                        <option value="Liyue">Liyue</option>
                        <option value="Inazuma">Inazuma</option>
                        <option value="Sumeru">Sumeru</option>
                        <option value="Fontaine">Fontaine</option>
                        <option value="Natlan">Natlan</option>
                        <option value="Snezhnaya">Snezhnaya</option>
                    </select>
                    <select id="statusFilter" class="filter-select" aria-label="Filter by booking status">
                        <option value="">All statuses</option>
                        <option value="Pending">Pending</option>
                        <option value="In review">In review</option>
                        <option value="Confirmed">Confirmed</option>
                    </select>
                    <select id="assigneeFilter" class="filter-select" aria-label="Filter by assignee">
                        <option value="">All assignees</option>
                    </select>
                </div>

                <div class="table-responsive" role="region" aria-label="Booking results" tabindex="0">
                    <table class="data-table">
                        <colgroup><col><col><col><col><col><col><col><col></colgroup>
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Traveler</th>
                                <th>Nation / package</th>
                                <th>Travel date</th>
                                <th>Guests</th>
                                <th>Booking status</th>
                                <th>Assigned to</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="bookingsTableBody"></tbody>
                    </table>
                </div>
                <div id="tableFooterCount" class="table-footer">Showing 0 bookings</div>
            </div>
        </section>

        <!-- STAFF VIEW: BOOKING DETAIL & ASSIGNMENT -->
        <section id="bookingDetailView" class="workspace-section booking-font hidden">

            <div class="detail-header">
                <div>
                    <h1 id="detailRefTitle" class="page-title">Booking TYV-0000</h1>
                    <p id="detailSubTitle" class="page-subtitle">Traveler · Nation</p>
                </div>
                <span id="detailStatusBadge" class="status-badge">Pending</span>
            </div>

            <div class="detail-grid">
                <div class="detail-left">
                    <div class="panel-card">
                        <h3 class="card-heading">Trip details</h3>
                        <div class="info-grid-3">
                            <div>
                                <span class="field-label">Nation / package</span>
                                <p id="detailNation" class="field-value">-</p>
                            </div>
                            <div>
                                <span class="field-label">Preferred travel date</span>
                                <p id="detailDate" class="field-value">-</p>
                                <p id="detailReturnDate" class="field-label" hidden></p>
                            </div>
                            <div>
                                <span class="field-label">Travelers</span>
                                <p id="detailGuests" class="field-value">-</p>
                            </div>
                        </div>
                        <hr class="card-divider">
                        <div class="info-grid-2">
                            <div>
                                <span class="field-label">Per-person rate</span>
                                <p id="detailRate" class="field-value">-</p>
                            </div>
                            <div>
                                <span class="field-label">Estimated total</span>
                                <p id="detailTotal" class="field-value text-gold">-</p>
                            </div>
                        </div>
                        <div class="mt-20">
                            <span class="field-label">Special requests</span>
                            <p id="detailRequests" class="field-value">-</p>
                        </div>
                        <div id="detailDeparture" class="info-grid-2 mt-20" hidden>
                            <div><span class="field-label">Tour code</span><p id="detailDepartureCode" class="field-value"></p></div>
                            <div><span class="field-label">Down payment per traveler</span><p id="detailDownpayment" class="field-value"></p></div>
                        </div>
                    </div>

                    <div class="panel-card mt-20">
                        <h3 class="card-heading">Traveler contact</h3>
                        <div class="info-grid-3">
                            <div>
                                <span class="field-label">Lead traveler</span>
                                <p id="detailContactName" class="field-value">-</p>
                            </div>
                            <div>
                                <span class="field-label">Email</span>
                                <p id="detailContactEmail" class="field-value">-</p>
                            </div>
                            <div>
                                <span class="field-label">Phone</span>
                                <p id="detailContactPhone" class="field-value">-</p>
                            </div>
                        </div>
                    </div>
                    <!-- Staff Review & Assignment -->
                    <div class="panel-card">
                        <h3 class="card-heading">Staff review</h3>
                        <div class="form-group" id="reviewDepartureField" hidden>
                            <label for="reviewDeparture">Scheduled departure</label>
                            <select id="reviewDeparture" class="form-control" aria-describedby="reviewCapacity"></select>
                        </div>
                        <p id="reviewCapacity" class="field-label" role="status"></p>
                        <div class="form-group">
                            <label for="detailStatusSelect">Status</label>
                            <select id="detailStatusSelect" class="form-control">
                                <option value="Pending">Pending</option>
                                <option value="In review">In review</option>
                                <option value="Confirmed">Confirmed</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="detailAssigneeSelect">Assigned to</label>
                            <select id="detailAssigneeSelect" class="form-control"></select>
                        </div>
                        <hr class="card-divider">
                        <button id="saveBookingBtn" class="btn-gold-full" type="button">Save changes</button>
                        <button id="assignAllBookingsBtn" class="btn-ghost-sm hidden" type="button" disabled>Assign all bookings</button>
                        <div id="saveToast" class="save-toast hidden" role="status"></div>
                    </div>
                </div>
                <div class="detail-right">
                    <?php require __DIR__ . '/includes/booking-payments.php'; ?>
                </div>
            </div>
        </section>

        <!-- ADMIN VIEW: REVENUE, CALENDAR & STAFF APPROVAL -->
        <section id="adminDashboardView" class="workspace-section booking-font hidden">
            <div class="section-header">
                <div>
                    <h1 class="page-title">Admin overview</h1>
                    <p class="page-subtitle">Review confirmed bookings and totals. Totals show confirmed booking value by travel date.</p>
                </div>
            </div>

            <div class="kpi-grid director-kpis" aria-label="Director key metrics">
                <div class="kpi-card">
                    <span class="kpi-label">Total bookings</span>
                    <div id="kpiTotalBookings" class="kpi-value">0</div>
                    <small id="kpiPassengers" class="kpi-sub">0 passengers recorded</small>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label"><i class="dot dot-pending"></i> Pending / In review</span>
                    <div id="kpiPendingReview" class="kpi-value text-gold">0</div>
                    <small id="kpiPendingSplit" class="kpi-sub">0 pending · 0 in review</small>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label"><i class="dot dot-confirmed"></i> Confirmed bookings</span>
                    <div id="kpiConfirmedTotal" class="kpi-value text-green">0</div>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Active packages</span>
                    <div id="kpiActivePackages" class="kpi-value text-blue">0</div>
                    <small id="kpiOpenDepartures" class="kpi-sub">0 open departures</small>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Total revenue (collected)</span>
                    <div id="kpiRevenue" class="kpi-value text-gold">PHP 0</div>
                    <small id="kpiRevenueBooked" class="kpi-sub">PHP 0 booked from confirmed</small>
                </div>
            </div>

            <div class="admin-main-grid">
                <section id="bookingCalendar" class="panel-card" aria-labelledby="bookingCalendarHeading" aria-describedby="bookingCalendarHint" tabindex="0">
                    <div class="calendar-header-row">
                        <h2 id="bookingCalendarHeading" class="card-heading">Confirmed booking calendar</h2>
                        <p id="currentMonthLabel" class="month-title" role="status"></p>
                    </div>
                    <p id="bookingCalendarHint" class="calendar-hint">Scroll, swipe sideways, or use Page Up / Page Down to change months. Select a day to see its total.</p>
                    <div class="calendar-weekdays">
                        <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
                    </div>
                    <div id="calendarGrid" class="calendar-grid"></div>
                </section>

                <div class="admin-side">
                    <div class="kpi-grid">
                        <div class="kpi-card">
                            <span class="kpi-label">Selected day · <span id="selectedDayLabel"></span></span>
                            <div id="adminDailyTotal" class="kpi-value text-gold">PHP 0</div>
                            <small id="adminDailyCount" class="kpi-sub">0 bookings on this date</small>
                        </div>
                        <div class="kpi-card">
                            <span class="kpi-label">Selected period · <span id="selectedWeekLabel"></span></span>
                            <div id="adminWeeklyTotal" class="kpi-value text-blue">PHP 0</div>
                            <small id="adminWeeklyCount" class="kpi-sub">0 bookings in selected week</small>
                        </div>
                        <div class="kpi-card">
                            <span class="kpi-label">Selected month · <span id="selectedMonthShort"></span></span>
                            <div id="adminMonthlyTotal" class="kpi-value text-green">PHP 0</div>
                            <small id="adminMonthlyCount" class="kpi-sub">0 total bookings this month</small>
                        </div>
                    </div>

                    <section class="panel-card" id="paymentFollowUps" aria-labelledby="paymentFollowUpHeading">
                        <h2 class="card-heading" id="paymentFollowUpHeading" tabindex="-1">Outstanding payment follow-ups</h2>
                        <p id="emptyPaymentFollowUps" class="field-label" hidden>No outstanding balances.</p>
                        <div class="table-responsive" role="region" aria-label="Outstanding payments" tabindex="0">
                            <table class="data-table">
                                <thead><tr><th scope="col">Booking</th><th scope="col">Traveler</th><th scope="col">Balance</th>
                                    <th scope="col">Payment status</th><th scope="col">Due date</th><th scope="col">Traveler preference</th></tr></thead>
                                <tbody id="paymentFollowUpRows"></tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </section>

        <section id="staffManagementView" class="workspace-section booking-font hidden" aria-labelledby="staffAccessHeading">
            <div class="section-header">
                <div>
                    <h1 id="staffAccessHeading" class="page-title" tabindex="-1">Staff Management</h1>
                    <p class="page-subtitle">Manage access requests and staff accounts.</p>
                </div>
                <button id="addStaffBtn" class="btn-ghost-sm" type="button">Add staff</button>
            </div>
            <div class="panel-card">
                <p id="staffAccessMessage" role="status" class="alert-box hidden"></p>
                <div id="staffApprovalList" class="staff-approval-list"></div>
            </div>
            <dialog id="staffEditor" class="panel-card" aria-labelledby="staffEditorTitle">
                <h2 id="staffEditorTitle" class="card-heading">Add staff</h2>
                <form id="staffEditorForm">
                    <p id="staffEditorError" class="alert-box hidden" role="alert"></p>
                    <div class="form-group"><label for="staffName">Full name</label><input id="staffName" maxlength="120" required></div>
                    <div class="form-group"><label for="staffEmail">Work email</label><input id="staffEmail" type="email" maxlength="254" required></div>
                    <div class="form-group"><label for="staffPassword">Password</label><input id="staffPassword" type="password" autocomplete="new-password" minlength="8"></div>
                    <div class="form-group"><label for="staffStatus">Access status</label><select id="staffStatus">
                        <option value="approved">Approved</option><option value="pending">Pending</option><option value="rejected">Rejected</option><option value="disabled">Deactivated</option>
                    </select></div>
                    <div class="form-group">
                        <label for="staffBookingAccess">Booking permissions</label>
                        <select id="staffBookingAccess">
                            <option value="review_all">View and update all bookings</option>
                            <option value="view_all">View all bookings only</option>
                            <option value="review">View and update assigned bookings</option>
                            <option value="view">View assigned bookings only</option>
                            <option value="none">No booking access</option>
                        </select>
                    </div>
                    <div class="staff-actions">
                        <button type="button" id="cancelStaffBtn" class="btn-ghost-sm">Cancel</button>
                        <button type="submit" class="btn-approve">Save staff account</button>
                    </div>
                </form>
            </dialog>
        </section>

        <section id="departureInventoryView" class="workspace-section booking-font departure-workspace hidden" aria-label="Departure inventory">
            <div class="section-header"><h1 class="page-title">Departure inventory</h1></div>
            <p class="departure-panel" role="status" data-fragment-loading>Loading departures…</p>
        </section>

        <section id="packageInventoryView" class="workspace-section booking-font departure-workspace hidden" aria-label="Tour packages">
            <div class="section-header"><h1 class="page-title">Tour packages</h1></div>
            <p class="departure-panel" role="status" data-fragment-loading>Loading packages…</p>
        </section>

        <section id="passengerRecordsView" class="workspace-section booking-font departure-workspace hidden" aria-label="Passenger records">
            <div class="section-header"><h1 class="page-title">Passenger records</h1></div>
            <p class="departure-panel" role="status" data-fragment-loading>Loading passengers…</p>
        </section>

        <section id="profileView" class="workspace-section booking-font hidden" aria-labelledby="profileHeading">
            <div class="section-header">
                <h1 id="profileHeading" class="page-title" tabindex="-1">Account Settings</h1>
            </div>
            <div class="profile-grid">
                <form id="profileForm" class="panel-card">
                    <h2 class="card-heading">Profile</h2>
                    <p id="profileMessage" role="status" class="alert-box hidden"></p>
                    <div class="form-group">
                        <label for="profileName">Display name</label>
                        <input id="profileName" autocomplete="name" maxlength="120" required>
                    </div>
                    <div class="form-group">
                        <label for="profileEmail">Work email</label>
                        <input id="profileEmail" type="email" readonly>
                    </div>
                    <div class="form-group profile-photo-field">
                        <label for="profilePhoto">Profile photo</label>
                        <div class="profile-photo-row">
                            <span id="profilePreview" class="avatar-circle" aria-hidden="true"></span>
                            <input id="profilePhoto" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="profilePhotoHint">
                        </div>
                        <p id="profilePhotoHint" class="profile-photo-hint">JPEG, PNG, or WebP up to 5 MB.</p>
                        <div class="profile-photo-actions">
                            <button id="adjustProfilePhoto" type="button" class="hidden" aria-controls="profilePhotoEditor" aria-expanded="false">Adjust photo</button>
                            <button id="removeProfilePhoto" type="button" class="hidden">Remove photo</button>
                        </div>
                        <fieldset id="profilePhotoEditor" class="profile-photo-editor hidden">
                            <legend>Adjust photo</legend>
                            <canvas id="profileCropPreview" width="256" height="256" role="img" aria-label="Circular profile photo preview"></canvas>
                            <div class="profile-crop-controls">
                                <label for="profileCropZoom">Zoom</label>
                                <input id="profileCropZoom" type="range" min="1" max="3" step="0.05" value="1">
                                <label for="profileCropX">Horizontal position</label>
                                <input id="profileCropX" type="range" min="0" max="100" value="50">
                                <label for="profileCropY">Vertical position</label>
                                <input id="profileCropY" type="range" min="0" max="100" value="50">
                                <button id="resetProfileCrop" type="button">Reset crop</button>
                            </div>
                        </fieldset>
                    </div>
                    <div class="profile-actions">
                        <button type="submit" class="btn-gold-full">Save profile</button>
                    </div>
                </form>
                <div class="password-panel">
                    <form id="passwordForm" class="panel-card">
                        <h2 class="card-heading">Change password</h2>
                        <input id="passwordUsername" type="email" autocomplete="username" hidden>
                        <div class="form-group">
                            <label for="currentPassword">Current password</label>
                            <div class="password-field">
                                <input id="currentPassword" type="password" autocomplete="current-password" required>
                                <?= passwordVisibilityButton('currentPassword') ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="newPassword">New password</label>
                            <div class="password-field">
                                <input id="newPassword" type="password" autocomplete="new-password" minlength="8" required>
                                <?= passwordVisibilityButton('newPassword') ?>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="confirmPassword">Confirm new password</label>
                            <div class="password-field">
                                <input id="confirmPassword" type="password" autocomplete="new-password" minlength="8" required>
                                <?= passwordVisibilityButton('confirmPassword') ?>
                            </div>
                        </div>
                        <div class="profile-actions">
                            <button type="submit" class="btn-gold-full">Change password</button>
                        </div>
                    </form>
                    <p id="passwordMessage" role="status" class="alert-box hidden"></p>
                </div>
            </div>
        </section>

    </main>

    <script type="module" src="js/portal.js?v=<?= filemtime(__DIR__ . '/js/portal.js') ?>"></script>
</body>
</html>