<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Clock;
use TJ\Logger;
use TJ\Retention;
use TJ\SetupCheck;
use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;
use TJ\Tests\TestDb;

final class RetentionAndSetupTest extends IntegrationTestCase
{
    private function place(array $over = [], array $headers = []): int
    {
        $r = $this->post(self::payload($over), $headers, null, '203.0.113.' . random_int(1, 250), true, $ep);
        self::assertSame(201, $r->status, json_encode($r->data));
        return (int) $ep->createdOrderId;
    }

    private function retention(array $ret): Retention
    {
        $c = TestConfig::make(['retention' => $ret]);
        return new Retention($this->appPdo($c), $c, new Logger(TestDb::logDir()));
    }

    public function testNothingErasedOrDeletedUntilPolicyIsSet(): void
    {
        Clock::set(new \DateTimeImmutable('2020-01-01 10:00:00', new \DateTimeZone('UTC')));
        $id = $this->place();
        $this->db()->exec("UPDATE orders SET order_status = 'delivered' WHERE id = $id");
        Clock::set(null);
        $r = $this->retention([])->run();
        self::assertStringContainsString('not set', (string) $r['personal_data']);
        self::assertStringContainsString('not set', (string) $r['order_records']);
        $row = $this->db()->query("SELECT * FROM orders WHERE id = $id")->fetch();
        self::assertSame('ngozi@example.com', $row['customer_email']);
        self::assertNull($row['ip_hash'], 'the 30-day technical IP hash period still applies');
    }

    public function testPersonalDataErasedOnlyForFinishedOrdersPastThePeriod(): void
    {
        Clock::set(new \DateTimeImmutable('-25 months'));
        $old = $this->place();
        $oldOpen = $this->place(['customer' => ['email' => 'b@example.com', 'phone' => '08022222222']]);
        Clock::set(null);
        $recent = $this->place(['customer' => ['email' => 'c@example.com', 'phone' => '08033333333']]);
        $this->db()->exec("UPDATE orders SET order_status = 'delivered' WHERE id IN ($old, $recent)");

        $dry = $this->retention(['personal_data_months' => 24])->run(true);
        self::assertSame(1, $dry['orders_personal_data_erased']);
        self::assertSame('ngozi@example.com', $this->db()->query("SELECT customer_email FROM orders WHERE id = $old")->fetchColumn());

        $r = $this->retention(['personal_data_months' => 24])->run();
        self::assertSame(1, $r['orders_personal_data_erased']);
        self::assertSame(1, $r['open_orders_past_personal_data_period']);
        $row = $this->db()->query("SELECT * FROM orders WHERE id = $old")->fetch();
        self::assertSame(['[erased]', '', '', '[erased]', '[erased]'], [$row['customer_name'], $row['customer_email'], $row['customer_phone'], $row['delivery_address'], $row['delivery_city_lga']]);
        self::assertNotNull($row['personal_data_erased_at']);
        self::assertSame(40000000, (int) $row['items_subtotal_kobo'], 'financial record kept');
        self::assertSame(1, (int) $this->db()->query("SELECT COUNT(*) FROM order_items WHERE order_id = $old")->fetchColumn());
        self::assertSame('b@example.com', $this->db()->query("SELECT customer_email FROM orders WHERE id = $oldOpen")->fetchColumn());
        self::assertSame('c@example.com', $this->db()->query("SELECT customer_email FROM orders WHERE id = $recent")->fetchColumn());
    }

    public function testWholeRecordsDeletedAfterRecordPeriod(): void
    {
        Clock::set(new \DateTimeImmutable('-80 months'));
        $old = $this->place();
        Clock::set(null);
        $new = $this->place(['customer' => ['email' => 'c@example.com', 'phone' => '08033333333']]);
        $this->db()->exec("UPDATE orders SET possible_duplicate_of = $old WHERE id = $new");
        $r = $this->retention(['order_record_months' => 72, 'personal_data_months' => 24])->run();
        self::assertSame(1, $r['orders_deleted']);
        self::assertSame(1, $this->rows('orders'));
        self::assertSame(1, $this->rows('order_items'));
        self::assertSame(2, $this->rows('email_outbox'));
        self::assertNull($this->db()->query("SELECT possible_duplicate_of FROM orders WHERE id = $new")->fetchColumn());
    }

