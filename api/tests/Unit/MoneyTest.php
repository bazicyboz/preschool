<?php

use App\Support\Money\Money;

it('converts between decimal strings and fils exactly', function () {
    expect(Money::toFils('1234.5'))->toBe(123450)
        ->and(Money::toFils('0.07'))->toBe(7)
        ->and(Money::toFils(19.99))->toBe(1999)
        ->and(Money::format(123450))->toBe('1234.50')
        ->and(Money::format(-5))->toBe('-0.05');
});

it('rounds VAT half up to the fils', function () {
    expect(Money::percentOf(Money::toFils('10.10'), '5.00'))->toBe(51) // 0.505 → 0.51
        ->and(Money::percentOf(Money::toFils('2500.00'), '5'))->toBe(12500)
        ->and(Money::percentOf(Money::toFils('2500.00'), '0'))->toBe(0);
});

it('rejects anything that is not a money amount', function () {
    Money::toFils('12.345');
})->throws(InvalidArgumentException::class);
