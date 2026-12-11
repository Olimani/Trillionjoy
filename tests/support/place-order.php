<?php
// Test helper: handles one order request in its own PHP process (used by ConcurrencyTest).
// Usage: TJ_CONFIG_FILE=... php place-order.php PAYLOAD_FILE REMOTE_ADDR [SMALL_ALPHABET]
declare(strict_types=1);

require __DIR__ . '/../../server/bootstrap.php';

$config = TJ\Config::load(tj_default_config_path());
$refs = isset($argv[3]) ? new TJ\ReferenceGenerator(static fn (int $a, int $b): int => random_int(0, 3)) : null;
$ep = new TJ\OrderEndpoint($config, new TJ\Logger($config->logDir()), null, null, $refs);
$req = new TJ\Request('POST', ['origin' => 'https://trillionjoy.ng', 'content-type' => 'application/json'], (string) file_get_contents($argv[1]), $argv[2], true);
$r = $ep->handle($req);
echo json_encode(['status' => $r->status, 'reference' => $r->data['order']['reference'] ?? null, 'error' => $r->data['error'] ?? null]), "\n";
