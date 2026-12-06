<?php

use SextaNet\TransbankSandbox\Exceptions\SandboxNotEnabled;
use SextaNet\TransbankSandbox\TransbankSandbox;

it('is not enabled until enable() is called', function () {
    expect(TransbankSandbox::isEnabled())->toBeFalse();

    TransbankSandbox::instance();
})->throws(SandboxNotEnabled::class);

it('returns the same instance while it is enabled', function () {
    $sandbox = TransbankSandbox::enable();

    expect(TransbankSandbox::isEnabled())->toBeTrue()
        ->and(TransbankSandbox::enable())->toBe($sandbox)
        ->and(TransbankSandbox::instance())->toBe($sandbox);
});

it('runs the disable callbacks and forgets the instance when disabled', function () {
    $calls = 0;

    TransbankSandbox::enable()->whenDisabled(function () use (&$calls) {
        $calls++;
    });

    TransbankSandbox::disable();

    expect($calls)->toBe(1)
        ->and(TransbankSandbox::isEnabled())->toBeFalse();
});

it('starts empty after being enabled again', function () {
    $sandbox = TransbankSandbox::enable();

    webpay($sandbox)->create('order-1', 'session-1', 1000, 'http://localhost/return');

    TransbankSandbox::disable();

    expect(TransbankSandbox::enable()->transactions())->toBeEmpty();
});

it('keeps what a previous instance saved when resumed over a shared cache store', function () {
    config(['transbank-sandbox.store' => 'file']);

    $token = webpay(TransbankSandbox::enable())->create('order-1', 'session-1', 1000, 'http://localhost/return')->getToken();

    app()->forgetInstance(TransbankSandbox::class);

    expect(TransbankSandbox::resume()->transactions()->sole()->token)->toBe($token);

    TransbankSandbox::disable();
});
