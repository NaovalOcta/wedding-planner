<?php

namespace App\Actions\Events;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\Wedding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ResolveEventListReturn
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(EventStatus::class)],
            'deleted' => ['sometimes', 'in:active,only'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }

    /** @return array<string, string|int> */
    public function handle(Request $request, Wedding $wedding, bool $deletedDetail = false): array
    {
        $default = $deletedDetail ? ['deleted' => 'only'] : [];
        $rules = self::rules();
        $seen = [];
        $prefix = $request->isMethod('GET') ? '' : 'return_';
        $values = [];
        $input = $request->query();

        foreach (explode('&', (string) $request->server->get('QUERY_STRING', '')) as $part) {
            $key = urldecode(explode('=', $part, 2)[0]);
            $normalized = str_replace(['.', ' '], '_', explode('[', $key, 2)[0]);
            if (! str_starts_with($normalized, $prefix)
                || ! array_key_exists(substr($normalized, strlen($prefix)), $rules)) {
                continue;
            }
            if ($key !== $normalized || isset($seen[$key])) {
                return $default;
            }
            $seen[$key] = true;
            $values[substr($key, strlen($prefix))] = $input[$key] ?? null;
        }

        $validator = validator($values, $rules);
        if ($validator->fails()) {
            return $default;
        }

        $filters = array_filter($validator->validated(), fn (mixed $value): bool => $value !== null);
        if (($filters['deleted'] ?? null) === 'only'
            && ! Gate::forUser($request->user())->allows('viewDeleted', [Event::class, $wedding])) {
            return $default;
        }

        return [...$default, ...$filters];
    }
}