    public function testTestOrdersAndTechnicalData(): void
    {
        $this->place([], ['X-TJ-Staff-Token' => TestConfig::TOKEN]);
        $real = $this->place(['customer' => ['email' => 'c@example.com', 'phone' => '08033333333']]);
        self::assertSame(1, $this->retention([])->deleteTestOrders(true));
        self::assertSame(1, $this->retention([])->deleteTestOrders());
        self::assertSame(1, $this->rows('orders'));
        self::assertSame($real, (int) $this->db()->query('SELECT id FROM orders')->fetchColumn());
        $this->db()->exec("INSERT INTO rate_limits VALUES ('x', UTC_TIMESTAMP() - INTERVAL 3 DAY, 1)");
        self::assertSame(1, $this->retention([])->run()['rate_limit_rows_deleted']);
    }

    public function testSetupCheckOnAHealthySetup(): void
    {
        $dir = sys_get_temp_dir() . '/tj-private-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        $cfg = TestConfig::array(['log_dir' => $dir . '/logs', 'retention' => ['order_record_months' => 72, 'personal_data_months' => 24]]);
        file_put_contents($dir . '/config.php', '<?php return ' . var_export($cfg, true) . ';');
        chmod($dir . '/config.php', 0600);
        mkdir($dir . '/logs', 0700);
        file_put_contents($dir . '/logs/cron-heartbeat.json', json_encode(['time' => time(), 'php' => PHP_VERSION, 'php_version_id' => PHP_VERSION_ID]));

        $byCheck = [];
        foreach ((new SetupCheck($dir . '/config.php', true))->run() as $r) {
            $byCheck[$r['check']][] = $r['status'];
        }
        $php85 = PHP_VERSION_ID >= 80500;
        self::assertSame([$php85 ? 'ok' : 'fail'], $byCheck['PHP version']);
        self::assertSame(['ok'], $byCheck['Required PHP extensions']);
        self::assertSame(['ok'], $byCheck['PHPMailer']);
        self::assertSame(['ok'], $byCheck['Config permissions']);
        self::assertSame(['ok'], $byCheck['Config']);
        self::assertSame(['ok'], $byCheck['Database connection']);
        self::assertSame(['ok'], $byCheck['Database schema']);
        self::assertSame(['ok'], $byCheck['Database user privileges'], 'the test app user has SELECT/INSERT/UPDATE/DELETE only');
        self::assertSame(['ok'], $byCheck['Database write test']);
        self::assertSame(['ok'], $byCheck['Retention personal_data_months']);
        self::assertSame([$php85 ? 'ok' : 'fail'], $byCheck['Email cron job']);

        chmod($dir . '/config.php', 0644);
        $st = array_column((new SetupCheck($dir . '/config.php', true))->run(), 'status', 'check');
        self::assertSame('fail', $st['Config permissions']);
    }

    public function testSetupCheckFlagsExcessDatabasePrivileges(): void
    {
        $s = TestDb::settings();
        $dir = sys_get_temp_dir() . '/tj-private-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        $cfg = TestConfig::array(['log_dir' => $dir, 'db' => ['user' => $s['admin_user'], 'pass' => $s['admin_pass']]]);
        file_put_contents($dir . '/config.php', '<?php return ' . var_export($cfg, true) . ';');
        chmod($dir . '/config.php', 0600);
        $st = array_column((new SetupCheck($dir . '/config.php', true))->run(), 'status', 'check');
        self::assertSame('warn', $st['Database user privileges']);
        self::assertSame('warn', $st['Retention order_record_months']);
    }
}
