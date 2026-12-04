<?php

function departureFilters(array $input): array
{
    $filters = [];
    foreach (['q', 'origin', 'nation', 'city', 'category', 'from', 'to'] as $field) {
        $value = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        if (in_array($field, ['from', 'to'], true) && !departureDate($value)) {
            $value = '';
        }
        $filters[$field] = mb_substr($value, 0, 160);
    }
    $filters['available'] = ($input['available'] ?? '') === '1';
    return $filters;
}

function departureEsc(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function departureMoney(float|string $value): string
{
    return 'PHP ' . number_format((float) $value, 2);
}

function departureLink(array $filters, array $changes = []): string
{
    $query = http_build_query(array_filter(array_replace($filters, $changes)));
    return 'departures.php' . ($query === '' ? '' : '?' . $query);
}

function departureOptions(array $options, string $selected): void
{
    foreach ($options as $value => $label) {
        ?>
        <option value="<?= departureEsc($value) ?>" <?= (string) $value === $selected ? 'selected' : '' ?>><?= departureEsc($label) ?></option>
        <?php
    }
}
