<?php

namespace App\Actions\Weddings;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;

class PrepareWeddingReset
{
    public function __construct(private AuthorizeWeddingReset $authorize, private ClassifyWeddingReset $classify) {}

    public function handle(User $actor, Wedding $wedding, string $expectedCycle): string
    {
        return DB::transaction(function () use ($actor, $wedding, $expectedCycle): string {
            $lockedWedding = $this->authorize->handle($actor, $wedding);

            return $this->classify->handle($lockedWedding, $expectedCycle);
        }, 3);
    }
}
