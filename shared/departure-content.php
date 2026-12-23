<?php
if (!isset($staffView, $filters, $departures)) {
    http_response_code(404);
    exit;
}
$operations = $staffView && !empty($canViewOperations);
// The editor opens inside the results: under the departure being edited, or at the top for a new one.
$editingId = $canManage && $edit !== null ? (string) ($edit['id'] ?? $edit['departure_id'] ?? '') : null;
$editInList = $editingId !== null && in_array($editingId, array_map('strval', array_column($departures, 'departure_id')), true);
?>
    <?php if ($staffView): ?>
        <div class="section-header">
            <div>
                <h1 class="page-title">Departure inventory</h1>
                <p class="page-subtitle">Review schedules, availability and departure details.</p>
            </div>
            <?php if ($canManage): ?><a class="departure-button" href="departures.php?new=1#departure-editor">Add departure</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($notice !== ''): ?><p class="departure-notice" role="<?= http_response_code() >= 400 ? 'alert' : 'status' ?>"><?= departureEsc($notice) ?></p><?php endif; ?>
    <?php if (!empty($reservation)): ?>
        <p><button class="departure-button" type="button" data-inquiry-package="<?= departureEsc(strtolower($reservation['nation_name'])) ?>"
            data-departure-id="<?= departureEsc($reservation['departure_id']) ?>" data-departure-code="<?= departureEsc($reservation['tour_code']) ?>"
            data-departure-date="<?= departureEsc($reservation['start_date']) ?>" data-departure-end="<?= departureEsc($reservation['end_date']) ?>"
            data-departure-rate="<?= departureEsc($reservation['price']) ?>"
            data-departure-downpayment="<?= departureEsc($reservation['downpayment']) ?>" data-departure-slots="<?= departureEsc($reservation['slots']) ?>" hidden>
            Request seats for <?= departureEsc($reservation['tour_code']) ?></button></p>
    <?php endif; ?>
    <form class="departure-panel departure-filters" method="get" action="departures.php">
        <label class="departure-search">Tour code or package
            <input name="q" type="search" maxlength="160" value="<?= departureEsc($filters['q']) ?>" placeholder="Search by tour code or package">
        </label>
        <label>Departure from <input name="from" type="date" value="<?= departureEsc($filters['from']) ?>"></label>
        <label>Departure through <input name="to" type="date" value="<?= departureEsc($filters['to']) ?>"></label>
        <?php foreach (['origin' => ['Departure city', 'departure_city'], 'nation' => ['Destination nation', 'nation_name'],
                        'city' => ['Destination city', 'destination_city'], 'category' => ['Category', 'category']] as $name => [$label, $column]): ?>
            <?php
            $choices = $name === 'nation' ? $nations : array_unique(array_column($options, $column));
            if ($name === 'city' && $filters['nation'] !== '') {
                $choices = array_unique(array_column(array_filter($options, fn ($row) => $row['nation_name'] === $filters['nation']), $column));
            }
            if ($filters[$name] !== '' && !in_array($filters[$name], $choices, true)) {
                $choices[] = $filters[$name];
            }
            $choices = array_values(array_filter($choices, fn ($value) => $value !== ''));
            natcasesort($choices);
            ?>
            <label><?= departureEsc($label) ?>
                <select name="<?= departureEsc($name) ?>">
                    <option value="">Any</option>
                    <?php departureOptions(array_combine($choices, $choices), $filters[$name]); ?>
                </select>
            </label>
        <?php endforeach; ?>
        <div class="departure-form-actions">
            <label><input type="checkbox" name="available" value="1" <?= $filters['available'] ? 'checked' : '' ?>> Only available</label>
            <button class="departure-button" type="submit">Search</button>
            <a class="departure-quiet" href="departures.php">Reset</a>
        </div>
    </form>
    <?php if ($staffView): // the public site filters by nation in the form above ?>
    <nav class="departure-nations" aria-label="Filter departures by nation">
        <?php foreach (['' => 'All nations'] + array_combine($nations, $nations) as $value => $label): ?>
            <a <?= $filters['nation'] === $value ? 'aria-current="true"' : '' ?>
                href="<?= departureEsc(departureLink($filters, ['nation' => $value, 'city' => ''])) ?>"><?= departureEsc($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <section class="departure-panel departure-results" aria-labelledby="departure-results">
        <h2 id="departure-results"><?= count($departures) ?> departure<?= count($departures) === 1 ? '' : 's' ?></h2>
        <?php if ($editingId !== null && !$editInList) require __DIR__ . '/departure-editor.php'; ?>
        <?php if (!$departures): ?>
            <p class="departure-empty"><?= $options ? 'No departures match these filters.' : ($staffView ? 'No departures to show yet.' : 'No upcoming departures are published yet.') ?></p>
        <?php else: ?>
            <div class="departure-table-scroll" role="region" aria-label="Departure results">
                <table role="table">
                    <thead role="rowgroup"><tr role="row">
                        <th scope="col">Dates</th><th scope="col">Itinerary</th><th scope="col">Route</th>
                        <th scope="col">Per traveler</th><th scope="col">Carrier</th><th scope="col">Seats</th>
                        <?php if ($operations): ?><th scope="col">Commission</th><th scope="col">Handler and notes</th><?php endif; ?>
                        <th scope="col">Action</th>
                    </tr></thead>
                    <tbody role="rowgroup">
                    <?php foreach ($departures as $row): ?>
                        <tr role="row" data-nation="<?= departureEsc($row['nation_name']) ?>">
                            <td role="cell" data-label="Dates"><time datetime="<?= departureEsc($row['start_date']) ?>"><?= departureEsc($row['start_date']) ?></time>
                                <small>to <?= departureEsc($row['end_date']) ?></small></td>
                            <th scope="row" role="rowheader"><?= departureEsc($row['itinerary']) ?>
                                <small><?= departureEsc($row['tour_code']) ?> · <?= departureEsc($row['package_name']) ?></small>
                                <?php if ($row['category'] !== ''): ?><small><?= departureEsc($row['category']) ?></small><?php endif; ?>
                            </th>
                            <td role="cell" data-label="Route"><?= departureEsc($row['departure_city']) ?><small>to <?= departureEsc($row['destination_city']) ?>, <?= departureEsc($row['nation_name']) ?></small></td>
                            <td role="cell" data-label="Per traveler"><?= departureMoney($row['price']) ?><small><?= departureMoney($row['downpayment']) ?> down payment</small></td>
                            <td role="cell" data-label="Carrier"><?= departureEsc($row['carrier']) ?></td>
                            <td role="cell" data-label="Seats"><span class="departure-seats" data-available="<?= (int) $row['slots'] > 0 ? 'yes' : 'no' ?>">
                                <?= (int) $row['slots'] ?> <?= $staffView ? 'of ' . (int) $row['capacity'] : 'left' ?>
                            </span></td>
                            <?php if ($operations): ?>
                                <td role="cell" data-label="Commission"><?= departureMoney($row['commission']) ?></td>
                                <td role="cell" data-label="Handler"><?= departureEsc($row['handler_name'] ?? 'Unassigned') ?>
                                    <?php if (!empty($row['handler_email'])): ?>
                                        <small><a class="action-link" href="mailto:<?= departureEsc(rawurlencode($row['handler_email'])) ?>"><?= departureEsc($row['handler_email']) ?></a></small>
                                    <?php endif; ?>
                                    <?php if ($row['operations_note'] !== ''): ?><small><?= departureEsc($row['operations_note']) ?></small><?php endif; ?>
                                </td>
                            <?php endif; ?>
                            <td role="cell" class="departure-row-action">
                                <?php if ($canManage): ?>
                                    <a class="departure-quiet" href="departures.php?edit=<?= departureEsc($row['departure_id']) ?>#departure-editor">Edit</a>
                                    <small><?= $row['published'] ? 'Published' : 'Draft' ?></small>
                                <?php elseif ($staffView): ?>
                                    <?= $row['published'] ? 'Published' : 'Draft' ?>
                                <?php elseif ((int) $row['slots'] > 0): ?>
                                    <a class="departure-button" href="<?= departureEsc(departureLink($filters, ['reserve' => $row['departure_id'], 'booking' => 'open'])) ?>">Request seats</a>
                                <?php else: ?>
                                    <span class="departure-muted">Sold out</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($editInList && $editingId === (string) $row['departure_id']): ?>
                            <tr role="row" class="departure-edit-row"><td role="cell" colspan="<?= $operations ? 9 : 7 ?>"><?php require __DIR__ . '/departure-editor.php'; ?></td></tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>