<?php

namespace SextaNet\TransbankSandbox;

use Closure;
use Illuminate\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;
use SextaNet\TransbankSandbox\Exceptions\SandboxNotEnabled;
use SextaNet\TransbankSandbox\Exceptions\UnknownToken;
use Transbank\Contracts\RequestService;
use Transbank\Webpay\Exceptions\WebpayRequestException;

class TransbankSandbox
{
    /**
     * @var list<Closure>
     */
    private array $disableCallbacks = [];

    public function __construct(private SandboxStore $store) {}

    public static function enable(): static
    {
        if (static::isEnabled()) {
            return static::instance();
        }

        $store = SandboxStore::fromConfig();
        $store->flush();

        return static::bind(new static($store));
    }

    public static function resume(): static
    {
        return static::isEnabled()
            ? static::instance()
            : static::bind(new static(SandboxStore::fromConfig()));
    }

    public static function disable(): void
    {
        if (! static::isEnabled()) {
            return;
        }

        $sandbox = static::instance();

        Container::getInstance()->forgetInstance(static::class);

        foreach ($sandbox->disableCallbacks as $callback) {
            $callback();
        }
    }

    public static function isEnabled(): bool
    {
        return Container::getInstance()->bound(static::class);
    }

    public static function instance(): static
    {
        if (! static::isEnabled()) {
            throw new SandboxNotEnabled;
        }

        return Container::getInstance()->make(static::class);
    }

    private static function bind(self $sandbox): static
    {
        Container::getInstance()->instance(static::class, $sandbox);

        return $sandbox;
    }

    public function whenDisabled(Closure $callback): static
    {
        $this->disableCallbacks[] = $callback;

        return $this;
    }

    public function requestService(): RequestService
    {
        return new SandboxRequestService($this);
    }

    public function lastToken(): ?string
    {
        return $this->store->read()['last_token'];
    }

    /**
     * @return array<string, mixed>
     */
    public function flow(string $token): array
    {
        return $this->store->read()['flows'][$token] ?? throw new UnknownToken($token);
    }

    /**
     * @param  array<string, mixed>  $flow
     */
    public function startFlow(array $flow): string
    {
        $token = bin2hex(random_bytes(32));

        $this->store->update(function (array &$state) use ($token, $flow) {
            $state['flows'][$token] = [...$flow, 'token' => $token, 'step' => 'method', 'card' => null, 'outcome' => null, 'committed' => false];
            $state['last_token'] = $token;

            if ($flow['product'] === Product::WebpayPlus->value) {
                $state['ledger'][] = ['flow', $token];
            }
        });

        $decision = $this->store->update(function (array &$state) use ($flow) {
            $state['decisions'][$flow['product']] ??= [];

            return array_shift($state['decisions'][$flow['product']]);
        });

        if ($decision) {
            $this->resolve($token, Outcome::from($decision['outcome']), TestCard::from($decision['card']), $decision['authenticated']);
        }

        return $token;
    }

    public function decide(Product $product, Outcome $outcome, TestCard $card, bool $authenticated = true): static
    {
        $this->store->update(function (array &$state) use ($product, $outcome, $card, $authenticated) {
            $state['decisions'][$product->value][] = ['outcome' => $outcome->value, 'card' => $card->value, 'authenticated' => $authenticated];
        });

        return $this;
    }

