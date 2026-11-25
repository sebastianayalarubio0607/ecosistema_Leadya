<?php

namespace App\Services\Advertising;

use App\Models\Customer;
use App\Models\MetaPage;

final readonly class AdvertisingAccount
{
    public function __construct(
        public Customer $customer,
        public string $platform,
        public string $id,
        public string $label,
        public ?MetaPage $page = null,
    ) {}

    public function externalUrl(): string
    {
        return $this->platform === 'meta'
            ? 'https://adsmanager.facebook.com/adsmanager/manage/campaigns?act='.$this->id
            : 'https://ads.google.com/aw/campaigns?ocid='.$this->id;
    }
}
