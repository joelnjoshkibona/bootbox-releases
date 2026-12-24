<?php

/** The words of the platform's emails to a user (their look is notifications::emails.layout). */
return [
    'footer' => 'Sent by :app. Please do not reply to this email.',
    'hello' => 'Hello :name,',

    'otp' => [
        'heading' => 'Your verification code',
        'intro' => [
            'login' => 'Use this code to finish signing in to :app.',
            'reset' => 'Use this code to reset your :app password.',
            'activation' => 'Use this code to activate your :app account.',
            'confirm' => 'Use this code to confirm this email address for your :app account.',
            'default' => 'Use this code to continue with :app.',
        ],
        'expires' => 'The code works once and expires in 5 minutes.',
        'ignore' => 'If you did not ask for it, you can ignore this email. Never share the code with anyone.',
        'preheader' => 'Your code is :code. It expires in 5 minutes.',
        'other' => 'Your :app verification code is :code. It works once and expires in 5 minutes. Never share it.',
    ],

    'activation' => [
        'heading' => 'Welcome to :app',
        'intro' => 'Your account has been created. Activate it and choose your password to get started.',
        'important' => 'Good to know',
        'expires' => 'This link works for 7 days.',
        'verify' => 'You will confirm it is you with a code before choosing a password.',
        'secure' => 'Keep your username and password to yourself.',
        'ignore' => 'If you did not expect this account, please contact support.',
    ],

    'reset' => [
        'heading' => 'Set a new password',
        'intro' => 'An administrator started a password reset for your account. Your account is switched off until you choose a new password.',
        'important' => 'Good to know',
        'expires' => 'This link works for 7 days.',
        'rules' => 'A new password needs at least :n characters, with capitals, small letters, numbers and symbols.',
        'ignore' => 'If you did not expect this, tell your administrator right away.',
        'by' => 'This was started by an administrator of :app.',
        'intro_not_me' => 'You told us a sign-in to your account was not you. Every device is signed out, and your account is switched off until you choose a new password.',
        'by_not_me' => 'You asked for this from a sign-in email from :app.',
    ],

    'changed' => [
        'heading' => 'Your sign-in details changed',
        'intro' => [
            'email' => 'The email address on your :app account was changed to :new.',
            'phone' => 'The phone number on your :app account was changed to :new.',
            'username' => 'The username on your :app account was changed to :new.',
        ],
        'by_you' => 'This was done from your own account.',
        'by_admin' => 'An administrator of :app made this change.',
        'not_you' => 'If you did not expect this, tell your administrator right away.',
        'sms' => ':app: the phone number on your account was changed to :new. If you did not expect this, tell your administrator.',
    ],

    'sign_in' => [
        'heading' => 'New sign-in to your account',
        'preheader' => 'Someone signed in to your :app account.',
        'intro' => 'Someone signed in to your :app account. If it was you, there is nothing to do.',
        'when' => 'When',
        'ip' => 'IP address',
        'place' => 'Where',
        'place_unknown' => 'Not known',
        'device' => 'Device',
        'trusted' => 'Trusted device',
        'trusted_yes' => 'Yes: it skipped the second step',
        'trusted_no' => 'No',
        'sign_out' => 'Sign this device out',
        'not_me' => 'It wasn\'t me',
        'not_me_help' => 'If it was not you: choose "It wasn\'t me". Every device is signed out and you set a new password.',
        'expires' => 'These links work for 7 days, once.',
    ],

    'report' => [
        'heading' => 'Your report is ready',
        'intro' => 'Your :type report has finished and is ready to download.',
        'how' => 'Sign in to :app and open the Reports page to download it.',
        'reference' => 'Report reference: :reference',
    ],
];
