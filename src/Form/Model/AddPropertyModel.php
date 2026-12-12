<?php

namespace App\Form\Model;

use App\Enum\ChargeHonoraires;

class AddPropertyModel
{
    public function __construct(
        public ?bool $isNomandat = null,
        public ?int $refMandat = null,
        public ?string $type_mandat = null,
        public ?int $destination = null,
        public ?ChargeHonoraires $chargeHonoraires = ChargeHonoraires::Acquereur,
    )
    {}
}