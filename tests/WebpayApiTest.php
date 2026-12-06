<?php

use PHPUnit\Framework\AssertionFailedError;
use SextaNet\TransbankSandbox\Exceptions\UnknownToken;
use SextaNet\TransbankSandbox\Exceptions\UnsupportedEndpoint;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\Product;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;
use Transbank\Webpay\Options;
use Transbank\Webpay\WebpayPlus\Exceptions\TransactionCommitException;

beforeEach(function () {
    $this->sandbox = TransbankSandbox::enable();
});

it('creates a pending transaction that points to the sandbox screens', function () {
    $response = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return');

    expect($response->getToken())->toHaveLength(64)
        ->and($response->getUrl())->toBe(route('transbank-sandbox.webpay'))
        ->and($this->sandbox->lastToken())->toBe($response->getToken());

    $transaction = $this->sandbox->transactions()->sole();

    expect($transaction->product)->toBe(Product::WebpayPlus)
        ->and($transaction->buyOrder)->toBe('order-1')
        ->and($transaction->sessionId)->toBe('session-1')
        ->and($transaction->amount)->toBe(9990)
        ->and($transaction->outcome)->toBeNull()
        ->and($transaction->returnUrl)->toBe('http://localhost/return');
});

it('commits an approved transaction with the fields of Transbank', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    expect($this->sandbox->resolve($token, Outcome::Approved))->toBe("http://localhost/return?token_ws={$token}");

    $commit = webpay($this->sandbox)->commit($token);

    expect($commit->isApproved())->toBeTrue()
        ->and($commit->getVci())->toBe('TSY')
        ->and($commit->getAmount())->toBe(9990)
        ->and($commit->getBuyOrder())->toBe('order-1')
        ->and($commit->getSessionId())->toBe('session-1')
        ->and($commit->getCardNumber())->toBe('6623')
        ->and($commit->getPaymentTypeCode())->toBe('VN')
        ->and($commit->getAuthorizationCode())->not->toBeEmpty();

    $this->sandbox->assertPaid('order-1', 9990);
});

it('rejects when the card is a rejecting one even if the user accepts', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->sandbox->resolve($token, Outcome::Approved, TestCard::MastercardCredit);

    $commit = webpay($this->sandbox)->commit($token);

    expect($commit->isApproved())->toBeFalse()
        ->and($commit->getResponseCode())->toBe(-1)
        ->and($commit->getStatus())->toBe('FAILED');

    $this->sandbox->assertNotPaid('order-1')->assertNothingPaid();
});

it('returns the abort parameters when the purchase is cancelled', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return?from=shop')->getToken();

    expect($this->sandbox->resolve($token, Outcome::Cancelled))
        ->toBe("http://localhost/return?from=shop&TBK_TOKEN={$token}&TBK_ORDEN_COMPRA=order-1&TBK_ID_SESION=session-1");

    expect($this->sandbox->transactions()->sole()->outcome)->toBe(Outcome::Cancelled);
});

it('does not commit a transaction that was not finished or was already committed', function (?Outcome $outcome) {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    if ($outcome) {
        $this->sandbox->resolve($token, $outcome);
    }

    if ($outcome === Outcome::Approved) {
        webpay($this->sandbox)->commit($token);
    }

    webpay($this->sandbox)->commit($token);
})->with([null, Outcome::Cancelled, Outcome::Approved])->throws(TransactionCommitException::class);

it('reports the status of a pending and of a finished transaction', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    expect(webpay($this->sandbox)->status($token)->getStatus())->toBe('INITIALIZED');

    $this->sandbox->resolve($token, Outcome::Approved);

    expect(webpay($this->sandbox)->status($token)->isApproved())->toBeTrue();
});

it('fails loudly on unknown tokens and unsupported endpoints', function () {
    expect(fn () => $this->sandbox->resolve('missing', Outcome::Approved))->toThrow(UnknownToken::class)
        ->and(fn () => $this->sandbox->requestService()->request('POST', 'rswebpaytransaction/api/webpay/v1.2/transactions/abc/refunds', [], new Options('key', 'code', Options::ENVIRONMENT_INTEGRATION)))
        ->toThrow(UnsupportedEndpoint::class, 'POST rswebpaytransaction/api/webpay/v1.2/transactions/abc/refunds');
});

it('fails the payment assertions when nothing matches', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();
    $this->sandbox->resolve($token, Outcome::Approved);

    expect(fn () => $this->sandbox->assertPaid('order-1', 1))->toThrow(AssertionFailedError::class)
        ->and(fn () => $this->sandbox->assertPaid('order-2'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $this->sandbox->assertNotPaid('order-1'))->toThrow(AssertionFailedError::class)
        ->and(fn () => $this->sandbox->assertNothingPaid())->toThrow(AssertionFailedError::class);
});
