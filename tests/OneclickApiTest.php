<?php

use PHPUnit\Framework\AssertionFailedError;
use SextaNet\TransbankSandbox\Exceptions\UnknownToken;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\Product;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;
use Transbank\Webpay\Oneclick\Responses\InscriptionFinishResponse;

beforeEach(function () {
    $this->sandbox = TransbankSandbox::enable();
});

function inscribe(TransbankSandbox $sandbox, Outcome $outcome, TestCard $card = TestCard::VisaCredit): InscriptionFinishResponse
{
    $start = oneclick_inscription($sandbox)->start('ana', 'ana@example.com', 'http://localhost/oneclick/response');

    expect($start->getUrlWebpay())->toBe(route('transbank-sandbox.oneclick'))
        ->and($sandbox->resolve($start->getToken(), $outcome, $card))->toBe("http://localhost/oneclick/response?TBK_TOKEN={$start->getToken()}");

    return oneclick_inscription($sandbox)->finish($start->getToken());
}

it('inscribes a card and returns its tbk_user', function () {
    $finish = inscribe($this->sandbox, Outcome::Approved, TestCard::AmexCredit);

    expect($finish->getResponseCode())->toBe(0)
        ->and($finish->getTbkUser())->not->toBeEmpty()
        ->and($finish->getCardType())->toBe('AmericanExpress')
        ->and($finish->getCardNumber())->toBe('XXXXXXXXXXX2032');

    $this->sandbox->assertCardInscribed('ana', TestCard::AmexCredit);
});

it('answers -1 when the inscription is rejected and -96 when it is cancelled', function (Outcome $outcome, int $code) {
    $finish = inscribe($this->sandbox, $outcome);

    expect($finish->getResponseCode())->toBe($code)
        ->and($finish->getTbkUser())->toBeNull();

    expect(fn () => $this->sandbox->assertCardInscribed('ana'))->toThrow(AssertionFailedError::class);
})->with([[Outcome::Rejected, -1], [Outcome::Cancelled, -96]]);

it('does not inscribe a card that Transbank rejects', function () {
    expect(inscribe($this->sandbox, Outcome::Approved, TestCard::MastercardPrepaid)->getResponseCode())->toBe(-1);
});

it('charges an inscribed card', function () {
    $tbkUser = inscribe($this->sandbox, Outcome::Approved, TestCard::VisaPrepaid)->getTbkUser();

    $charge = oneclick_transaction($this->sandbox)->authorize('ana', $tbkUser, 'parent-1', charge_details(1500));

    expect($charge->getDetails()[0]->getStatus())->toBe('AUTHORIZED')
        ->and($charge->getDetails()[0]->getPaymentTypeCode())->toBe('VP')
        ->and($charge->getBuyOrder())->toBe('parent-1')
        ->and($charge->getCardNumber())->toBe('6590');

    $transaction = $this->sandbox->transactions()->sole();

    expect($transaction->product)->toBe(Product::Oneclick)
        ->and($transaction->amount)->toBe(1500)
        ->and($transaction->card)->toBe(TestCard::VisaPrepaid);

    $this->sandbox->assertPaid('parent-1', 1500);
});

it('forces the outcome of the next charges, even for cards it does not know', function () {
    $this->sandbox->chargesWill(Outcome::Rejected);

    $charge = oneclick_transaction($this->sandbox)->authorize('ana', 'unknown-user', 'parent-1', charge_details());

    expect($charge->isApproved())->toBeFalse();

    $this->sandbox->chargesWill(Outcome::Approved);

    oneclick_transaction($this->sandbox)->authorize('ana', 'unknown-user', 'parent-2', charge_details());

    $this->sandbox->assertNotPaid('parent-1')->assertPaid('parent-2', 1000);
});

it('does not charge an unknown card without a forced outcome', function () {
    oneclick_transaction($this->sandbox)->authorize('ana', 'unknown-user', 'parent-1', charge_details());
})->throws(UnknownToken::class);

it('deletes an inscription', function () {
    $tbkUser = inscribe($this->sandbox, Outcome::Approved)->getTbkUser();

    expect(oneclick_inscription($this->sandbox)->delete($tbkUser, 'ana'))->toBeTrue();

    expect(fn () => $this->sandbox->assertCardInscribed('ana'))->toThrow(AssertionFailedError::class);
});
