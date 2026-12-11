<?php
/*
 * Trillion Joy: POST /api/paystack-webhook.php  (called by Paystack's servers, signed with the secret key)
 * No logic and no secrets here; see api/orders.php. Nothing changes unless the signature is valid AND the payment is confirmed with Paystack.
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
    echo '{"ok":false,"error":"payments_unavailable"}';
    exit;
}
require $tjBoot;

$tjConfig = TJ\Config::load(tj_default_config_path());
$tjLog = new TJ\Logger($tjConfig->logDir());
$tjEndpoint = new TJ\PaymentEndpoint($tjConfig, $tjLog);
$tjEndpoint->handleWebhook(TJ\Request::fromGlobals(TJ\PaymentEndpoint::WEBHOOK_MAX_BODY))->emit();

// A payment was just confirmed: send the receipt and the team notice now (the cron job retries failures).
if ($tjEndpoint->paidOrderId !== null) {
    ignore_user_abort(true);
    @set_time_limit(120);
    try {
        (new TJ\Outbox(TJ\Db::connect($tjConfig), new TJ\PhpMailerTransport($tjConfig), new TJ\EmailComposer($tjConfig), $tjLog))
            ->processOrder($tjEndpoint->paidOrderId);
    } catch (Throwable $e) {
        $tjLog->error('post_payment_email_failed', ['class' => get_class($e)]);
    }
}
