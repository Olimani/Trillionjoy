<?php
/*
 * Trillion Joy order backend: private configuration TEMPLATE.
 *
 * Do NOT put real values in this file or anywhere in Git.
 * On the server, copy it to:   /home/<cpanel-user>/trillionjoy_private/config.php
 * fill in the real values there (cPanel > File Manager > Edit), then set its permissions to 600.
 * That folder is outside public_html, is never deployed and is never overwritten by the deploy.
 *
 * Every switch defaults to OFF. If this file is missing or invalid, online ordering stays OFF.
 */
return [
    // 'off'        = online ordering disabled; the checkout uses WhatsApp/email only.
    // 'staff_test' = only requests carrying staff_test_token are accepted; orders are marked as tests.
    // 'live'       = open to customers. Switch to live ONLY after the go-live checklist in DEPLOY.md passes.
    'orders_mode' => 'off',

    // cPanel > MySQL Databases. The user needs SELECT, INSERT, UPDATE, DELETE only.
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'CHANGE_ME_database_name',
        'user' => 'CHANGE_ME_database_user',
        'pass' => 'CHANGE_ME_database_password',
    ],

    // cPanel > Email Accounts > (mailbox) > Connect Devices shows these settings.
    'smtp' => [
        'host'    => 'mail.trillionjoy.ng',
        'port'    => 465,
        'secure'  => 'ssl',          // 'ssl' (port 465) or 'tls' (STARTTLS, port 587)
        'user'    => 'orders@trillionjoy.ng',
        'pass'    => 'CHANGE_ME_mailbox_password',
        'timeout' => 10,
    ],

    'mail' => [
        'from'      => 'orders@trillionjoy.ng',
        'from_name' => 'Trillion Joy',
        'reply_to'  => 'info@trillionjoy.ng',     // where customers' replies go
        'team_to'   => ['info@trillionjoy.ng'],   // who receives new-order notifications
        'message_id_domain' => 'trillionjoy.ng',
    ],

    'allowed_origins' => ['https://trillionjoy.ng', 'https://www.trillionjoy.ng'],
    'require_https'   => true,

    // Client IP handling. By default the connecting address (REMOTE_ADDR) is used and every
    // forwarded header (X-Forwarded-For, CF-Connecting-IP, ...) is IGNORED.
    // trillionjoy.ng is served directly by Go54 with no CDN or proxy in front, so leave both as they are.
    // Change them ONLY if a proxy in front of the site is later independently confirmed: then list that
    // proxy's published address ranges and name the ONE header it sets. Headers from any other address
    // are ignored.
    'trusted_proxies'  => [],      // keep empty unless a proxy is confirmed
    'client_ip_header' => null,    // e.g. 'X-Forwarded-For', only together with trusted_proxies

    // Random secrets. Generate each one with cPanel > Terminal:
    //   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
    'ip_hash_key'      => 'CHANGE_ME_64_hex_characters',
    'staff_test_token' => 'CHANGE_ME_64_hex_characters',

    // Online payment of the hamper amount with Paystack (see DEPLOY.md, "Online payment").
    // 'off' = no online payment. 'test' = Paystack TEST keys, staff test orders only. 'live' = real payments, real orders only.
    // Paste the secret key from Paystack > Settings > API Keys & Webhooks. Never put it in GitHub, chat or email.
    'payments' => [
        'mode'                => 'off',
        'paystack_secret_key' => '',
    ],

    // Logs (no customer personal data is written to them).
    'log_dir' => __DIR__ . '/logs',

    // Retention policy. Leave NULL until the business has decided the periods (see DEPLOY.md).
    // While a value is NULL the cleanup job does not delete or erase that data, and reports it.
    'retention' => [
        'order_record_months'  => null,  // whole order records (financial/tax), deleted after this many months
        'personal_data_months' => null,  // customer contact/address erased this many months after delivery/cancellation
        'ip_hash_days'         => 30,
        'rate_limit_hours'     => 48,
        'log_days'             => 30,
    ],
];
