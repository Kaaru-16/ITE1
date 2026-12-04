<?php
// Passenger manifest rules shared by traveler accounts on the public site and the Director in the Guild Portal.
// All queries use prepared statements with bound parameters.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/departures.php';

const PASSENGER_GENDERS = ['Female', 'Male', 'Other', 'Prefer not to say'];

/**
 * Validates passenger input. Returns [values, errors]; values are safe to bind.
 */
function passengerInput(array $input): array
{
    $text = static fn(string $key): string => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
    $values = [
        'full_name' => $text('full_name'),
        'birth_date' => $text('birth_date'),
        'gender' => $text('gender'),
        'nationality' => $text('nationality'),
        'document_no' => strtoupper($text('document_no')),
        'special_needs' => $text('special_needs'),
    ];
    $errors = [];
    if ($values['full_name'] === '' || mb_strlen($values['full_name']) > 120
        || preg_match('/[\p{N}\p{Cc}<>]/u', $values['full_name'])) {
        $errors['full_name'] = 'Enter the passenger\'s full name (letters only, up to 120 characters).';
    }
    if ($values['birth_date'] !== '') {
        if (!departureDate($values['birth_date']) || $values['birth_date'] > bookingToday()->format('Y-m-d')
            || $values['birth_date'] < '1900-01-01') {
            $errors['birth_date'] = 'Enter a valid birth date that is not in the future.';
        }
    }
    if ($values['gender'] !== '' && !in_array($values['gender'], PASSENGER_GENDERS, true)) {
        $errors['gender'] = 'Choose a listed option.';
    }
    if (mb_strlen($values['nationality']) > 80 || preg_match('/[\p{N}\p{Cc}<>]/u', $values['nationality'])) {
        $errors['nationality'] = 'Enter a nationality of up to 80 letters.';
    }
    if ($values['document_no'] !== '' && !preg_match('/\A[A-Z0-9][A-Z0-9 -]{2,39}\z/', $values['document_no'])) {
        $errors['document_no'] = 'Use 3-40 letters, digits, spaces or dashes for the passport / ID number.';
    }
    if (mb_strlen($values['special_needs']) > 240 || preg_match('/\p{Cc}/u', str_replace(["\r", "\n"], '', $values['special_needs']))) {
        $errors['special_needs'] = 'Keep special needs under 240 characters.';
    }
    $values['birth_date'] = $values['birth_date'] === '' ? null : $values['birth_date'];
    $values['gender'] = $values['gender'] === '' ? null : $values['gender'];
    return [$values, $errors];
}

/** A booking's passengers from order_details.passengers: a JSON list, each with an id that is stable within the booking. */
function orderPassengers(?string $json): array
{
    return $json ? json_decode($json, true, 4, JSON_THROW_ON_ERROR) : [];
}

/** Reads a booking's passengers with its row locked (null if there is no such booking); call inside a transaction. */
function lockedPassengers(PDO $db, string $orderId): ?array
{
    $row = departureQuery($db, 'SELECT passengers FROM order_details WHERE order_id = ? FOR UPDATE', [$orderId])->fetch();
    return $row ? orderPassengers($row['passengers']) : null;
}

function storePassengers(PDO $db, string $orderId, array $passengers): void
{
    departureQuery($db, 'UPDATE order_details SET passengers = ? WHERE order_id = ?', [$passengers
        ? json_encode(array_values($passengers), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : null, $orderId]);
}

/** Adds a passenger, or with $id replaces that one's details; false when that passenger no longer exists. */
function putPassenger(array $passengers, array $values, ?string $id = null): array|false
{
    if ($id === null) {
        $passengers[] = ['id' => max([0, ...array_column($passengers, 'id')]) + 1] + $values;
        return $passengers;
    }
    foreach ($passengers as $index => $passenger) {
        if ((string) $passenger['id'] === $id) {
            $passengers[$index] = ['id' => $passenger['id']] + $values;
            return $passengers;
        }
    }
    return false;
}
