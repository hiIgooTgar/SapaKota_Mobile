<?php

return [
    'project_id' => env('FIREBASE_PROJECT_ID'),
    'database_url' => rtrim((string) env('FIREBASE_DATABASE_URL'), '/'),
    'credentials_path' => env('FIREBASE_CREDENTIALS_PATH', 'storage/app/firebase/firebase-credentials.json'),
    'web_api_key' => env('FIREBASE_WEB_API_KEY'),
    'require_id_token' => filter_var(env('FIREBASE_REQUIRE_ID_TOKEN', false), FILTER_VALIDATE_BOOL),
];
