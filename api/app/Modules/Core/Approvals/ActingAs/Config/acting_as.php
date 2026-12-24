<?php

/*
 * acting as. Off unless the product turns it on. While on, an accepted delegation that covers every request
 * type, is inside its dates, whose source still holds and that was opened to act gives the delegate the delegator's
 * permissions and locations on top of their own; never these, and never chained.
 */
return [
    'enabled' => (bool) env('ACTING_AS', false),

    // Never passed on (Module.action, or Module.* for the whole module); platform-only names never pass either.
    'never_passed' => [
        'Users.impersonate',
        'ApprovalDelegations.*',
        'Roles.*',
        'Permissions.*',
        'ApiKeys.*',
        'Organizations.*',
        'Settings.*',
    ],
];
