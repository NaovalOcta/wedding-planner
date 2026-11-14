import type { RouteQueryOptions } from '@/wayfinder';

type StringRouteIds<Params> = {
    [Key in keyof Params]: number extends Params[Key]
        ? Extract<Params[Key], string | number> | string
        : Params[Key];
};

export function withStringRouteIds<Params, Result>(
    route: (params: Params, options?: RouteQueryOptions) => Result,
) {
    return (params: StringRouteIds<Extract<Params, { wedding: unknown }>>, options?: RouteQueryOptions): Result => {
        // Wayfinder 0.1.21 infers number from BIGINT but serializes these
        // scalar route parameters with toString(). Keep IDs exact at runtime.
        return route(params as typeof params & Params, options);
    };
}
