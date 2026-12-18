<?php

namespace App\Support;

/**
 * The result of the purchase calculation of one order (stage 16): the rows
 * that go into the purchase request and the materials without the conversion
 * pair (they are warned about on the card, not bought).
 */
final readonly class PurchaseNeed
{
    /**
     * @param  list<PurchaseNeedRow>  $rows
     * @param  list<array{0: \App\Models\Material, 1: float}>  $unconvertible
     */
    public function __construct(
        public array $rows,
        public array $unconvertible,
    ) {}

    public function isEmpty(): bool
    {
        return $this->rows === [] && $this->unconvertible === [];
    }
}
