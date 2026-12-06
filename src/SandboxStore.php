<?php

namespace SextaNet\TransbankSandbox;

use Closure;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Cache as CacheManager;

class SandboxStore
{
    private const KEY = 'transbank-sandbox:state';

    public function __construct(private Cache $cache) {}

    public static function fromConfig(): self
    {
        $store = config('transbank-sandbox.store');

        return new self($store ? CacheManager::store($store) : new Repository(new ArrayStore));
    }

    /**
     * @return array{flows: array<string, array<string, mixed>>, charges: list<array<string, mixed>>, ledger: list<array{0: string, 1: string|int}>, inscriptions: array<string, array{username: string, card: string}>, charges_will: ?string, last_token: ?string, decisions: array<string, list<array{outcome: string, card: string, authenticated: bool}>>}
     */
    public function read(): array
    {
        return $this->cache->get(self::KEY) ?? [
            'flows' => [],
            'charges' => [],
            'ledger' => [],
            'inscriptions' => [],
            'charges_will' => null,
            'last_token' => null,
            'decisions' => [],
        ];
    }

    public function update(Closure $change): mixed
    {
        $state = $this->read();
        $result = $change($state);

        $this->cache->forever(self::KEY, $state);

        return $result;
    }

    public function flush(): void
    {
        $this->cache->forget(self::KEY);
    }
}
