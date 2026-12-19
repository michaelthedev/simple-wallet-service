<?php

use App\Rules\Amount;

function amountFails(mixed $value): bool
{
    $failed = false;
    (new Amount)->validate('amount', $value, function () use (&$failed) {
        $failed = true;
    });

    return $failed;
}

it('accepts positive whole kobo amounts', function (mixed $value) {
    expect(amountFails($value))->toBeFalse();
})->with([1, 80_000, '80000']);

it('rejects negative, zero, fractional and non-numeric amounts', function (mixed $value) {
    expect(amountFails($value))->toBeTrue();
})->with([-1, '-1', 0, '0', 800.5, '800.50', 'abc', '', null, [[]]]);
