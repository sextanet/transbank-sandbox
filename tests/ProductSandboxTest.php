<?php

use SextaNet\TransbankSandbox\OneclickSandbox;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;
use SextaNet\TransbankSandbox\WebpaySandbox;

beforeEach(function () {
    $this->webpay = new WebpaySandbox(TransbankSandbox::enable());
    $this->oneclick = new OneclickSandbox(TransbankSandbox::enable());
});

function create_webpay(TransbankSandbox $sandbox, string $buyOrder = 'order-1'): string
{
    return webpay($sandbox)->create($buyOrder, 'session-1', 9990, 'http://localhost/return')->getToken();
}

function start_inscription(TransbankSandbox $sandbox): string
{
    return oneclick_inscription($sandbox)->start('ana', 'ana@example.com', 'http://localhost/oneclick/response')->getToken();
}

it('gives cards that approve, reject or any of them', function () {
    expect($this->webpay->approvedCard()->outcome())->toBe(Outcome::Approved)
        ->and($this->webpay->rejectedCard()->outcome())->toBe(Outcome::Rejected)
        ->and($this->oneclick->randomCard())->toBeInstanceOf(TestCard::class);
});

it('approves the next webpay transaction without going through the screens', function () {
    $this->webpay->approvedTransaction(TestCard::RedcompraDebit);

    $token = create_webpay($this->webpay->sandbox());

    $this->get(route('transbank-sandbox.webpay', ['token_ws' => $token]))->assertRedirect("http://localhost/return?token_ws={$token}");

    $commit = webpay($this->webpay->sandbox())->commit($token);

    expect($commit->isApproved())->toBeTrue()
        ->and($commit->getPaymentTypeCode())->toBe('VD');

    $this->webpay->assertPaid('order-1', 9990);
});

it('rejects with a rejecting card, or when the bank rejects a good card', function (?TestCard $card, string $vci) {
    $this->webpay->rejectedTransaction($card);

    $commit = webpay($this->webpay->sandbox())->commit(create_webpay($this->webpay->sandbox()));

    expect($commit->isApproved())->toBeFalse()
        ->and($commit->getVci())->toBe($vci);
})->with([
    'default rejecting card' => [null, 'TSY'],
    'bank rejects a good card' => [TestCard::VisaCredit, 'TSN'],
]);

it('cancels the next webpay transaction', function () {
    $this->webpay->canceledTransaction();

    $token = create_webpay($this->webpay->sandbox());

    $this->get(route('transbank-sandbox.webpay', ['token_ws' => $token]))
        ->assertRedirect("http://localhost/return?TBK_TOKEN={$token}&TBK_ORDEN_COMPRA=order-1&TBK_ID_SESION=session-1");
});

it('does not approve a transaction with a card that rejects', function () {
    $this->webpay->approvedTransaction(TestCard::MastercardCredit);
})->throws(InvalidArgumentException::class, 'MastercardCredit');

it('uses the decisions in order, one per transaction, and then shows the screens again', function () {
    $this->webpay->approvedTransaction()->canceledTransaction();

    $first = create_webpay($this->webpay->sandbox(), 'order-1');
    $second = create_webpay($this->webpay->sandbox(), 'order-2');
    $third = create_webpay($this->webpay->sandbox(), 'order-3');

    expect($this->webpay->transactions()->pluck('outcome')->all())->toBe([Outcome::Approved, Outcome::Cancelled, null]);

    $this->get(route('transbank-sandbox.screen', $third))->assertOk();
});

it('keeps the decisions of each product apart', function () {
    $this->webpay->approvedTransaction();

    $token = start_inscription($this->oneclick->sandbox());

    expect($this->oneclick->sandbox()->flow($token)['outcome'])->toBeNull();

    create_webpay($this->webpay->sandbox());

    $this->webpay->assertPaid('order-1');
});

it('inscribes and charges with oneclick when the transaction is approved', function () {
    $this->oneclick->approvedTransaction(TestCard::AmexCredit);

    $token = start_inscription($this->oneclick->sandbox());

    $this->get(route('transbank-sandbox.oneclick', ['TBK_TOKEN' => $token]))->assertRedirect("http://localhost/oneclick/response?TBK_TOKEN={$token}");

    $tbkUser = oneclick_inscription($this->oneclick->sandbox())->finish($token)->getTbkUser();

    expect(oneclick_transaction($this->oneclick->sandbox())->authorize('ana', $tbkUser, 'parent-1', charge_details())->isApproved())->toBeTrue();

    $this->oneclick->assertCardInscribed('ana', TestCard::AmexCredit);
});

it('rejects or abandons the oneclick inscription', function (string $method, int $code) {
    $this->oneclick->{$method}();

    $token = start_inscription($this->oneclick->sandbox());

    expect(oneclick_inscription($this->oneclick->sandbox())->finish($token)->getResponseCode())->toBe($code);
})->with([['rejectedTransaction', -1], ['canceledTransaction', -96]]);

it('rejects the charges of an inscribed card', function () {
    $tbkUser = $this->oneclick->sandbox()->inscribe('ana', TestCard::VisaCredit)['tbk_user'];

    $this->oneclick->rejectedCharge();

    expect(oneclick_transaction($this->oneclick->sandbox())->authorize('ana', $tbkUser, 'parent-1', charge_details())->isApproved())->toBeFalse();

    $this->oneclick->assertNotPaid('parent-1');
});

it('inscribes a card directly, without a flow', function () {
    $inscription = $this->oneclick->sandbox()->inscribe('ana', TestCard::VisaPrepaid);

    expect($inscription)->toHaveKeys(['tbk_user', 'authorization_code'])
        ->and(oneclick_transaction($this->oneclick->sandbox())->authorize('ana', $inscription['tbk_user'], 'parent-1', charge_details())->isApproved())->toBeTrue();

    $this->oneclick->assertCardInscribed('ana', TestCard::VisaPrepaid);
});
