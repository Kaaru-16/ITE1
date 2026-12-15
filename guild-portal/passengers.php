<?php
// Director: passenger records (view, edit, delete).
$fragmentRoute = 'passengers';
$handlePost = static function (PDO $db, array $input): string {
    return match ($input['action'] ?? '') {
        'update' => directorUpdatePassenger($db, $input),
        'delete' => directorDeletePassenger($db, $input['passenger_id'] ?? null),
        default => throw new InvalidArgumentException('Choose an action.'),
    };
};
require __DIR__ . '/includes/director-fragment.php';

$filters = [
    'q' => is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '',
    'booking' => departureId($_GET['booking'] ?? null) ?? '',
    'upcoming' => ($_GET['upcoming'] ?? '') === '1',
];
$passengers = passengerRows($pdo, $filters);
$editId = $_GET['edit'] ?? ($noticeIsError ? ($_POST['passenger_id'] ?? null) : null);
$editId = passengerRef($editId) ? $editId : null;
$posted = $noticeIsError && ($_POST['action'] ?? '') === 'update' ? array_filter($_POST, 'is_string') : null;
?>
<div class="section-header">
    <div>
        <h1 class="page-title">Passenger records</h1>
        <p class="page-subtitle">Review, correct or remove passenger manifests submitted by customers.</p>
    </div>
</div>
<?php if ($notice !== ''): ?>
    <p class="departure-notice" role="<?= $noticeIsError ? 'alert' : 'status' ?>"><?= departureEsc($notice) ?></p>
<?php endif; ?>

<form class="departure-panel departure-filters" method="get" action="passengers.php">
    <label class="departure-search">Search <input type="search" name="q" maxlength="80" value="<?= departureEsc($filters['q']) ?>" placeholder="Passenger, invoice, customer, ID no. or tour code"></label>
    <label>Booking reference <input name="booking" inputmode="numeric" value="<?= departureEsc($filters['booking']) ?>" placeholder="Booking number, e.g. 26"></label>
    <div class="departure-form-actions">
        <label><input type="checkbox" name="upcoming" value="1" <?= $filters['upcoming'] ? 'checked' : '' ?>> Upcoming trips only</label>
        <button class="departure-button" type="submit">Search</button>
        <a class="departure-quiet" href="passengers.php">Reset</a>
    </div>
</form>

<section class="departure-panel departure-results" aria-labelledby="passenger-results">
    <h2 id="passenger-results"><?= count($passengers) ?> passenger<?= count($passengers) === 1 ? '' : 's' ?></h2>
    <?php if (!$passengers): ?>
        <p class="departure-empty"><?= array_filter($filters) ? 'No passenger records match these filters.'
            : 'No passengers yet. Travelers add them from My Bookings, under View invoice &amp; passengers.' ?></p>
    <?php else: ?>
    <div class="departure-table-scroll" role="region" aria-label="Passenger results" tabindex="0">
        <table>
            <thead><tr><th scope="col">Passenger</th><th scope="col">Booking</th><th scope="col">Trip</th>
                <th scope="col">Details</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($passengers as $row): $pid = (string) $row['passenger_id']; $values = $editId === $pid && $posted ? $posted + $row : $row; ?>
                <tr>
                    <th scope="row"><?= departureEsc($row['full_name']) ?>
                        <small><?= departureEsc(implode(' · ', array_filter([$row['gender'], $row['nationality']]))) ?></small></th>
                    <td data-label="Booking"><?= departureEsc($row['invoice_no'] ?? $row['order_id']) ?>
                        <small><?= departureEsc($row['customer_name']) ?> · <?= departureEsc(trim($row['order_status'])) ?></small></td>
                    <td data-label="Trip"><?= departureEsc($row['package_name']) ?><small><?= departureEsc($row['tour_code'] ?? '') ?> · <?= departureEsc($row['travel_date']) ?></small></td>
                    <td data-label="Details">
                        <small>Born <?= departureEsc($row['birth_date'] ?? '—') ?></small>
                        <small>ID <?= departureEsc($row['document_no'] !== '' ? $row['document_no'] : '—') ?></small>
                        <?php if ($row['special_needs'] !== ''): ?><small><?= departureEsc($row['special_needs']) ?></small><?php endif; ?>
                    </td>
                    <td class="departure-row-action">
                        <a class="departure-quiet" href="passengers.php?<?= departureEsc(http_build_query(array_filter($filters) + ['edit' => $pid])) ?>#passenger-<?= departureEsc($pid) ?>">Edit</a>
                        <form method="post" action="passengers.php" data-confirm="Remove passenger <?= departureEsc($row['full_name']) ?>? This cannot be undone.">
                            <?= fragmentCsrf($csrf) ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="passenger_id" value="<?= departureEsc($pid) ?>">
                            <button class="departure-quiet danger" type="submit">Delete</button>
                        </form>
                    </td>
                </tr>
                <?php if ($editId === $pid): ?>
                <tr><td colspan="5">
                    <form class="departure-editor passenger-editor" id="passenger-<?= departureEsc($pid) ?>" method="post" action="passengers.php">
                        <?= fragmentCsrf($csrf) ?>
                        <input type="hidden" name="action" value="update">
                        <input type="hidden" name="passenger_id" value="<?= departureEsc($pid) ?>">
                        <label>Full name <input name="full_name" maxlength="120" required value="<?= departureEsc($values['full_name']) ?>"></label>
                        <label>Birth date <input type="date" name="birth_date" value="<?= departureEsc($values['birth_date'] ?? '') ?>"></label>
                        <label>Gender
                            <select name="gender"><option value="">Not specified</option><?php departureOptions(array_combine(PASSENGER_GENDERS, PASSENGER_GENDERS), (string) ($values['gender'] ?? '')); ?></select>
                        </label>
                        <label>Nationality <input name="nationality" maxlength="80" list="nationalities" autocomplete="off" value="<?= departureEsc($values['nationality']) ?>"></label>
                        <label>Passport / ID no. <input name="document_no" maxlength="40" value="<?= departureEsc($values['document_no']) ?>"></label>
                        <label class="departure-search">Special needs <input name="special_needs" maxlength="240" value="<?= departureEsc($values['special_needs']) ?>"></label>
                        <div class="departure-form-actions">
                            <button class="departure-button" type="submit">Save passenger</button>
                            <a class="departure-quiet" href="passengers.php">Cancel</a>
                        </div>
                    </form>
                </td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>
<?= nationalityList('nationalities') ?>
