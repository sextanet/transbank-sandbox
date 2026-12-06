<?php

namespace SextaNet\TransbankSandbox;

enum Product: string
{
    case WebpayPlus = 'webpay';
    case Oneclick = 'oneclick';

    /**
     * @return list<string>
     */
    public function steps(): array
    {
        return match ($this) {
            self::WebpayPlus => ['method', 'card', 'pay', 'bank', 'auth'],
            self::Oneclick => ['method', 'card', 'details', 'enroll', 'bank', 'auth'],
        };
    }

    public function payLabel(): string
    {
        return match ($this) {
            self::WebpayPlus => 'Pagar',
            self::Oneclick => 'Inscribir',
        };
    }

    public function cancelLabel(): string
    {
        return match ($this) {
            self::WebpayPlus => 'Anular compra y volver',
            self::Oneclick => 'Abandonar y volver',
        };
    }
}
