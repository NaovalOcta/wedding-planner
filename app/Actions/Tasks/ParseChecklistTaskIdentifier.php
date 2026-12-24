<?php

namespace App\Actions\Tasks;

use Illuminate\Database\Eloquent\Model;

class ParseChecklistTaskIdentifier
{
    public function modelKey(Model $model): int
    {
        $id = $this->handle($model->getRawOriginal($model->getKeyName()));
        if ((string) $model->getKey() !== (string) $id) {
            throw new \InvalidArgumentException('The model identifier is not exact.');
        }

        return $id;
    }

    public function handle(mixed $value): int
    {
        if (! is_int($value) && ! is_string($value)) {
            throw new \InvalidArgumentException('The identifier must be an exact positive decimal integer.');
        }
        $id = (string) $value;
        $maximum = (string) PHP_INT_MAX;
        if (! preg_match('/^[1-9][0-9]*$/D', $id)
            || strlen($id) > strlen($maximum)
            || (strlen($id) === strlen($maximum) && strcmp($id, $maximum) > 0)) {
            throw new \InvalidArgumentException('The identifier is outside the supported integer range.');
        }

        return (int) $id;
    }
}
