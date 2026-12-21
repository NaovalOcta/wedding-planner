<?php

namespace App\Actions\WeddingVendors;

use App\Actions\Tasks\ParseChecklistTaskIdentifier;
use App\Concerns\WeddingVendorQueryRules;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;

class ResolveWeddingVendorIndexContext
{
    use WeddingVendorQueryRules;

    private const KEYS = [
        'q',
        'budget_category_id',
        'booking_status',
        'priority',
        'sort',
        'direction',
        'page',
        'per_page',
        'budget_q',
        'budget_page',
        'budget_per_page',
        'budget_match_category_id',
    ];

    public function __construct(private ListWeddingVendors $list) {}

    public function categoryReturn(Request $request, Wedding $wedding): ?RedirectResponse
    {
        if ($request->header('X-Category-Origin') !== 'vendor' || ! $request->user()?->can('view', $wedding)) {
            return null;
        }

        return $this->destination($request->user(), $wedding, $this->filters($request, $wedding));
    }

    /** @return array<string, mixed> */
    public function filters(Request $request, Wedding $wedding): array
    {
        $header = $request->header('X-WV-Index-Query', '');
        if (! is_string($header) || strlen($header) > 8192) {
            return $this->vendorQueryDefaults([]);
        }
        $input = [];
        foreach (explode('&', $header) as $pair) {
            if ($pair === '') {
                continue;
            }
            if (preg_match('/%(?![0-9a-fA-F]{2})/', $pair)) {
                return $this->vendorQueryDefaults([]);
            }
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = urldecode($key);
            if (! in_array($key, self::KEYS, true) || array_key_exists($key, $input)) {
                return $this->vendorQueryDefaults([]);
            }
            $input[$key] = urldecode($value);
        }

        return $this->validatedSubset($input, $wedding);
    }

    /** @param array<string, mixed> $filters */
    public function destination(User $user, Wedding $wedding, array $filters, bool $created = false): RedirectResponse
    {
        $filters = $this->validatedSubset($filters, $wedding);
        $filters['page'] = $created ? 1 : min((int) $filters['page'], max(1, $this->list->handle($user, $wedding, $filters)->lastPage()));
        $defaults = $this->vendorQueryDefaults([]);
        $query = [];
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $filters) && (! array_key_exists($key, $defaults) || (string) $filters[$key] !== (string) $defaults[$key])) {
                $query[$key] = $filters[$key];
            }
        }

        return to_route('weddings.vendors.index', ['wedding' => $wedding, ...$query]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validatedSubset(array $input, Wedding $wedding): array
    {
        $input = $this->normalizeVendorQuery(Arr::only($input, self::KEYS));
        if (isset($input['budget_category_id'])) {
            try {
                $input['budget_category_id'] = (string) (new ParseChecklistTaskIdentifier)->handle($input['budget_category_id']);
            } catch (\InvalidArgumentException) {
                unset($input['budget_category_id']);
            }
        }
        if (isset($input['budget_match_category_id'])) {
            try {
                $input['budget_match_category_id'] = (string) (new ParseChecklistTaskIdentifier)->handle($input['budget_match_category_id']);
            } catch (\InvalidArgumentException) {
                unset($input['budget_match_category_id']);
            }
        }
        $validator = Validator::make($input, $this->vendorQueryRules($wedding, $input));
        $validator->passes();
        $input = Arr::except($input, array_keys($validator->errors()->messages()));

        return $this->vendorQueryDefaults($input);
    }
}
