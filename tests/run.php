<?php
/**
 * Tests for the runtime directories (Tools\VarDir). No dependencies:
 *
 *   php tests/run.php
 */
require __DIR__ . '/../Classes/Tools/Helper.php';
require __DIR__ . '/../Classes/Tools/VarDir.php';

use Vinou\ApiConnector\Tools\VarDir;

$failed = 0;
function check($label, $condition) {
    global $failed;
    echo ($condition ? '  ok    ' : '  FAIL  ') . $label . "\n";
    if (!$condition)
        $failed++;
}

function project($withVendor = true) {
    $root = sys_get_temp_dir() . '/vardir-' . bin2hex(random_bytes(4));
    mkdir($root . '/web', 0755, true);
    if ($withVendor)
        mkdir($root . '/vendor');
    return $root;
}

/** Runs $test in a fresh PHP process, because the document root is cached per process. */
function isolated($root, $code, $define = '') {
    $script = '<?php require ' . var_export(__DIR__ . '/../Classes/Tools/Helper.php', true) . ';'
        . 'require ' . var_export(__DIR__ . '/../Classes/Tools/VarDir.php', true) . ';'
        . 'use Vinou\ApiConnector\Tools\VarDir;'
        . $define
        . 'define("VINOU_ROOT", ' . var_export($root . '/web', true) . ');'
        . $code;
    $file = tempnam(sys_get_temp_dir(), 'vardir');
    file_put_contents($file, $script);
    $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file));
    unlink($file);
    return json_decode((string)$output, true);
}

echo "Standard layout\n";
$root = project();
$result = isolated($root, 'echo json_encode([VarDir::path("logs", "logs"), VarDir::location("logs"), VarDir::base()]);');
check('logs live in <project>/var/logs', $result[0] === $root . '/var/logs/');
check('location is var', $result[1] === 'var');
check('var/ and var/logs are protected', is_file($root . '/var/.htaccess') && is_file($root . '/var/logs/.htaccess'));
check('directory is not world-writable', (fileperms($root . '/var/logs') & 0002) === 0);

echo "Nested layout (parent is not the project)\n";
$root = project(false);
$result = isolated($root, 'echo json_encode([VarDir::path("logs", "logs"), VarDir::location("logs"), VarDir::base()]);');
check('no var/ above the document root', $result[2] === null && !is_dir($root . '/var'));
check('falls back to <docroot>/logs', $result[0] === $root . '/web/logs/' && $result[1] === 'docroot');
check('fallback is protected', is_file($root . '/web/logs/.htaccess'));

echo "var/ not writable\n";
$root = project();
mkdir($root . '/var', 0555);
$result = isolated($root, 'echo json_encode([VarDir::path("orders", "Orders"), VarDir::location("orders")]);');
// root ignores directory permissions, the fallback cannot be observed then
if (function_exists('posix_geteuid') && posix_geteuid() === 0)
    echo "  skip  running as root\n";
else
    check('falls back to <docroot>/Orders', $result[0] === $root . '/web/Orders/' && $result[1] === 'docroot');
chmod($root . '/var', 0755);

echo "VINOU_VAR_DIR\n";
$root = project(false);
$custom = $root . '/custom';
$result = isolated($root, 'echo json_encode([VarDir::path("logs", "logs"), VarDir::location("logs")]);', 'define("VINOU_VAR_DIR", ' . var_export($custom, true) . ');');
check('absolute constant is used', $result[0] === $custom . '/logs/' && $result[1] === 'var');

echo "Migration\n";
$root = project();
mkdir($root . '/web/Orders/2026/12/01', 0755, true);
file_put_contents($root . '/web/Orders/.htaccess', 'Deny from all');
file_put_contents($root . '/web/Orders/2026/12/01/09-00-a.json', '{}');
mkdir($root . '/web/tmp');
file_put_contents($root . '/web/tmp/sess_abc123', 'x');
file_put_contents($root . '/web/tmp/other.txt', 'x');
$result = isolated($root, 'VarDir::path("orders", "Orders"); VarDir::path("sessions", "tmp");'
    . 'echo json_encode([VarDir::migrate(VarDir::legacyPath("Orders"), "orders"), VarDir::migrate(VarDir::legacyPath("tmp"), "sessions", "/^sess_[A-Za-z0-9,-]+$/")]);');
check('order file moved with its folders', $result[0] === 1 && is_file($root . '/var/orders/2026/12/01/09-00-a.json'));
check('emptied legacy directory removed', !is_dir($root . '/web/Orders'));
check('only session files moved', $result[1] === 1 && is_file($root . '/var/sessions/sess_abc123') && is_file($root . '/web/tmp/other.txt'));

echo "Cleanup by age\n";
$root = project();
mkdir($root . '/var/orders/2025/01/02', 0755, true);
mkdir($root . '/var/orders/2026/12/01', 0755, true);
file_put_contents($root . '/var/orders/2025/01/02/old.json', '{}');
touch($root . '/var/orders/2025/01/02/old.json', time() - 91 * 86400);
file_put_contents($root . '/var/orders/2026/12/01/new.json', '{}');
touch($root . '/var/orders/2026/12/01/new.json', time() - 89 * 86400);
$result = isolated($root, 'echo json_encode([VarDir::purge(' . var_export($root . '/var/orders', true) . ', 90, true), VarDir::purge(' . var_export($root . '/var/orders', true) . ', 0, true)]);');
check('file older than 90 days deleted, its empty folders removed', $result[0] === 1 && !is_dir($root . '/var/orders/2025'));
check('file younger than 90 days kept', is_file($root . '/var/orders/2026/12/01/new.json'));
check('0 days disables the cleanup', $result[1] === 0);

echo "due()\n";
$root = project();
$result = isolated($root, 'VarDir::path("logs", "logs"); echo json_encode([VarDir::due("logs", 3600), VarDir::due("logs", 3600)]);');
check('true once, false within the interval', $result === [true, false]);

echo $failed ? "\n$failed test(s) failed.\n" : "\nAll tests passed.\n";
exit($failed ? 1 : 0);
