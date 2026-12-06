<?php

namespace SextaNet\TransbankSandbox;

use Psr\Http\Message\ResponseInterface;
use SextaNet\TransbankSandbox\Exceptions\UnsupportedEndpoint;
use Transbank\Contracts\RequestService;
use Transbank\Utils\TransbankApiRequest;
use Transbank\Webpay\Exceptions\WebpayRequestException;
use Transbank\Webpay\Options;

class SandboxRequestService implements RequestService
{
    private ?TransbankApiRequest $lastRequest = null;

    public function __construct(private TransbankSandbox $sandbox) {}

    public function request(string $method, string $endpoint, array $payload, Options $options): array
    {
        $this->lastRequest = new TransbankApiRequest($method, $options->getApiBaseUrl(), $endpoint, $payload, $options->getHeaders());

        $path = ltrim($endpoint, '/');
        $api = 'rswebpaytransaction/api/';

        return match (true) {
            $method === 'POST' && $path === $api.'webpay/v1.2/transactions' => $this->createWebpay($payload),
            $method === 'PUT' && $this->matches($path, $api.'webpay/v1.2/transactions/', $token) => $this->sandbox->commit($token),
            $method === 'GET' && $this->matches($path, $api.'webpay/v1.2/transactions/', $token) => $this->webpayStatus($token),
            $method === 'POST' && $path === $api.'oneclick/v1.2/inscriptions' => $this->startInscription($payload),
            $method === 'PUT' && $this->matches($path, $api.'oneclick/v1.2/inscriptions/', $token) => $this->finishInscription($token),
            $method === 'DELETE' && $path === $api.'oneclick/v1.2/inscriptions' => $this->deleteInscription($payload),
            $method === 'POST' && $path === $api.'oneclick/v1.2/transactions' => $this->sandbox->charge($payload['tbk_user'], $payload['buy_order'], $payload['details']),
            default => throw new UnsupportedEndpoint($method, $endpoint),
        };
    }

    public function getLastResponse(): ?ResponseInterface
    {
        return null;
    }

    public function getLastRequest(): ?TransbankApiRequest
    {
        return $this->lastRequest;
    }

    private function matches(string $path, string $prefix, ?string &$token): bool
    {
        if (! str_starts_with($path, $prefix) || str_contains(substr($path, strlen($prefix)), '/')) {
            return false;
        }

        $token = substr($path, strlen($prefix));

        return $token !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{token: string, url: string}
     */
    private function createWebpay(array $payload): array
    {
        $token = $this->sandbox->startFlow([
            'product' => Product::WebpayPlus->value,
            'buy_order' => $payload['buy_order'],
            'session_id' => $payload['session_id'],
            'amount' => (int) $payload['amount'],
            'return_url' => $payload['return_url'],
        ]);

        return ['token' => $token, 'url' => route('transbank-sandbox.webpay')];
    }

    /**
     * @return array<string, mixed>
     */
    private function webpayStatus(string $token): array
    {
        $flow = $this->sandbox->flow($token);

        if (! in_array($flow['outcome'], [Outcome::Approved->value, Outcome::Rejected->value], true)) {
            return [
                'amount' => $flow['amount'],
                'status' => 'INITIALIZED',
                'buy_order' => $flow['buy_order'],
                'session_id' => $flow['session_id'],
            ];
        }

        return $this->sandbox->commit($token, markCommitted: false);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{token: string, url_webpay: string}
     */
    private function startInscription(array $payload): array
    {
        $token = $this->sandbox->startFlow([
            'product' => Product::Oneclick->value,
            'username' => $payload['username'],
            'email' => $payload['email'],
            'return_url' => $payload['response_url'],
        ]);

        return ['token' => $token, 'url_webpay' => route('transbank-sandbox.oneclick')];
    }

    /**
     * @return array<string, mixed>
     */
    private function finishInscription(string $token): array
    {
        $flow = $this->sandbox->flow($token);
        $outcome = $flow['outcome'] ? Outcome::from($flow['outcome']) : null;

        if (! $outcome) {
            throw new WebpayRequestException('Invalid status for inscription.', 'Inscription is not finished in the Transbank sandbox.', 422);
        }

        $card = $outcome === Outcome::Approved ? TestCard::from($flow['card']) : null;

        return [
            'response_code' => match ($outcome) {
                Outcome::Approved => 0,
                Outcome::Rejected => -1,
                Outcome::Cancelled => -96,
            },
            'tbk_user' => $flow['tbk_user'] ?? null,
            'authorization_code' => $card ? $flow['authorization_code'] : null,
            'card_type' => $card?->type(),
            'card_number' => $card?->masked(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, never>
     */
    private function deleteInscription(array $payload): array
    {
        $this->sandbox->deleteInscription($payload['tbk_user']);

        return [];
    }
}
