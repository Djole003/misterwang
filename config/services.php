<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    /*
    | Firebase Cloud Messaging – push obaveštenja adminima o novoj porudžbini.
    | Privatni ključ servisnog naloga je fajl van Git-a (podrazumevano storage/app/firebase-admin.json).
    | VAPID ključ je JAVNI ključ iz Firebase konzole (Project settings → Cloud Messaging → Web Push certificates).
    | "web" je javna konfiguracija Firebase web aplikacije (ista kao u public/firebase-messaging-sw.js).
    */
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'mister-wang-7a3ba'),
        'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase-admin.json')),
        'vapid_key' => env('FIREBASE_VAPID_KEY'),
        'web' => [
            'apiKey' => 'AIzaSyC4Gciq0uhrD9GyGVzcCbs-yI7I-mJcnJc',
            'authDomain' => 'mister-wang-7a3ba.firebaseapp.com',
            'projectId' => env('FIREBASE_PROJECT_ID', 'mister-wang-7a3ba'),
            'storageBucket' => 'mister-wang-7a3ba.firebasestorage.app',
            'messagingSenderId' => '552659844430',
            'appId' => '1:552659844430:web:eaa3579224b0effc70f21f',
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
