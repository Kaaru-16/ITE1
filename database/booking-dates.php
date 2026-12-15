<?php

const BOOKING_TIME_ZONE = 'Asia/Manila';
const PACKAGE_JOURNEY_DAYS = [
    'mondstadt' => 3,
    'liyue' => 4,
    'inazuma' => 4,
    'sumeru' => 3,
    'fontaine' => 5,
    'natlan' => 4,
    'snezhnaya' => 5,
];

function bookingToday(): DateTimeImmutable
{
    return new DateTimeImmutable('today', new DateTimeZone(BOOKING_TIME_ZONE));
}

function earliestBookingDate(): string
{
    return bookingToday()->modify('+1 day')->format('Y-m-d');
}

function bookingReturnDate(string $departure, string $package): ?string
{
    $days = PACKAGE_JOURNEY_DAYS[strtolower($package)] ?? null;
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $departure);
    if ($days === null || !$start || $start->format('Y-m-d') !== $departure) {
        return null;
    }
    // Day one is the departure date.
    return $start->modify('+' . ($days - 1) . ' days')->format('Y-m-d');
}
