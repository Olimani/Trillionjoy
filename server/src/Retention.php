<?php
declare(strict_types=1);

namespace TJ;

defined('TJ_APP') || exit;

/**
 * Applies the retention policy from the private config. Periods the business has not decided yet
 * (NULL) are left alone and reported; nothing about orders is deleted or erased until they are set.
 */
final class Retention
{
    public const ERASED = '[erased]';

    public function __construct(private \PDO $pdo, private Config $config, private Logger $log)
    {
    }

    /** @return array<string,int|string> what was done */
    public function run(bool $dryRun = false): array
    {
        $r = [];
        $now = Clock::now();
        $ret = (array) $this->config->get('retention');

        // Technical data with fixed, short periods.
        $cut = $now->modify('-' . (int) $ret['rate_limit_hours'] . ' hours')->format('Y-m-d H:i:s');
        $r['rate_limit_rows_deleted'] = $this->exec('DELETE FROM rate_limits WHERE window_start < ?', [$cut], $dryRun, 'SELECT COUNT(*) FROM rate_limits WHERE window_start < ?');

        $cut = $now->modify('-' . (int) $ret['ip_hash_days'] . ' days')->format('Y-m-d H:i:s.v');
        $r['ip_hashes_cleared'] = $this->exec('UPDATE orders SET ip_hash = NULL WHERE ip_hash IS NOT NULL AND created_at < ?', [$cut], $dryRun, 'SELECT COUNT(*) FROM orders WHERE ip_hash IS NOT NULL AND created_at < ?');

        $r['log_files_deleted'] = $this->cleanLogs((int) $ret['log_days'], $dryRun);

        // Staff test orders: removed 30 days after they were placed (or at once with --delete-test-orders).
        $r['test_orders_deleted'] = $this->deleteOrders('is_test = 1 AND created_at < ?', [$now->modify('-30 days')->format('Y-m-d H:i:s.v')], $dryRun);

        // Personal data: erased N months after the order date, once the order is delivered or cancelled.
        $months = $ret['personal_data_months'];
        if ($months === null) {
            $r['personal_data'] = 'retention.personal_data_months not set: nothing erased';
        } else {
            $cut = $now->modify('-' . (int) $months . ' months')->format('Y-m-d H:i:s.v');
            $r['orders_personal_data_erased'] = $this->exec(
                "UPDATE orders SET customer_name = ?, customer_email = '', customer_phone = '', delivery_address = ?, delivery_city_lga = ?,
                    delivery_instructions = NULL, ip_hash = NULL, personal_data_erased_at = ?, updated_at = ?
                 WHERE personal_data_erased_at IS NULL AND order_status IN ('delivered','cancelled') AND created_at < ?",
                [self::ERASED, self::ERASED, self::ERASED, Db::now(), Db::now(), $cut], $dryRun,
                "SELECT COUNT(*) FROM orders WHERE personal_data_erased_at IS NULL AND order_status IN ('delivered','cancelled') AND created_at < ?", [$cut]
            );
            $st = $this->pdo->prepare("SELECT COUNT(*) FROM orders WHERE personal_data_erased_at IS NULL AND order_status NOT IN ('delivered','cancelled') AND created_at < ?");
            $st->execute([$cut]);
            $r['open_orders_past_personal_data_period'] = (int) $st->fetchColumn();
        }

        // Whole order records (financial/tax): deleted N months after the order date.
        $months = $ret['order_record_months'];
        if ($months === null) {
            $r['order_records'] = 'retention.order_record_months not set: nothing deleted';
        } else {
            $r['orders_deleted'] = $this->deleteOrders('created_at < ?', [$now->modify('-' . (int) $months . ' months')->format('Y-m-d H:i:s.v')], $dryRun);
        }

        $this->log->info('retention_run', ['dry_run' => $dryRun] + array_map(static fn ($v) => is_int($v) ? $v : (string) $v, $r));
        return $r;
    }

    /** Deletes every staff test order now (after the go-live checks). */
    public function deleteTestOrders(bool $dryRun = false): int
    {
        return $this->deleteOrders('is_test = 1', [], $dryRun);
    }

    /** @param list<mixed> $args */
    private function exec(string $sql, array $args, bool $dryRun, string $countSql, ?array $countArgs = null): int
    {
        if ($dryRun) {
            $st = $this->pdo->prepare($countSql);
            $st->execute($countArgs ?? $args);
            return (int) $st->fetchColumn();
        }
        $st = $this->pdo->prepare($sql);
        $st->execute($args);
        return $st->rowCount();
    }

    /** @param list<mixed> $args */
    private function deleteOrders(string $where, array $args, bool $dryRun): int
    {
        $total = 0;
        do {
            $st = $this->pdo->prepare("SELECT id FROM orders WHERE $where ORDER BY id LIMIT 200");
            $st->execute($args);
            $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
            if ($ids === [] || $dryRun) {
                return $total + count($ids);
            }
            $in = implode(',', array_fill(0, count($ids), '?'));
            $this->pdo->beginTransaction();
            try {
                foreach (['order_events', 'email_outbox', 'order_items', 'payments'] as $t) {
                    $this->pdo->prepare("DELETE FROM $t WHERE order_id IN ($in)")->execute($ids);
                }
                $this->pdo->prepare("UPDATE orders SET possible_duplicate_of = NULL WHERE possible_duplicate_of IN ($in)")->execute($ids);
                $this->pdo->prepare("DELETE FROM orders WHERE id IN ($in)")->execute($ids);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
            $total += count($ids);
        } while (count($ids) === 200);
        return $total;
    }

    private function cleanLogs(int $days, bool $dryRun): int
    {
        $dir = $this->config->logDir();
        if ($dir === null || !is_dir($dir)) {
            return 0;
        }
        $cut = Clock::now()->modify("-$days days")->format('Y-m-d');
        $n = 0;
        foreach (glob($dir . '/app-*.log') ?: [] as $f) {
            if (preg_match('/app-(\d{4}-\d{2}-\d{2})\.log$/', $f, $m) && $m[1] < $cut) {
                $n++;
                if (!$dryRun) { @unlink($f); }
            }
        }
        return $n;
    }
}
