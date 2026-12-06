<?php

namespace SextaNet\TransbankSandbox;

final readonly class SandboxTransaction
{
    public function __construct(
        public Product $product,
        public ?string $token,
        public string $buyOrder,
        public ?string $sessionId,
        public int $amount,
        public ?TestCard $card,
        public ?Outcome $outcome,
        public ?string $returnUrl,
    ) {}

    /**
     * @param  array<string, mixed>  $record
     */
    public static function fromRecord(array $record): self
    {
        return new self(
            Product::from($record['product']),
            $record['token'] ?? null,
            $record['buy_order'],
            $record['session_id'] ?? null,
            (int) $record['amount'],
            isset($record['card']) ? TestCard::from($record['card']) : null,
            isset($record['outcome']) ? Outcome::from($record['outcome']) : null,
            $record['return_url'] ?? null,
        );
    }
}
