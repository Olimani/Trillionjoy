<?php
declare(strict_types=1);

namespace TJ\Tests\Integration;

use TJ\Tests\IntegrationTestCase;
use TJ\Tests\TestConfig;

/** Real parallel PHP processes against the real database. */
final class ConcurrencyTest extends IntegrationTestCase
{
    private string $configFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configFile = sys_get_temp_dir() . '/tj-conc-' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($this->configFile, '<?php return ' . var_export(TestConfig::array(['limits' => ['orders_per_ip_10min' => 1000, 'orders_per_ip_day' => 1000, 'requests_per_ip_10min' => 1000]]), true) . ';');
    }

    /** @param list<array{string,string,bool}> $jobs payload file, remote address, small alphabet @return list<array<string,mixed>> */
    private function runParallel(array $jobs): array
    {
        $procs = [];
        foreach ($jobs as [$file, $remote, $small]) {
            $cmd = [PHP_BINARY, __DIR__ . '/../../support/place-order.php', $file, $remote];
            if ($small) { $cmd[] = 'small'; }
            $env = getenv();
            $env['TJ_CONFIG_FILE'] = $this->configFile;
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
            $procs[] = [$p, $pipes];
        }
        $out = [];
        foreach ($procs as [$p, $pipes]) {
            $line = stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            proc_close($p);
            self::assertSame('', $err);
            $out[] = json_decode((string) $line, true, 4, JSON_THROW_ON_ERROR);
        }
        return $out;
    }

    public function testTwentySimultaneousCopiesOfOneOrderCreateExactlyOne(): void
    {
        $file = sys_get_temp_dir() . '/tj-p-' . bin2hex(random_bytes(4)) . '.json';
        file_put_contents($file, json_encode(self::payload()));
        $res = $this->runParallel(array_fill(0, 20, [$file, '203.0.113.10', false]));
        self::assertSame(1, $this->rows('orders'));
        self::assertSame(2, $this->rows('email_outbox'));
        $refs = array_unique(array_column($res, 'reference'));
        self::assertCount(1, $refs, json_encode($res));
        self::assertSame(1, count(array_filter($res, static fn ($r) => $r['status'] === 201)));
        self::assertSame(19, count(array_filter($res, static fn ($r) => $r['status'] === 200)));
    }

    public function testManySimultaneousOrdersGetUniqueReferencesEvenWithCollisions(): void
    {
        // Only 4^5 = 1024 possible references per day, so collisions happen and must be retried.
        $jobs = [];
        for ($i = 0; $i < 40; $i++) {
            $file = sys_get_temp_dir() . "/tj-p-$i-" . bin2hex(random_bytes(3)) . '.json';
            file_put_contents($file, json_encode(self::payload(['customer' => ['email' => "c$i@example.com", 'phone' => sprintf('0803%07d', $i)]])));
            $jobs[] = [$file, '198.51.100.' . ($i + 1), true];
        }
        $res = $this->runParallel($jobs);
        self::assertSame(array_fill(0, 40, 201), array_column($res, 'status'), json_encode($res));
        self::assertCount(40, array_unique(array_column($res, 'reference')));
        self::assertSame(40, $this->rows('orders'));
    }
}
