<?php

declare(strict_types=1);

namespace Deploy\Plan;

/**
 * Rozhodnutí, zda se v tomto běhu nahraje vendor/.
 */
final class VendorUploadDecision
{
    public function __construct(
        private readonly bool $uploadVendor,
        private readonly string $reason,
        private readonly bool $rememberHashAfterSuccess,
    ) {
    }

    public function uploadVendor(): bool
    {
        return $this->uploadVendor;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * Hash se smí zapsat jen po ostrém testovacím běhu, který vendor opravdu nahrál.
     */
    public function rememberHashAfterSuccess(): bool
    {
        return $this->rememberHashAfterSuccess;
    }

    public function summaryLine(): string
    {
        $verb = $this->uploadVendor ? 'nahraje se' : 'přeskočí se';

        return 'Vendor: ' . $verb . ' — ' . $this->reason;
    }
}
