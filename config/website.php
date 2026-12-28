<?php

/*
| The public website (kudosprintmedia.com). It sends its quote requests here as leads and shows the
| products marked for it. Without a URL nothing is announced to it; without a secret it can't get in.
*/
return [
    'url' => rtrim((string) env('WEBSITE_URL', ''), '/'),

    // The same value as DOES_SECRET on the website. Signs both directions.
    'secret' => (string) env('WEBSITE_SECRET', ''),

    // How old a signed request may be, in seconds.
    'tolerance' => 300,

    // What a file sent with a lead can be.
    'files' => [
        'max_bytes' => 25 * 1024 * 1024,
        'types' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'],
    ],

    // The Google Drive folder that holds a folder per lead with files.
    'drive_folder' => 'Website leads',
];
