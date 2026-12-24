<?php

namespace App\Enums;

enum ExpenseSource: string
{
    case Manual = 'manual';
    case VendorAgreement = 'vendor_agreement';
    case HistoricalVendorAgreement = 'historical_vendor_agreement';
}
