<?php

return [

    /*
     * Testing-only seam for isolated Wedding Reset acceptance testing.
     *
     * The operational Wedding Reset route and capability must never be
     * registered or exposed outside an explicitly flagged testing
     * environment. Both the flag and APP_ENV=testing are required;
     * local, staging and production runtime ignore the flag entirely.
     *
     * Cache warning: `config:cache`/`route:cache` bake in the values that
     * were current at cache-build time. Never build caches with
     * APP_ENV=testing or this flag set, or with a route table that already
     * contains weddings.reset.store; caches must be built (and verified) in
     * the target environment. Verify the route is absent post-deploy.
     * The testing seam also refuses all cached config/route runtimes at
     * request time; isolated acceptance must use uncached configuration.
     */
    'testing_only' => filter_var(env('WEDDING_RESET_TESTING_ONLY', false), FILTER_VALIDATE_BOOLEAN),

];
