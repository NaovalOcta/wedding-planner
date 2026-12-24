<?php

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Models\Wedding;

test('supported identifiers retain their exact integer value', function (int|string $value, int $expected) {
    expect((new ParseChecklistTaskIdentifier)->handle($value))->toBe($expected);
})->with([[1, 1], ['9007199254740993', 9007199254740993], [(string) PHP_INT_MAX, PHP_INT_MAX]]);

test('unsupported identifiers are rejected before conversion', function (mixed $value) {
    expect(fn () => (new ParseChecklistTaskIdentifier)->handle($value))->toThrow(InvalidArgumentException::class);
})->with([['0'], ['01'], ['-1'], ['1.0'], ['1e3'], ['9223372036854775808'], ['18446744073709551615'], [1.0], [null], [true], [[]]]);

test('raw model identifiers are checked before integer attributes are accessed', function () {
    $model = new Wedding;
    $model->setRawAttributes(['id' => '9007199254740993'], true);
    expect((new ParseChecklistTaskIdentifier)->modelKey($model))->toBe(9007199254740993);
    $model->setRawAttributes(['id' => '9223372036854775808'], true);
    expect(fn () => (new ParseChecklistTaskIdentifier)->modelKey($model))->toThrow(InvalidArgumentException::class);
});
