<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingVendor;

class WeddingVendorPolicy
{
    public function __construct(private WeddingPolicy $weddingPolicy) {}

    public function viewAny(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->view($user, $wedding);
    }

    public function view(User $user, WeddingVendor $vendor): bool
    {
        return $vendor->wedding !== null && $this->weddingPolicy->view($user, $vendor->wedding);
    }

    public function create(User $user, Wedding $wedding): bool
    {
        return $this->weddingPolicy->update($user, $wedding);
    }

    public function update(User $user, WeddingVendor $vendor): bool
    {
        return $vendor->wedding !== null && $this->weddingPolicy->update($user, $vendor->wedding);
    }

    public function delete(User $user, WeddingVendor $vendor): bool
    {
        return $this->update($user, $vendor);
    }
}
