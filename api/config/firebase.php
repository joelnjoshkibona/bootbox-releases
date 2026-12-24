<?php

return [
    /*
     * Firebase service account credentials for phone push (FCM HTTP v1 API).
     * Download the JSON from Firebase Console → Project Settings → Service Accounts.
     */
    'credentials_file' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase/service-account.json')),
    'project_id' => env('FIREBASE_PROJECT_ID'),
];
