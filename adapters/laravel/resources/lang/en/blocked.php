<?php

// Waffle block page, written for everyday visitors. Override per app in lang/vendor/waffle/en/blocked.php.
// Never name a technical reason (attack class, rule, score): attackers read this page too.
return [
    'block' => [
        'title' => 'Sorry, we stopped this request',
        'lead' => 'This site\'s security system stopped your request to keep the site safe.',
        'chip' => 'Blocked',
        'state' => 'Stopped',
        'why' => 'This site is protected from attacks automatically. Something in your request, such as text in a form or an unusual web address, looked like an attack. This can sometimes happen with normal activity too.',
        'fix' => 'Go back to the previous page and try again. If it keeps happening, contact the site owner.',
    ],
    'ban' => [
        'title' => 'Your access is paused for now',
        'lead' => 'We noticed repeated unusual activity from your network, so access is paused for a while.',
        'chip' => 'Access paused',
        'state' => 'Paused',
        'why' => 'To protect the site, networks that keep sending suspicious requests are paused automatically. This can happen on shared networks, such as public Wi‑Fi or a VPN.',
        'fix' => 'Wait a while, then try again. Access comes back on its own. If you think this is a mistake, contact the site owner.',
    ],
    'rate' => [
        'title' => 'Please slow down a little',
        'lead' => 'You opened pages too often in a short time. Wait a moment, then try again.',
        'chip' => 'Too fast',
        'state' => 'Waiting',
        'why' => 'To keep the site fast for everyone, each visitor can only do a limited number of things in a short time.',
        'fix' => 'Wait until the countdown ends, then try again. There is nothing else you need to do.',
    ],
    'what' => 'What happened?',
    'todo' => 'What can I do?',
    'you' => 'You',
    'you_state' => 'Connected',
    'site' => 'Website',
    'site_state' => 'Safe',
    'incident' => 'Reference code',
    'time' => 'Time',
    'status' => 'Status',
    'ip' => 'Your IP address',
    'retry' => 'Try again',
    'back' => 'Go back',
    'home' => 'Home page',
    'copy' => 'Copy details',
    'copied' => 'Copied',
    'wait' => 'Try again in :seconds seconds',
    'ready' => 'You can try again now.',
    'help_incident' => 'Include this code when you contact the site owner.',
    'protected' => 'Protected by :brand',
];
