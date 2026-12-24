<?php

namespace App\Enums;

enum WeddingVendorFinancialSyncState: string
{
    case PendingReview = 'pending_review';
    case Enabled = 'enabled';
    case Blocked = 'blocked';
}
