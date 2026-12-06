<?php

namespace SextaNet\TransbankSandbox;

enum TestCard: string
{
    case VisaCredit = '4051885600446623';
    case AmexCredit = '370000000002032';
    case MastercardCredit = '5186059559590568';
    case RedcompraDebit = '4051884239937763';
    case RedcompraDebitAlternate = '4511346660037060';
    case RedcompraDebitRejected = '5186008541233829';
    case VisaPrepaid = '4051886000056590';
    case MastercardPrepaid = '5186174110629480';

    public static function fromNumber(string $number): ?self
    {
        return self::tryFrom(preg_replace('/\D/', '', $number));
    }

    public function number(): string
    {
        return $this->value;
    }

    public function outcome(): Outcome
    {
        return match ($this) {
            self::MastercardCredit, self::RedcompraDebitRejected, self::MastercardPrepaid => Outcome::Rejected,
            default => Outcome::Approved,
        };
    }

    public function type(): string
    {
        return match ($this) {
            self::VisaCredit, self::VisaPrepaid => 'Visa',
            self::AmexCredit => 'AmericanExpress',
            self::MastercardCredit, self::MastercardPrepaid => 'MasterCard',
            self::RedcompraDebit, self::RedcompraDebitAlternate, self::RedcompraDebitRejected => 'Redcompra',
        };
    }

    public function paymentTypeCode(): string
    {
        return match ($this) {
            self::RedcompraDebit, self::RedcompraDebitAlternate, self::RedcompraDebitRejected => 'VD',
            self::VisaPrepaid, self::MastercardPrepaid => 'VP',
            default => 'VN',
        };
    }

    public function lastDigits(): string
    {
        return substr($this->value, -4);
    }

    public function masked(): string
    {
        return str_repeat('X', strlen($this->value) - 4).$this->lastDigits();
    }
}
