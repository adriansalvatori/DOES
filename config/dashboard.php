<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Role preview
    |--------------------------------------------------------------------------
    |
    | People who can open Today as any role (and as any person of that role), read-only, to see what everyone sees.
    | Comma-separated e-mails.
    |
    */
    'role_preview_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('DASHBOARD_PREVIEW_EMAILS', 'adriansalvatori@gmail.com'))))),
];
