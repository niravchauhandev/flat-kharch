<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS) Configuration
|--------------------------------------------------------------------------
|
| Configures CORS so the standalone Vue.js frontend (e.g. deployed on
| Vercel or Cloudflare Pages) can safely call Laravel API routes on
| Wasmer.io without browser CORS errors.
|
| Set CORS_ALLOWED_ORIGINS in your Wasmer environment variables as a
| comma-separated list (e.g. "https://your-app.vercel.app,http://localhost:5173").
| Leave unset (or "*") to allow any origin with Bearer token auth.
|
*/

$allowedOrigins = array_values(array_filter(array_map(
    static fn(string $origin): string => rtrim(trim($origin), '/'),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', '*'))
)));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins !== [] ? $allowedOrigins : ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // False because the Vue SPA authenticates with Bearer tokens (localStorage),
    // not cross-site session cookies. This also keeps wildcard origins valid.
    'supports_credentials' => false,

];
