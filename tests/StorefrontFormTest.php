<?php
/**
 * Storefront form checks (megfaq 1.3.2): theme form classes, field types, consent not
 * pre-ticked, field-level messages and their translations. Plain PHP, no shop.
 *
 *   php tests/StorefrontFormTest.php
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2007-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */
if (!defined('_PS_VERSION_') && PHP_SAPI !== 'cli') {
    exit;
}
if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$fail = 0;

function sf_ok($cond, $label)
{
    global $fail;
    echo ($cond ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$cond) {
        ++$fail;
    }
}

function sf_key($module, $source, $string)
{
    return strtolower('<{' . $module . '}prestashop>' . $source) . '_' . md5(preg_replace("/\\\\*'/", "\\'", $string));
}

$f = [];
$f['tpl'] = (string) @file_get_contents($root . '/' . 'views/templates/hook/product-faq.tpl');
sf_ok($f['tpl'] !== '', 'file views/templates/hook/product-faq.tpl');
$f['page'] = (string) @file_get_contents($root . '/' . 'views/templates/front/faq.tpl');
sf_ok($f['page'] !== '', 'file views/templates/front/faq.tpl');
$f['js'] = (string) @file_get_contents($root . '/' . 'views/js/front.js');
sf_ok($f['js'] !== '', 'file views/js/front.js');
$f['fc'] = (string) @file_get_contents($root . '/' . 'views/js/formcheck.js');
sf_ok($f['fc'] !== '', 'file views/js/formcheck.js');
$f['css'] = (string) @file_get_contents($root . '/' . 'views/css/front.css');
sf_ok($f['css'] !== '', 'file views/css/front.css');
$f['main'] = (string) @file_get_contents($root . '/' . 'megfaq.php');
sf_ok($f['main'] !== '', 'file megfaq.php');
sf_ok(strpos($f['tpl'], 'class="form-control"') !== false, 'theme form-control');
sf_ok(strpos($f['tpl'], 'form-check-input') !== false, 'theme checkbox');
sf_ok(strpos($f['tpl'], 'novalidate') !== false, 'own messages instead of browser bubbles');
sf_ok(strpos($f['tpl'], 'data-fc-prefill="email"') !== false, 'e-mail filled in by the browser');
sf_ok(strpos($f['page'], 'megfaq__search-input form-control') !== false, 'search box is a theme input');
sf_ok(strpos($f['js'], 'fc.validate(form)') !== false, 'field checks before sending');
sf_ok(strpos($f['js'], 'fc.lock(button') !== false, 'submit lock');
sf_ok(strpos($f['fc'], 'aria-invalid') !== false, 'field marked invalid');
sf_ok(strpos($f['main'], 'megfaq-formcheck') !== false, 'formcheck.js registered');
sf_ok(strpos($f['tpl'], 'mf_prefill.email') === false, 'no customer e-mail written into the cacheable block');
sf_ok(strpos($f['css'], 'background: #fafafa') === false, 'no own grey background');
sf_ok((bool) preg_match('/name="mf_email"[^>]*\\n[^>]*inputmode="email" autocomplete="email"/', $f['tpl']), 'e-mail keyboard + autocomplete');
sf_ok(!preg_match('/name="mf_consent"[^>]*\\bchecked\\b/', $f['tpl']), 'consent not pre-ticked');

$strings = [
    ['product-faq', 'This field is required.'],
    ['product-faq', 'Please enter a valid e-mail address.'],
    ['product-faq', 'Please tick this box to continue.'],
    ['product-faq', 'Sending...'],
];
// Translation files stop when _PS_VERSION_ is missing.
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.0.0');
}
foreach (['tr', 'fr', 'es', 'de', 'it', 'nl', 'pl', 'pt'] as $iso) {
    $_MODULE = [];
    include $root . '/translations/' . $iso . '.php';
    $missing = [];
    foreach ($strings as $row) {
        if (!isset($_MODULE[sf_key('megfaq', $row[0], $row[1])])) {
            $missing[] = $row[1];
        }
    }
    sf_ok(!$missing, $iso . ': new storefront texts translated' . ($missing ? ' (missing: ' . implode(' | ', $missing) . ')' : ''));
}

echo "\n" . ($fail === 0 ? "OK - all passed\n" : "$fail FAILED\n");
exit($fail === 0 ? 0 : 1);
