<?php
/*
 * T'TO production settings. Copy this file's content to the SERVER (never commit the real one):
 *   /home/u786398934/domains/ttocoffeeandtea.constntdev.com/private/tto-coffee-and-tea-1/config.php
 * That folder is outside public_html, so the file can't be downloaded.
 * Fill in the database name, user and password from hPanel, and a SETUP_KEY for the first setup.
 * Remove the SETUP_KEY line once /team/setup has run (the page then returns 404).
 * SEARCH_INDEXING stays off: T'TO is a fictional café, so the live site stays out of search
 * (Owner decision, 19 Nov 2026).
 */
return [
    'APP_ENV' => 'production',
    'APP_URL' => 'https://ttocoffeeandtea.constntdev.com',
    'APP_TIMEZONE' => 'Asia/Manila',
    'SESSION_NAME' => 'tto_session',
    'SEARCH_INDEXING' => 'off',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => '',      // the production database you create in hPanel, e.g. u786398934_ttoprod
    'DB_USER' => '',      // its user, e.g. u786398934_ttoprod
    'DB_PASS' => '',      // the password you set in hPanel
    // Email for the owner's password reset link (change request, 19 Nov 2026). Hostinger mailbox:
    'MAIL_HOST' => 'smtp.hostinger.com',
    'MAIL_PORT' => '465',
    'MAIL_USER' => '',    // the mailbox address that sends the link
    'MAIL_PASS' => '',    // that mailbox's password
    'MAIL_FROM' => '',    // usually the same address as MAIL_USER
    'REFERRAL_KEY' => '', // a random key of at least 32 characters, needed before invitations can be turned on; keep the same one
    'SETUP_KEY' => '',    // a random key of at least 32 characters; delete this line after setup
];
