<?php

use App\Support\Phone\PhoneNumber;

it('normalizes UAE numbers to E.164', function (string $raw, ?string $expected) {
    expect(PhoneNumber::normalize($raw, '971'))->toBe($expected);
})->with([
    'local mobile with spaces' => ['050 123 4567', '+971501234567'],
    'local mobile' => ['0501234567', '+971501234567'],
    'without trunk zero' => ['501234567', '+971501234567'],
    'international' => ['+971 50 123 4567', '+971501234567'],
    'double zero prefix' => ['00971501234567', '+971501234567'],
    'foreign number' => ['+44 20 7946 0958', '+442079460958'],
    'too short' => ['123', null],
    'empty' => ['  ', null],
]);
