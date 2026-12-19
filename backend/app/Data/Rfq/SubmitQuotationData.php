<?php

declare(strict_types=1);

namespace App\Data\Rfq;

final readonly class SubmitQuotationData
{
    public function __construct(
        public int $unitPrice,
        public string $quantityKg,
        public ?string $deliveryTerms,
        public ?string $paymentTerms,
        public ?string $deliveryDate,
        public ?string $note,
    ) {}
}
