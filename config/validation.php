<?php

declare(strict_types=1);

function validNpi(string $npi): bool
{
    if (!preg_match('/^[12][0-9]{9}$/D', $npi)) {
        return false;
    }

    $number = '80840' . $npi;
    $sum = 0;
    $double = false;

    for ($i = strlen($number) - 1; $i >= 0; $i--) {

        $digit = (int) $number[$i];

        if ($double) {
            $digit *= 2;

            if ($digit > 9) {
                $digit -= 9;
            }
        }

        $sum += $digit;
        $double = !$double;
    }

    return $sum % 10 === 0;
}

function validTaxId(string $value): bool
{
    return (bool) preg_match(
        '/^[0-9]{2}-?[0-9]{7}$/D',
        $value
    );
}

function validZipCode(string $value): bool
{
    return (bool) preg_match(
        '/^[0-9]{5}(-[0-9]{4})?$/D',
        $value
    );
}

function usStates(): array
{
    return explode(' ',
        'AL AK AZ AR CA CO CT DE DC FL GA HI ID IL IN ' .
        'IA KS KY LA ME MD MA MI MN MS MO MT NE NV NH ' .
        'NJ NM NY NC ND OH OK OR PA RI SC SD TN TX UT ' .
        'VT VA WA WV WI WY AS GU MP PR VI'
    );
}

function usTimezones(): array
{
    return [
        'America/New_York',
        'America/Chicago',
        'America/Denver',
        'America/Los_Angeles',
        'America/Phoenix',
        'America/Anchorage',
        'Pacific/Honolulu',
        'America/Puerto_Rico',
        'Pacific/Guam',
        'Pacific/Pago_Pago',
        'Pacific/Saipan',
        'America/St_Thomas'
    ];
}

function validTaxonomy(string $value): bool
{
    return (bool) preg_match(
        '/^[A-Z0-9]{10}$/D',
        $value
    );
}