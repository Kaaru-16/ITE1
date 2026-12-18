<?php
if (empty($canManage) || !isset($edit)) {
    http_response_code(404);
    exit;
}
?>
<section class="departure-editor" aria-labelledby="departure-editor">
    <h3 id="departure-editor"><?= empty($edit['id'] ?? $edit['departure_id'] ?? null) ? 'Add departure' : 'Edit departure' ?></h3>
    <form method="post" action="departures.php">
        <input type="hidden" name="csrf" value="<?= departureEsc($_SESSION['csrf']) ?>">
        <input type="hidden" name="id" value="<?= departureEsc($edit['id'] ?? $edit['departure_id'] ?? '') ?>">
        <label>Package
            <select name="package_id" required data-package-days="<?= departureEsc(json_encode($packageDays ?? [])) ?>">
                <option value="">Choose a package</option>
                <?php departureOptions($packages, (string) ($edit['package_id'] ?? '')); ?>
            </select>
        </label>
        <?php foreach ([
            'tour_code' => ['Tour code', 40], 'itinerary' => ['Itinerary title', 160], 'departure_city' => ['Departure city', 100],
            'destination_city' => ['Destination city', 100], 'category' => ['Category', 80], 'carrier' => ['Airline or carrier', 100],
            'operations_note' => ['Operations note', 240],
        ] as $name => [$label, $length]): ?>
            <label><?= departureEsc($label) ?><input name="<?= $name ?>" maxlength="<?= $length ?>"
                value="<?= departureEsc($edit[$name] ?? '') ?>" <?= in_array($name, ['category', 'operations_note'], true) ? '' : 'required' ?>></label>
        <?php endforeach; ?>
        <?php $today = bookingToday()->format('Y-m-d'); $start = (string) ($edit['start_date'] ?? ''); ?>
        <label>Departure date <input name="start_date" type="date" min="<?= departureEsc($start !== '' && $start < $today ? $start : $today) ?>"
            value="<?= departureEsc($start) ?>" required></label>
        <label title="Set from the package's tour length">Return date (auto)
            <input name="end_date" type="date" value="<?= departureEsc($edit['end_date'] ?? '') ?>" readonly tabindex="-1"></label>
        <?php foreach (['price' => 'Price', 'downpayment' => 'Down payment', 'commission' => 'Commission'] as $name => $label): ?>
            <label><?= $label ?> per traveler (PHP)
                <input name="<?= $name ?>" type="number" min="0" max="99999999.99" step="0.01" value="<?= departureEsc($edit[$name] ?? '0') ?>" required>
            </label>
        <?php endforeach; ?>
        <label>Seat capacity <input name="capacity" type="number" min="1" max="1000000" value="<?= departureEsc($edit['capacity'] ?? '') ?>" required></label>
        <label>Handler
            <select name="handler_id">
                <option value="">Unassigned</option>
                <?php departureOptions($handlers, (string) ($edit['handler_id'] ?? '')); ?>
            </select>
        </label>
        <div class="departure-form-actions">
            <label><input type="checkbox" name="published" value="1" <?= !empty($edit['published']) ? 'checked' : '' ?>> Publish to the public catalog</label>
            <button class="departure-button" type="submit">Save departure</button>
            <a class="departure-quiet" href="departures.php">Cancel</a>
            <?php if ($editingId !== ''): ?>
                <button class="departure-quiet danger" type="submit" form="departure-delete">Delete departure</button>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($editingId !== ''): ?>
        <form id="departure-delete" method="post" action="departures.php" hidden
            data-confirm="Delete this departure? This cannot be undone. A departure with bookings cannot be deleted; unpublish it instead.">
            <input type="hidden" name="csrf" value="<?= departureEsc($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= departureEsc($editingId) ?>">
        </form>
    <?php endif; ?>
</section>
