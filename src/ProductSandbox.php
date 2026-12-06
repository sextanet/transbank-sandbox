<?php

namespace SextaNet\TransbankSandbox;

use InvalidArgumentException;

/**
 * @mixin TransbankSandbox
 */
abstract class ProductSandbox
{
    public function __construct(protected TransbankSandbox $sandbox) {}

    abstract public function product(): Product;

    public function sandbox(): TransbankSandbox
    {
        return $this->sandbox;
    }

    public function approvedCard(): TestCard
    {
        return TestCard::VisaCredit;
    }

    public function rejectedCard(): TestCard
    {
        return TestCard::MastercardCredit;
    }

    public function randomCard(): TestCard
    {
        return TestCard::cases()[array_rand(TestCard::cases())];
    }

    public function approvedTransaction(?TestCard $card = null): static
    {
        $card ??= $this->approvedCard();

        if ($card->outcome() === Outcome::Rejected) {
            throw new InvalidArgumentException("The test card {$card->name} is rejected by Transbank. Use rejectedTransaction() with it, or an approving card here.");
        }

        $this->sandbox->decide($this->product(), Outcome::Approved, $card);

        return $this;
    }

    public function rejectedTransaction(?TestCard $card = null): static
    {
        $card ??= $this->rejectedCard();

        $this->sandbox->decide($this->product(), Outcome::Rejected, $card, authenticated: $card->outcome() === Outcome::Rejected);

        return $this;
    }

    public function canceledTransaction(): static
    {
        $this->sandbox->decide($this->product(), Outcome::Cancelled, $this->approvedCard());

        return $this;
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $result = $this->sandbox->{$method}(...$arguments);

        return $result === $this->sandbox ? $this : $result;
    }
}
