<?php

namespace App\Actions\Guests;

use Illuminate\Validation\ValidationException;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class NormalizeIndonesianPhone
{
    public function handle(string $phoneNumber): string
    {
        $input = trim($phoneNumber);

        if (strlen($input) > 255 || preg_match('/\A\+?[0-9\s().-]+\z/u', $input) !== 1) {
            throw $this->invalidPhone();
        }

        $phoneUtil = PhoneNumberUtil::getInstance();

        try {
            $number = $phoneUtil->parse($input, 'ID');
        } catch (NumberParseException) {
            throw $this->invalidPhone();
        }

        if ($number->getCountryCode() !== 62 || $number->hasExtension() || ! $phoneUtil->isValidNumberForRegion($number, 'ID')) {
            throw $this->invalidPhone();
        }

        return $phoneUtil->format($number, PhoneNumberFormat::E164);
    }

    private function invalidPhone(): ValidationException
    {
        return ValidationException::withMessages(['phone_number' => __('Enter a valid Indonesian phone number (+62).')]);
    }
}
