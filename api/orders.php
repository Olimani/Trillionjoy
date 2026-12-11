<?php
/*
 * Trillion Joy: POST /api/orders.php  (the only public endpoint)
 * This file holds no logic and no secrets. The code lives outside public_html in ~/trillionjoy_app,
 * and the private settings in ~/trillionjoy_private/config.php. If either is missing, or ordering is
 * switched off, it answers 503 and the checkout falls back to WhatsApp / email.
 */
declare(strict_types=1);

$tjBoot = null;
foreach ([dirname(__DIR__, 2) . '/trillionjoy_app/bootstrap.php', dirname(__DIR__) . '/_app/bootstrap.php'] as $tjCandidate) {
    if (is_file($tjCandidate)) {
        $tjBoot = $tjCandidate;
        break;
    }
}
if ($tjBoot === null || PHP_VERSION_ID < 80100) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo '{"ok":false,"error":"orders_unavailable"}';
    exit;
}
require $tjBoot;

$tjConfig = TJ\Config::load(tj_default_config_path());
$tjLog = new TJ\Logger($tjConfig->logDir());
$tjEndpoint = new TJ\OrderEndpoint($tjConfig, $tjLog);
$tjEndpoint->handle(TJ\Request::fromGlobals())->emit();

// The order is already committed and the customer has their answer. Now try to send its two emails.
// Anything that goes wrong here is logged and retried by the cron job; it cannot affect the saved order.
if ($tjEndpoint->createdOrderId !== null) {
    ignore_user_abort(true);
    @set_time_limit(120);
    try {
        $tjPdo = TJ\Db::connect($tjConfig);
        (new TJ\Outbox($tjPdo, new TJ\PhpMailerTransport($tjConfig), new TJ\EmailComposer($tjConfig), $tjLog))
            ->processOrder($tjEndpoint->createdOrderId);
    } catch (Throwable $e) {
        $tjLog->error('post_order_email_failed', ['class' => get_class($e)]);
    }
}
