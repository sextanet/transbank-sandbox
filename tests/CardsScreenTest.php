<?php

use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;

beforeEach(function () {
    $this->sandbox = TransbankSandbox::enable();
});

function choose(string $token): string
{
    return route('transbank-sandbox.choose', $token);
}

it('shows the fake bank with every test card by default', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $response = $this->get(route('transbank-sandbox.screen', $token))->assertOk()
        ->assertSee('Banco de pruebas')
        ->assertSee('9.990')
        ->assertSee('Anular compra y volver')
        ->assertDontSee('name="card-number"', false);

    foreach (TestCard::cases() as $card) {
        $response->assertSee("data-card=\"{$card->name}\"", false)->assertSee($card->lastDigits());
    }
});

it('pays with the chosen card in one click', function (TestCard $card, string $action, bool $approved) {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->post(choose($token), ['card' => $card->name, 'action' => $action])->assertRedirect("http://localhost/return?token_ws={$token}");

    expect(webpay($this->sandbox)->commit($token)->isApproved())->toBe($approved);
})->with([
    'approving card' => [TestCard::VisaCredit, 'pay', true],
    'rejecting card' => [TestCard::MastercardCredit, 'pay', false],
    'bank rejects' => [TestCard::VisaCredit, 'bank-rejects', false],
]);

it('inscribes a oneclick card in one click', function () {
    $token = oneclick_inscription($this->sandbox)->start('ana', 'ana@example.com', 'http://localhost/oneclick/response')->getToken();

    $this->get(route('transbank-sandbox.screen', $token))->assertSee('Inscribir')->assertSee('Abandonar y volver');

    $this->post(choose($token), ['card' => TestCard::AmexCredit->name, 'action' => 'pay'])->assertRedirect("http://localhost/oneclick/response?TBK_TOKEN={$token}");

    $this->sandbox->assertCardInscribed('ana', TestCard::AmexCredit);
});

it('refuses an unknown card or action', function (array $input) {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->post(choose($token), $input)->assertUnprocessable();
})->with([
    [['card' => 'NoSuchCard', 'action' => 'pay']],
    [['card' => 'VisaCredit', 'action' => 'steal']],
]);
