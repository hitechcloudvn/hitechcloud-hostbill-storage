<?php

declare(strict_types=1);

/*
 * Test harness: HostBill stand-ins from the core checkout (CI clones hitechcloud-hostbill-core
 * into ./core; override with HITECHCLOUD_CORE_DIR), and a throw-away
 * APPDIR_MODULES whose Other/hitechcloud_reseller is the core plugin.
 */
define('MAINDIR', __DIR__);
define('HITECHCLOUD_RESELLER_TESTING', true);

$core = rtrim((string) (getenv('HITECHCLOUD_CORE_DIR') ?: dirname(__DIR__) . '/core'), '/');
$plugin = $core . '/includes/modules/Other/hitechcloud_reseller';
if (!is_file($plugin . '/vendor/autoload.php')) {
    fwrite(STDERR, "Core not found at $core: git clone https://github.com/hitechcloudvn/hitechcloud-hostbill-core core && composer install --working-dir=core\n");
    exit(1);
}
$root = sys_get_temp_dir() . '/hc-hostbill-root-' . getmypid();
@mkdir($root . '/modules/Other', 0777, true);
@symlink($plugin, $root . '/modules/Other/hitechcloud_reseller');
register_shutdown_function(static function () use ($root): void {
    @unlink($root . '/modules/Other/hitechcloud_reseller');
    @rmdir($root . '/modules/Other');
    @rmdir($root . '/modules');
    @rmdir($root);
});
define('APPDIR_MODULES', $root . '/modules/');
require $plugin . '/vendor/autoload.php';
require $core . '/stubs/hostbill.php';
require $core . '/tests/Support/HostBillDb.php';
require $core . '/tests/Support/MockApi.php';

require dirname(__DIR__) . '/includes/modules/Hosting/hitechcloud_storage/class.hitechcloud_storage.php';
