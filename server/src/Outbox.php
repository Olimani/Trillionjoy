<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Sends the emails queued with each order, with retries.
 *
 * Guarantees:
 * - This class never changes or deletes anything in `orders` or `order_items`. It only updates
 *   `email_outbox` rows and adds `order_events` rows. Every error is caught and logged, so a failed
 *   email can never undo, change or hide a saved order.
 * - A row is "leased" before sending (status 'sending' + locked_until + lease_token), so two
 *   processes never send the same email at the same time.
 * - Each email keeps the Message-ID fixed when it was queued, so every retry is the same message.
 *
 * Not guaranteed (documented limitation): exactly-once delivery. If the mail server accepts a message
 * but PHP stops before recording success (crash, timeout, lost database connection), the lease expires
 * and the email is sent again with the same Message-ID. Such rows are marked outcome_unknown = 1 and an
 * 'email_outcome_unknown' event is recorded. Retrying is preferred to risking a lost notification.
 */
final class Outbox
{
    public const MAX_ATTEMPTS = 6;
    public const BACKOFF_SECONDS = [300, 900, 3600, 14400, 43200]; // after attempts 1..5
    public const LEASE_SECONDS = 300;

    public function __construct(
        private \PDO $pdo,
        private MailTransport $transport,
        private EmailComposer $composer,
        private Logger $log,
    ) {
    }

