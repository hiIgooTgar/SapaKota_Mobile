<?php

return [
    'project_id' => trim((string) env('FIREBASE_PROJECT_ID', '')),
    'database_url' => rtrim(trim((string) env('FIREBASE_DATABASE_URL', '')), '/'),
    'credentials_path' => trim((string) env(
        'FIREBASE_CREDENTIALS_PATH',
        'storage/app/firebase/firebase-credentials.json'
    )),
    'web_api_key' => trim((string) env('FIREBASE_WEB_API_KEY', '')),
    'require_id_token' => filter_var(
        env('FIREBASE_REQUIRE_ID_TOKEN', false),
        FILTER_VALIDATE_BOOL
    ),
    'http_timeout' => (int) env('FIREBASE_HTTP_TIMEOUT', 10),
    'token_cache_ttl' => (int) env('FIREBASE_TOKEN_CACHE_TTL', 3300),
];
