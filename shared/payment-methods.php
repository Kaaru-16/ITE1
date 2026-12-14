<?php

// Travelers choose one of these (or Pay later) when booking; staff can also record "Other".
const TRAVELER_PAYMENT_METHODS = [
    'cash' => 'Cash',
    'bank_transfer' => 'Bank transfer',
    'gcash' => 'GCash',
    'maya' => 'Maya',
];
const PAYMENT_METHODS = TRAVELER_PAYMENT_METHODS + ['other' => 'Other'];