    /** Try to send the emails of one order now (called right after the order is saved). Never throws. */
    public function processOrder(int $orderId): void
    {
        try {
            $st = $this->pdo->prepare('SELECT id FROM email_outbox WHERE order_id = ? ORDER BY id');
            $st->execute([$orderId]);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $this->processRow((int) $id);
            }
        } catch (\Throwable $e) {
            $this->log->error('outbox_process_order_failed', ['order_id' => $orderId, 'class' => get_class($e), 'message' => $e->getMessage()]);
        }
    }

    /**
     * Send everything that is due (cron). Never throws.
     * @return array{sent:int, retry:int, failed:int, skipped:int}
     */
    public function processDue(int $limit = 20): array
    {
        $counts = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'skipped' => 0];
        try {
            $now = Db::now();
            // A lease that expired on the final attempt cannot be retried: give up and flag it.
            $this->pdo->prepare("UPDATE email_outbox SET outcome_unknown = 1, status = 'failed', locked_until = NULL, lease_token = NULL,
                    last_error = 'final attempt did not finish (outcome unknown)'
                WHERE status = 'sending' AND locked_until < ? AND attempts >= ?")->execute([$now, self::MAX_ATTEMPTS]);

            $st = $this->pdo->prepare("SELECT id FROM email_outbox
                WHERE ((status = 'pending' AND next_attempt_at <= ?) OR (status = 'sending' AND locked_until < ?)) AND attempts < ?
                ORDER BY next_attempt_at, id LIMIT " . max(1, min(100, $limit)));
            $st->execute([$now, $now, self::MAX_ATTEMPTS]);
            foreach ($st->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $counts[$this->processRow((int) $id)]++;
            }
        } catch (\Throwable $e) {
            $this->log->error('outbox_process_due_failed', ['class' => get_class($e), 'message' => $e->getMessage()]);
        }
        return $counts;
    }

    /** @return 'sent'|'retry'|'failed'|'skipped' */
    private function processRow(int $id): string
    {
        $lease = bin2hex(random_bytes(16));
        try {
            $now = Clock::now();
            $nowS = $now->format('Y-m-d H:i:s.v');
            // outcome_unknown is assigned first: it must see the OLD status (a previous lease that expired).
            $claim = $this->pdo->prepare("UPDATE email_outbox
                SET outcome_unknown = IF(status = 'sending', 1, outcome_unknown),
                    status = 'sending', attempts = attempts + 1, locked_until = ?, lease_token = ?
                WHERE id = ? AND attempts < ? AND ((status = 'pending' AND next_attempt_at <= ?) OR (status = 'sending' AND locked_until < ?))");
            $claim->execute([$now->modify('+' . self::LEASE_SECONDS . ' seconds')->format('Y-m-d H:i:s.v'), $lease, $id, self::MAX_ATTEMPTS, $nowS, $nowS]);
            if ($claim->rowCount() !== 1) {
                return 'skipped'; // already sent, not due, or another process holds it
            }
            $row = $this->pdo->prepare('SELECT * FROM email_outbox WHERE id = ?');
            $row->execute([$id]);
            $box = $row->fetch();
        } catch (\Throwable $e) {
            $this->log->error('outbox_claim_failed', ['outbox_id' => $id, 'class' => get_class($e), 'message' => $e->getMessage()]);
            return 'skipped';
        }

        $orderId = (int) $box['order_id'];
        if ((int) $box['outcome_unknown'] === 1 && (int) $box['attempts'] > 1) {
            $this->event($orderId, 'email_outcome_unknown', $box['kind'] . ': previous attempt did not finish; retrying (a duplicate email is possible)');
        }

        try {
            $o = $this->pdo->prepare('SELECT * FROM orders WHERE id = ?');
            $o->execute([$orderId]);
            $order = $o->fetch();
            if ($order === false) {
                throw new \RuntimeException('order not found');
            }
            if ($order['personal_data_erased_at'] !== null) {
                return $this->finishFailed($id, $lease, $orderId, (string) $box['kind'], 'personal data erased before the email was sent', permanent: true);
            }
            $it = $this->pdo->prepare('SELECT product_id, product_name, unit_price_kobo, quantity, line_total_kobo FROM order_items WHERE order_id = ? ORDER BY id');
            $it->execute([$orderId]);
            $dupRef = null;
            if ($order['possible_duplicate_of'] !== null) {
                $d = $this->pdo->prepare('SELECT reference FROM orders WHERE id = ?');
                $d->execute([(int) $order['possible_duplicate_of']]);
                $dupRef = ($r = $d->fetchColumn()) === false ? null : (string) $r;
            }
            $message = $this->composer->compose((string) $box['kind'], $order, $it->fetchAll(), (string) $box['message_id'], $dupRef);
        } catch (\Throwable $e) {
            return $this->finishFailed($id, $lease, $orderId, (string) $box['kind'], get_class($e) . ': ' . $e->getMessage());
        }

        try {
            $this->transport->send($message);
        } catch (\Throwable $e) {
            return $this->finishFailed($id, $lease, $orderId, (string) $box['kind'], get_class($e) . ': ' . $e->getMessage());
        }

        // The mail server has accepted the message. If recording that fails, the lease will expire and
        // the email may be sent again (see the class comment).
        try {
            $this->pdo->prepare("UPDATE email_outbox SET status = 'sent', sent_at = ?, locked_until = NULL, lease_token = NULL, last_error = NULL WHERE id = ? AND lease_token = ?")
                ->execute([Db::now(), $id, $lease]);
            $this->event($orderId, 'email_sent', (string) $box['kind']);
            $this->log->info('email_sent', ['reference' => $order['reference'], 'kind' => $box['kind'], 'attempt' => (int) $box['attempts']]);
        } catch (\Throwable $e) {
            $this->log->error('email_sent_but_not_recorded', ['reference' => $order['reference'], 'kind' => $box['kind'], 'class' => get_class($e)]);
        }
        return 'sent';
    }

    /** @return 'retry'|'failed' */
    private function finishFailed(int $id, string $lease, int $orderId, string $kind, string $error, bool $permanent = false): string
    {
        $error = mb_substr(Logger::scrub($error), 0, 250);
        try {
            $st = $this->pdo->prepare('SELECT attempts FROM email_outbox WHERE id = ?');
            $st->execute([$id]);
            $attempts = (int) $st->fetchColumn();
            if ($permanent || $attempts >= self::MAX_ATTEMPTS) {
                $this->pdo->prepare("UPDATE email_outbox SET status = 'failed', locked_until = NULL, lease_token = NULL, last_error = ? WHERE id = ? AND lease_token = ?")
                    ->execute([$error, $id, $lease]);
                $this->event($orderId, 'email_failed', $kind . ': gave up after ' . $attempts . ' attempt(s)');
                $this->log->error('email_failed_permanently', ['order_id' => $orderId, 'kind' => $kind, 'attempts' => $attempts, 'error' => $error]);
                return 'failed';
            }
            $delay = self::BACKOFF_SECONDS[min($attempts, count(self::BACKOFF_SECONDS)) - 1];
            $this->pdo->prepare("UPDATE email_outbox SET status = 'pending', next_attempt_at = ?, locked_until = NULL, lease_token = NULL, last_error = ? WHERE id = ? AND lease_token = ?")
                ->execute([Clock::now()->modify("+$delay seconds")->format('Y-m-d H:i:s.v'), $error, $id, $lease]);
            $this->event($orderId, 'email_retry_scheduled', $kind . ': attempt ' . $attempts . ' failed');
            $this->log->warning('email_attempt_failed', ['order_id' => $orderId, 'kind' => $kind, 'attempt' => $attempts, 'retry_in_s' => $delay, 'error' => $error]);
        } catch (\Throwable $e) {
            $this->log->error('outbox_update_failed', ['order_id' => $orderId, 'kind' => $kind, 'class' => get_class($e)]);
        }
        return 'retry';
    }

    private function event(int $orderId, string $type, string $detail): void
    {
        try {
            $this->pdo->prepare("INSERT INTO order_events (order_id, event_type, detail, actor, created_at) VALUES (?, ?, ?, 'mailer', ?)")
                ->execute([$orderId, $type, mb_substr($detail, 0, 255), Db::now()]);
        } catch (\Throwable $e) {
            $this->log->error('event_insert_failed', ['order_id' => $orderId, 'type' => $type]);
        }
    }
}
