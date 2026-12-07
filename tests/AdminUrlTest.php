<?php
/**
 * Regression checks for the new-question notification mail link (megfaq 1.3.1).
 * Plain PHP, no PrestaShop. Run: php tests/AdminUrlTest.php
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (PHP_SAPI === 'cli' && !defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.1.0'); // standalone run outside PrestaShop
}
if (!defined('_PS_VERSION_')) {
    exit;
}

define('MEGFAQ_TESTS', 1);
$root = dirname(__DIR__);
require_once $root . '/classes/MegFaqAdminUrl.php';

$fail = 0;
function ok($cond, $msg)
{
    global $fail;
    echo ($cond ? 'OK   ' : 'FAIL ') . $msg . "\n";
    if (!$cond) {
        ++$fail;
    }
}

// A fake shop root: admin folder, a decoy folder, a vendor-like folder.
$tmp = sys_get_temp_dir() . '/megfaq_admin_' . getmypid();
mkdir($tmp . '/admin4711x', 0777, true);
mkdir($tmp . '/modules', 0777, true);
mkdir($tmp . '/themes', 0777, true);
touch($tmp . '/admin4711x/init.php');
touch($tmp . '/admin4711x/bootstrap.php');
touch($tmp . '/modules/init.php');

ok(MegFaqAdminUrl::findAdminDirectory($tmp) === 'admin4711x', 'admin folder found by init.php + bootstrap.php');
ok(MegFaqAdminUrl::findAdminDirectory($tmp . '/') === 'admin4711x', 'trailing slash accepted');
ok(MegFaqAdminUrl::findAdminDirectory($tmp . '/themes') === '', 'no admin folder -> empty string');
ok(MegFaqAdminUrl::findAdminDirectory($tmp . '/nowhere') === '', 'missing root -> empty string');
ok(MegFaqAdminUrl::findAdminDirectory('') === '', 'empty root -> empty string');

$url = MegFaqAdminUrl::build('https://megventure.com', '/', 'admin4711x', 'megfaq');
ok($url === 'https://megventure.com/admin4711x/index.php?controller=AdminModules&configure=megfaq', 'full URL on a root install');
$url = MegFaqAdminUrl::build('https://example.com', '/shop/', 'admin4711x', 'megfaq');
ok($url === 'https://example.com/shop/admin4711x/index.php?controller=AdminModules&configure=megfaq', 'full URL in a sub-folder install');
ok(MegFaqAdminUrl::build('https://example.com', '/', '', 'megfaq') === 'https://example.com/', 'unknown admin folder -> shop address, never empty');
ok(strpos($url, '[') === false && $url[0] === 'h', 'link starts with the scheme, no bracket syntax');

// Both mail templates of every language must use {answer_url} as a real href / link.
foreach (array('en', 'tr', 'fr') as $iso) {
    $html = file_get_contents($root . '/mails/' . $iso . '/megfaq_new.html');
    $txt = file_get_contents($root . '/mails/' . $iso . '/megfaq_new.txt');
    ok(strpos($html, 'href="{answer_url}"') !== false, "$iso html: href is the {answer_url} variable");
    ok(strpos($txt, '{answer_url}') !== false, "$iso txt: {answer_url} present");
    ok(file_exists($root . '/mails/' . $iso . '/megfaq_answered.html')
        && file_exists($root . '/mails/' . $iso . '/megfaq_answered.txt'), "$iso answered templates exist");

    // Mail::Send puts the values in with a plain str_replace.
    $vars = array('{asked_by}' => 'Delphine', '{product}' => 'Produit', '{question}' => 'Question ?', '{answer_url}' => $url,
        '{shop_logo}' => 'cid:logo', '{shop_name}' => 'Shop');
    $out = str_replace(array_keys($vars), array_values($vars), $html);
    ok(strpos($out, 'href="' . $url . '"') !== false && strpos($out, '{') === false, "$iso html renders with a full URL and no leftover variables");
}

// The module must route the mail through the helper, not through getAdminLink() directly.
$main = file_get_contents($root . '/megfaq.php');
ok(strpos($main, "'{answer_url}' => \$this->getConfigureUrl()") !== false, 'notifyNewQuestion uses getConfigureUrl()');
ok(strpos($main, "defined('_PS_ADMIN_DIR_')") !== false, 'getAdminLink() only called when the back office is loaded');

// cleanup
unlink($tmp . '/admin4711x/init.php');
unlink($tmp . '/admin4711x/bootstrap.php');
unlink($tmp . '/modules/init.php');
rmdir($tmp . '/admin4711x');
rmdir($tmp . '/modules');
rmdir($tmp . '/themes');
rmdir($tmp);

if ($fail) {
    echo "\n$fail check(s) failed\n";
    exit(1);
}
echo "\nAll admin URL checks passed.\n";