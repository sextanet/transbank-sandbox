# Transbank Sandbox

Laravel, Transbank, Webpay and SextaNet products and logos are property of their respective companies.

A local Transbank sandbox for testing Webpay Plus and Oneclick in Laravel, without leaving your machine. It replaces the HTTP calls of the official SDK (`transbank/transbank-sdk`) and serves a fake bank from your own app, so browser tests take a second instead of driving Transbank's integration site.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/sextanet/transbank-sandbox.svg?style=flat-square)](https://packagist.org/packages/sextanet/transbank-sandbox)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/sextanet/transbank-sandbox/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/sextanet/transbank-sandbox/actions?query=workflow%3Arun-tests+branch%3Amain)

## Installation

Install it as a dev dependency only:

```bash
composer require --dev sextanet/transbank-sandbox
```

It works with [sextanet/laravel-webpay](https://github.com/sextanet/laravel-webpay) and [sextanet/laravel-oneclick](https://github.com/sextanet/laravel-oneclick), which expose it through `fakeSandbox()`. Its screens are only registered while running tests.

## Usage

Decide the outcome before the purchase. The browser goes through the sandbox and straight back to your app:

```php
use SextaNet\LaravelWebpay\Facades\LaravelWebpay;

it('buys credits', function () {
    $webpay = LaravelWebpay::fakeSandbox()->approvedTransaction();

    visit(route('credits'))
        ->press('Buy')
        ->assertSee('Thanks for your purchase');

    $webpay->assertPaid('order-1', 9990);
});
```

```php
$webpay->approvedTransaction($webpay->approvedCard());
$webpay->rejectedTransaction($webpay->rejectedCard());
$webpay->rejectedTransaction($webpay->approvedCard()); // the bank rejects a good card
$webpay->canceledTransaction();
```

Oneclick works the same way for card inscriptions, and adds:

```php
use SextaNet\LaravelOneclick\Facades\LaravelOneclick;

$oneclick = LaravelOneclick::fakeSandbox();

$oneclick->approvedTransaction($oneclick->randomCard()); // inscribes the card, charges are approved
$oneclick->rejectedCharge();                             // next charges are rejected
$card = $oneclick->inscribedCard($user);                 // an already inscribed OneclickCard
```

When no outcome is decided, the sandbox shows a fake bank with every Transbank test card. Each card has a "Pagar" (or "Inscribir") button and an "El banco rechaza" button, reachable with `[data-card="VisaCredit"] [data-action="pay"]`. Set `TRANSBANK_SANDBOX_SCREENS=full` to get the step by step screens that mimic Transbank's site instead.

Assertions: `assertPaid()`, `assertNotPaid()`, `assertNothingPaid()` and `assertCardInscribed()`. All transactions are available through `transactions()`.

The full specification, in Spanish, is in [INSTRUCTIONS.md](INSTRUCTIONS.md).

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
