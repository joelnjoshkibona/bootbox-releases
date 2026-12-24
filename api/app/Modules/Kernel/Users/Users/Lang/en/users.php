<?php

/** What a Users import tells a row that cannot go in, and why a reset link cannot be sent. */
return [
    'importMainRole' => 'main role',
    'importLocation' => '@.lower:terms.location',
    'importContact' => 'An email or a phone is needed to sign in.',
    'importPhone' => 'The phone ":phone" is not a phone number.',
    'importPhoneTaken' => 'The phone ":phone" belongs to another user.',
    'resetLink' => [
        'self' => 'Change your own password in your account, under Password.',
        'left' => "They are no longer a user of this @.lower:{'terms.organization'}.",
        'above' => ":name's main role, :role, is above yours.",
        'notJoined' => ':name has not joined yet. Resend the invitation instead.',
        'noEmail' => ':name has no email to send the link to.',
        'sent' => 'A link to set a new password was sent to :email.',
    ],
];
