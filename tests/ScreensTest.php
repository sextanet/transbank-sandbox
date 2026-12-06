<?php

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use SextaNet\TransbankSandbox\Outcome;
use SextaNet\TransbankSandbox\TestCard;
use SextaNet\TransbankSandbox\TransbankSandbox;
use SextaNet\TransbankSandbox\TransbankSandboxServiceProvider;

beforeEach(function () {
    config(['transbank-sandbox.screens' => 'full']);

    $this->sandbox = TransbankSandbox::enable();
});

function screen(string $token): string
{
    return route('transbank-sandbox.screen', $token);
}

it('takes the token from token_ws or TBK_TOKEN, by GET or POST', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->post(route('transbank-sandbox.webpay'), ['TBK_TOKEN' => $token])->assertRedirect(screen($token));
    $this->get(route('transbank-sandbox.webpay', ['token_ws' => $token]))->assertRedirect(screen($token));
    $this->post(route('transbank-sandbox.webpay'), ['TBK_TOKEN' => 'missing'])->assertNotFound();
});

it('pays with webpay through every screen', function (string $vci, Outcome $outcome) {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->get(screen($token))->assertOk()->assertSee('id="tarjetas"', false)->assertSee('Anular compra y volver')->assertSee('9.990');
    $this->post(screen($token))->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('name="card-number"', false)->assertSee('Continuar')->assertSee('Anular compra y volver');
    $this->post(screen($token), ['card-number' => '1111 2222 3333 4444'])->assertUnprocessable()->assertSee('Tarjeta no válida');
    $this->post(screen($token), ['card-number' => TestCard::RedcompraDebit->number()])->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('Pagar');
    $this->post(screen($token))->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('name="rutClient"', false)->assertSee('name="passwordClient"', false)->assertSee('Aceptar');
    $this->post(screen($token), ['rutClient' => '11.111.111-1', 'passwordClient' => '999'])->assertUnprocessable()->assertSee('RUT o clave incorrectos');
    $this->post(screen($token), ['rutClient' => '11.111.111-1', 'passwordClient' => '123'])->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('id="vci"', false)->assertSee('Rechazar');
    $this->post(screen($token), ['vci' => $vci])->assertRedirect("http://localhost/return?token_ws={$token}");

    expect(webpay($this->sandbox)->commit($token)->isApproved())->toBe($outcome === Outcome::Approved)
        ->and($this->sandbox->transactions()->sole()->card)->toBe(TestCard::RedcompraDebit);
})->with([['Aceptar', Outcome::Approved], ['Rechazar', Outcome::Rejected]]);

it('cancels a webpay purchase from any screen before paying', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->post(screen($token));

    $this->post(route('transbank-sandbox.cancel', $token))
        ->assertRedirect("http://localhost/return?TBK_TOKEN={$token}&TBK_ORDEN_COMPRA=order-1&TBK_ID_SESION=session-1");

    expect($this->sandbox->transactions()->sole()->outcome)->toBe(Outcome::Cancelled);
});

it('inscribes a oneclick card through every screen', function () {
    $token = oneclick_inscription($this->sandbox)->start('ana', 'ana@example.com', 'http://localhost/oneclick/response')->getToken();

    $this->post(route('transbank-sandbox.oneclick'), ['TBK_TOKEN' => $token])->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('id="tarjetas"', false)->assertSee('Abandonar y volver');
    $this->post(screen($token));

    $this->post(screen($token), ['card-number' => TestCard::AmexCredit->number()])->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('name="card-exp"', false)->assertSee('name="card-cvv"', false)->assertSee('Es mi correo')->assertSee('ana@example.com');
    $this->post(screen($token), ['card-exp' => '1227', 'card-cvv' => '1234'])->assertUnprocessable()->assertSee('Revisa la fecha de vencimiento y el CVV');
    $this->post(screen($token), ['card-exp' => '12/27', 'card-cvv' => '1234'])->assertRedirect(screen($token));

    $this->get(screen($token))->assertSee('Inscribir mi tarjeta');
    $this->post(screen($token));

    $this->post(screen($token), ['rutClient' => '11.111.111-1', 'passwordClient' => '123']);
    $this->post(screen($token), ['vci' => 'Aceptar'])->assertRedirect("http://localhost/oneclick/response?TBK_TOKEN={$token}");

    expect(oneclick_inscription($this->sandbox)->finish($token)->getResponseCode())->toBe(0);

    $this->sandbox->assertCardInscribed('ana', TestCard::AmexCredit);
});

it('abandons a oneclick inscription', function () {
    $token = oneclick_inscription($this->sandbox)->start('ana', 'ana@example.com', 'http://localhost/oneclick/response')->getToken();

    $this->post(screen($token));

    $this->post(route('transbank-sandbox.cancel', $token))->assertRedirect("http://localhost/oneclick/response?TBK_TOKEN={$token}");

    expect(oneclick_inscription($this->sandbox)->finish($token)->getResponseCode())->toBe(-96);
});

it('sends a finished flow back to the shop instead of showing the screens again', function () {
    $token = webpay($this->sandbox)->create('order-1', 'session-1', 9990, 'http://localhost/return')->getToken();

    $this->sandbox->resolve($token, Outcome::Approved);

    $this->get(screen($token))->assertRedirect("http://localhost/return?token_ws={$token}");
    $this->post(screen($token))->assertRedirect("http://localhost/return?token_ws={$token}");
});

it('registers the screens only in tests or when enabled in the config', function (?bool $enabled, string $environment, bool $registered) {
    app('router')->setRoutes(new RouteCollection);
    app()['env'] = $environment;
    config(['transbank-sandbox.enabled' => $enabled]);

    app()->register(TransbankSandboxServiceProvider::class, force: true);
    app('router')->getRoutes()->refreshNameLookups();

    expect(Route::has('transbank-sandbox.webpay'))->toBe($registered);
})->with([
    [null, 'testing', true],
    [null, 'local', false],
    [true, 'local', true],
    [false, 'testing', false],
]);
