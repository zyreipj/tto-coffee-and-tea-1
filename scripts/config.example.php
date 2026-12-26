<?php
/*
 * T'TO staging settings. Copy this file's content to the SERVER (never commit the real one):
 *   /home/u786398934/domains/dev.constntdev.com/private/tto-coffee-and-tea-1/config.php
 * That folder is outside public_html, so the file can't be downloaded. Fill in the two blanks.
 * Remove the SETUP_KEY line once /team/setup has run (the page then returns 404).
 */
return [
    'APP_ENV' => 'staging',
    'APP_URL' => 'https://tto-coffee-and-tea-1.dev.constntdev.com',
    'APP_TIMEZONE' => 'Asia/Manila',
    'SESSION_NAME' => 'tto_session',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 'u786398934_ttostg',
    'DB_USER' => 'u786398934_ttostg',
    'DB_PASS' => '',      // the password you set when you created the staging database in hPanel
    // Email for the owner's password reset link (change request, 19 Nov 2026). Hostinger mailbox:
    'MAIL_HOST' => 'smtp.hostinger.com',
    'MAIL_PORT' => '465',
    'MAIL_USER' => '',    // the mailbox address that sends the link
    'MAIL_PASS' => '',    // that mailbox's password
    'MAIL_FROM' => '',    // usually the same address as MAIL_USER
    'REFERRAL_KEY' => '', // a random key of at least 32 characters, needed before invitations can be turned on; keep the same one
    'SETUP_KEY' => '',    // a random key of at least 32 characters (see docs/DEPLOYMENT.md); delete this line after setup
];
