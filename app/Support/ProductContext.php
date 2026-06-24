<?php

namespace App\Support;

class ProductContext
{
    public function __construct(
        public readonly ?string $code,
        public readonly ?string $subdomain,
        public readonly string $host,
        public readonly bool $isCrossProductAdmin,
    ) {
    }

    /**
     * @param array{code: string, subdomain: string, admin: bool} $mapping
     */
    public static function fromMapping(string $host, array $mapping): self
    {
        return new self(
            code: $mapping['code'],
            subdomain: $mapping['subdomain'],
            host: $host,
            isCrossProductAdmin: $mapping['admin'],
        );
    }

    public static function none(string $host): self
    {
        return new self(
            code: null,
            subdomain: null,
            host: $host,
            isCrossProductAdmin: false,
        );
    }

    public function isResolved(): bool
    {
        return $this->code !== null;
    }
}
