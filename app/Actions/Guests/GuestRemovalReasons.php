<?php

namespace App\Actions\Guests;

use Illuminate\Validation\ValidationException;

class GuestRemovalReasons
{
    /** @return array<string,array{label:string,message:string}> */
    public function all(): array
    {
        return [
            'NOT_RECOGNIZED' => ['label' => 'Tidak teridentifikasi sebagai tamu undangan', 'message' => 'Pendaftaran Anda belum dapat dikonfirmasi sebagai bagian dari undangan penyelenggara.'],
            'UNCLEAR_IDENTITY' => ['label' => 'Informasi nama/identitas tidak jelas', 'message' => 'Informasi identitas pada pendaftaran Anda belum cukup jelas untuk dikonfirmasi oleh penyelenggara.'],
            'DUPLICATE_ENTRY' => ['label' => 'Pendaftaran duplikat', 'message' => 'Pendaftaran ini dibatalkan karena teridentifikasi sebagai duplikasi dari pendaftaran lainnya.'],
            'ADMIN_CORRECTION' => ['label' => 'Koreksi administratif penyelenggara', 'message' => 'Konfirmasi kehadiran Anda dibatalkan karena penyesuaian administrasi oleh penyelenggara.'],
        ];
    }

    /** @return array{label:string,message:string} */
    public function get(string $code): array
    {
        return $this->all()[$code] ?? throw ValidationException::withMessages(['reason_code' => 'Select an approved removal reason.']);
    }
}
