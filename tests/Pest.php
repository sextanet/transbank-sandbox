<?php

use SextaNet\TransbankSandbox\Tests\TestCase;
use SextaNet\TransbankSandbox\TransbankSandbox;
use Transbank\Webpay\Oneclick;
use Transbank\Webpay\Oneclick\MallInscription;
use Transbank\Webpay\Oneclick\MallTransaction;
use Transbank\Webpay\Options;
use Transbank\Webpay\WebpayPlus;
use Transbank\Webpay\WebpayPlus\Transaction;

uses(TestCase::class)->in(__DIR__);

function webpay(TransbankSandbox $sandbox): Transaction
{
    return new Transaction(new Options(WebpayPlus::INTEGRATION_API_KEY, WebpayPlus::INTEGRATION_COMMERCE_CODE, Options::ENVIRONMENT_INTEGRATION), $sandbox->requestService());
}

function oneclick_inscription(TransbankSandbox $sandbox): MallInscription
{
    return new MallInscription(new Options(Oneclick::INTEGRATION_API_KEY, Oneclick::INTEGRATION_COMMERCE_CODE, Options::ENVIRONMENT_INTEGRATION), $sandbox->requestService());
}

function oneclick_transaction(TransbankSandbox $sandbox): MallTransaction
{
    return new MallTransaction(new Options(Oneclick::INTEGRATION_API_KEY, Oneclick::INTEGRATION_COMMERCE_CODE, Options::ENVIRONMENT_INTEGRATION), $sandbox->requestService());
}

function charge_details(int $amount = 1000): array
{
    return [['commerce_code' => '597055555542', 'buy_order' => 'detail-1', 'amount' => $amount, 'installments_number' => 0]];
}
