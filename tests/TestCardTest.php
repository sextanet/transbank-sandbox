<?php

use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\TestCard;

it('finds a card by its number, with or without spaces', function () {
    expect(TestCard::fromNumber('4051 8856 0044 6623'))->toBe(TestCard::VisaCredit)
        ->and(TestCard::fromNumber('370000000002032'))->toBe(TestCard::AmexCredit)
        ->and(TestCard::fromNumber('1234 5678 9012 3456'))->toBeNull();
});

it('knows the outcome, type and last digits of each card', function () {
    expect(TestCard::VisaCredit->outcome())->toBe(Outcome::Approved)
        ->and(TestCard::MastercardCredit->outcome())->toBe(Outcome::Rejected)
        ->and(TestCard::RedcompraDebitRejected->outcome())->toBe(Outcome::Rejected)
        ->and(TestCard::AmexCredit->type())->toBe('AmericanExpress')
        ->and(TestCard::RedcompraDebit->paymentTypeCode())->toBe('VD')
        ->and(TestCard::VisaCredit->lastDigits())->toBe('6623');
});
