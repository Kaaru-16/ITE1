<?php
// Director: tour packages, one per nation page (edit name, price, description and visibility; the editor opens under its row).
$fragmentRoute = 'packages';
$handlePost = static fn(PDO $db, array $input): string => savePackage($db, $input);
require __DIR__ . '/includes/director-fragment.php';

$filters = [];
foreach (['q', 'nation', 'status'] as $key) {
    $filters[$key] = is_string($_GET[$key] ?? null) ? mb_substr(trim($_GET[$key]), 0, 80) : '';
}
$nations = $pdo->query('SELECT nation_id, nation_name FROM nations ORDER BY nation_name')->fetchAll(PDO::FETCH_KEY_PAIR);
$packages = packageRows($pdo, $filters);
$edit = null;
$id = departureId($noticeIsError ? ($_POST['id'] ?? null) : ($_GET['edit'] ?? null));
if ($id !== null) {
    $edit = departureQuery($pdo, 'SELECT p.*, n.nation_name FROM packages p JOIN nations n ON n.nation_id = p.nation_id WHERE p.package_id = ?', [$id])->fetch() ?: null;
    if ($edit && $noticeIsError) $edit = array_filter($_POST, 'is_string') + $edit;
}
?>
<div class="section-header">
    <div>
        <h1 class="page-title">Tour packages</h1>
        <p class="page-subtitle">Each nation page has one package. Edit its price, description or visibility. Slots are managed per departure in Departure inventory.</p>
    </div>
</div>
<?php if ($notice !== ''): ?>
    <p class="departure-notice" role="<?= $noticeIsError ? 'alert' : 'status' ?>"><?= departureEsc($notice) ?></p>
<?php endif; ?>

<form class="departure-panel departure-filters" method="get" action="packages.php">
    <label class="departure-search">Search <input type="search" name="q" maxlength="80" value="<?= departureEsc($filters['q']) ?>" placeholder="Package name or description"></label>
    <label>Nation
        <select name="nation"><option value="">Any</option><?php departureOptions(array_combine($nations, $nations), $filters['nation']); ?></select>
    </label>
    <label>Status
        <select name="status"><option value="">Any</option><?php departureOptions(['active' => 'Active', 'inactive' => 'Inactive'], $filters['status']); ?></select>
    </label>
    <div class="departure-form-actions">
        <button class="departure-button" type="submit">Search</button>
        <a class="departure-quiet" href="packages.php">Reset</a>
    </div>
</form>

<section class="departure-panel departure-results" aria-labelledby="package-results">
    <h2 id="package-results"><?= count($packages) ?> package<?= count($packages) === 1 ? '' : 's' ?></h2>
    <?php if (!$packages): ?>
        <p class="departure-empty">No packages match these filters.</p>
    <?php else: ?>
    <div class="departure-table-scroll" role="region" aria-label="Package results" tabindex="0">
        <table>
            <thead><tr><th scope="col">Package</th><th scope="col">Nation</th><th scope="col">Base price</th>
                <th scope="col">Departures</th><th scope="col">Upcoming seats</th><th scope="col">Bookings</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($packages as $row): ?>
                <tr>
                    <th scope="row"><?= departureEsc($row['package_name']) ?>
                        <?php if ($row['description'] !== ''): ?><small><?= departureEsc($row['description']) ?></small><?php endif; ?></th>
                    <td data-label="Nation"><?= departureEsc($row['nation_name']) ?></td>
                    <td data-label="Base price"><?= departureMoney($row['package_price']) ?></td>
                    <td data-label="Departures"><?= (int) $row['departures'] ?><small><?= (int) $row['upcoming'] ?> open</small></td>
                    <td data-label="Upcoming seats"><?= (int) $row['seats'] ?></td>
                    <td data-label="Bookings"><?= (int) $row['bookings'] ?></td>
                    <td data-label="Status"><?= $row['is_active'] ? 'Active' : 'Inactive' ?></td>
                    <td class="departure-row-action">
                        <a class="departure-quiet" href="packages.php?edit=<?= departureEsc($row['package_id']) ?>#package-editor">Edit</a>
                        <a class="departure-quiet" href="departures.php?<?= departureEsc(http_build_query(['q' => $row['package_name']])) ?>" data-workspace-link="departures">Slots</a>
                    </td>
                </tr>
                <?php if ($edit && (string) $edit['package_id'] === (string) $row['package_id']): ?>
                <tr><td colspan="8">
                    <section class="departure-editor" aria-labelledby="package-editor">
                        <h2 id="package-editor">Edit package</h2>
                        <form method="post" action="packages.php">
                            <?= fragmentCsrf($csrf) ?>
                            <input type="hidden" name="id" value="<?= departureEsc($edit['package_id']) ?>">
                            <label>Package name <input name="package_name" maxlength="80" required value="<?= departureEsc($edit['package_name'] ?? '') ?>"></label>
                            <label>Nation <input value="<?= departureEsc($edit['nation_name']) ?>" readonly></label>
                            <label>Base price per traveler (PHP) <input name="package_price" inputmode="decimal" pattern="[0-9]{1,8}(\.[0-9]{1,2})?" required value="<?= departureEsc($edit['package_price'] ?? '') ?>"></label>
                            <label class="departure-search">Description <input name="description" maxlength="500" value="<?= departureEsc($edit['description'] ?? '') ?>"></label>
                            <div class="departure-form-actions">
                                <label><input type="checkbox" name="is_active" value="1" <?= !empty($edit['is_active']) ? 'checked' : '' ?>> Active (visible to customers)</label>
                                <button class="departure-button" type="submit">Save package</button>
                                <a class="departure-quiet" href="packages.php">Cancel</a>
                            </div>
                        </form>
                    </section>
                </td></tr>
                <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>