    /**
     * @return array{tbk_user: string, authorization_code: string}
     */
    public function inscribe(string $username, TestCard $card): array
    {
        if ($card->outcome() === Outcome::Rejected) {
            throw new InvalidArgumentException("The test card {$card->name} is rejected by Transbank, so it cannot be inscribed.");
        }

        $inscription = ['tbk_user' => (string) Str::uuid(), 'authorization_code' => (string) random_int(100000, 999999)];

        $this->store->update(function (array &$state) use ($inscription, $username, $card) {
            $state['inscriptions'][$inscription['tbk_user']] = ['username' => $username, 'card' => $card->value];
        });

        return $inscription;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function updateFlow(string $token, array $changes): void
    {
        $this->flow($token);

        $this->store->update(function (array &$state) use ($token, $changes) {
            $state['flows'][$token] = [...$state['flows'][$token], ...$changes];
        });
    }

    public function resolve(string $token, Outcome $outcome, TestCard $card = TestCard::VisaCredit, bool $authenticated = true): string
    {
        $flow = $this->flow($token);

        if ($outcome !== Outcome::Cancelled && (! $authenticated || $card->outcome() === Outcome::Rejected)) {
            $outcome = Outcome::Rejected;
        }

        $changes = [
            'step' => 'done',
            'outcome' => $outcome->value,
            'card' => $outcome === Outcome::Cancelled ? $flow['card'] : $card->value,
            'vci' => $authenticated ? 'TSY' : 'TSN',
            'authorization_code' => $outcome === Outcome::Approved ? (string) random_int(100000, 999999) : '000000',
            'transaction_date' => now()->toIso8601ZuluString('millisecond'),
        ];

        if ($outcome === Outcome::Approved && $flow['product'] === Product::Oneclick->value) {
            $changes['tbk_user'] = (string) Str::uuid();

            $this->store->update(function (array &$state) use ($changes, $flow, $card) {
                $state['inscriptions'][$changes['tbk_user']] = ['username' => $flow['username'], 'card' => $card->value];
            });
        }

        $this->updateFlow($token, $changes);

        return $this->returnUrl($token);
    }

    public function returnUrl(string $token): string
    {
        $flow = $this->flow($token);

        $parameters = match (true) {
            $flow['product'] === Product::Oneclick->value => ['TBK_TOKEN' => $token],
            $flow['outcome'] === Outcome::Cancelled->value => ['TBK_TOKEN' => $token, 'TBK_ORDEN_COMPRA' => $flow['buy_order'], 'TBK_ID_SESION' => $flow['session_id']],
            default => ['token_ws' => $token],
        };

        return $flow['return_url'].(str_contains($flow['return_url'], '?') ? '&' : '?').http_build_query($parameters);
    }

    /**
     * @return array<string, mixed>
     */
    public function commit(string $token, bool $markCommitted = true): array
    {
        $flow = $this->flow($token);

        if (! in_array($flow['outcome'], [Outcome::Approved->value, Outcome::Rejected->value], true)) {
            throw new WebpayRequestException('Invalid status for transaction while authorizing.', 'Transaction is not finished in the Transbank sandbox.', 422);
        }

        if ($markCommitted && $flow['committed']) {
            throw new WebpayRequestException('Transaction already committed.', 'Transaction already committed in the Transbank sandbox.', 422);
        }

        if ($markCommitted) {
            $this->updateFlow($token, ['committed' => true]);
        }

        $card = TestCard::from($flow['card']);
        $isApproved = $flow['outcome'] === Outcome::Approved->value;

        return [
            'vci' => $flow['vci'],
            'amount' => $flow['amount'],
            'status' => $isApproved ? 'AUTHORIZED' : 'FAILED',
            'buy_order' => $flow['buy_order'],
            'session_id' => $flow['session_id'],
            'card_detail' => ['card_number' => $card->lastDigits()],
            'accounting_date' => now()->format('md'),
            'transaction_date' => $flow['transaction_date'],
            'authorization_code' => $flow['authorization_code'],
            'payment_type_code' => $card->paymentTypeCode(),
            'response_code' => $isApproved ? 0 : -1,
            'installments_number' => 0,
        ];
    }

    public function chargesWill(?Outcome $outcome): static
    {
        $this->store->update(function (array &$state) use ($outcome) {
            $state['charges_will'] = $outcome?->value;
        });

        return $this;
    }

    /**
     * @param  list<array<string, mixed>>  $details
     * @return array<string, mixed>
     */
    public function charge(string $tbkUser, string $buyOrder, array $details): array
    {
        $state = $this->store->read();
        $inscription = $state['inscriptions'][$tbkUser] ?? null;
        $card = $inscription ? TestCard::from($inscription['card']) : null;
        $forced = $state['charges_will'] ? Outcome::from($state['charges_will']) : null;
        $outcome = $forced ?? $card?->outcome() ?? throw new UnknownToken($tbkUser);
        $isApproved = $outcome === Outcome::Approved;

        $this->store->update(function (array &$state) use ($buyOrder, $details, $card, $outcome) {
            $state['charges'][] = [
                'product' => Product::Oneclick->value,
                'buy_order' => $buyOrder,
                'amount' => array_sum(array_column($details, 'amount')),
                'card' => $card?->value,
                'outcome' => $outcome->value,
            ];
            $state['ledger'][] = ['charge', array_key_last($state['charges'])];
        });

        return [
            'buy_order' => $buyOrder,
            'card_detail' => ['card_number' => $card?->lastDigits() ?? '0000'],
            'accounting_date' => now()->format('md'),
            'transaction_date' => now()->toIso8601ZuluString('millisecond'),
            'details' => array_map(fn (array $detail): array => [
                'amount' => $detail['amount'],
                'status' => $isApproved ? 'AUTHORIZED' : 'FAILED',
                'authorization_code' => $isApproved ? (string) random_int(1000, 9999) : null,
                'payment_type_code' => $card?->paymentTypeCode() ?? 'VN',
                'response_code' => $isApproved ? 0 : -1,
                'installments_number' => $detail['installments_number'] ?? 0,
                'commerce_code' => $detail['commerce_code'],
                'buy_order' => $detail['buy_order'],
            ], $details),
        ];
    }

    public function deleteInscription(string $tbkUser): void
    {
        $this->store->update(function (array &$state) use ($tbkUser) {
            unset($state['inscriptions'][$tbkUser]);
        });
    }

    /**
     * @return Collection<int, SandboxTransaction>
     */
    public function transactions(): Collection
    {
        $state = $this->store->read();

        return collect($state['ledger'])->map(fn (array $entry): SandboxTransaction => SandboxTransaction::fromRecord(
            $entry[0] === 'flow' ? $state['flows'][$entry[1]] : $state['charges'][$entry[1]]
        ));
    }

    public function assertPaid(string $buyOrder, ?int $amount = null): static
    {
        $paid = $this->paid()->where('buyOrder', $buyOrder);

        Assert::assertTrue($paid->isNotEmpty(), "No approved Transbank sandbox payment for buy order [{$buyOrder}].");

        if ($amount !== null) {
            Assert::assertContains($amount, $paid->pluck('amount')->all(), "The approved payment for buy order [{$buyOrder}] was not for [{$amount}].");
        }

        return $this;
    }

    public function assertNotPaid(string $buyOrder): static
    {
        Assert::assertTrue($this->paid()->where('buyOrder', $buyOrder)->isEmpty(), "Buy order [{$buyOrder}] was paid in the Transbank sandbox.");

        return $this;
    }

    public function assertNothingPaid(): static
    {
        Assert::assertTrue($this->paid()->isEmpty(), 'Something was paid in the Transbank sandbox.');

        return $this;
    }

    public function assertCardInscribed(string $username, ?TestCard $card = null): static
    {
        $inscribed = collect($this->store->read()['inscriptions'])
            ->where('username', $username)
            ->when($card, fn (Collection $inscriptions) => $inscriptions->where('card', $card->value));

        Assert::assertTrue($inscribed->isNotEmpty(), "No card inscribed in the Transbank sandbox for [{$username}].");

        return $this;
    }

    /**
     * @return Collection<int, SandboxTransaction>
     */
    private function paid(): Collection
    {
        return $this->transactions()->filter(fn (SandboxTransaction $transaction): bool => $transaction->outcome === Outcome::Approved);
    }
}
