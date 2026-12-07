<?php
/**
 * Product FAQ and Customer Questions
 *
 * Builds the back office address of the module's configuration page for the
 * notification mail.
 *
 * Link::getAdminLink() answers an empty string whenever it runs on the storefront
 * (PrestaShop checks that the back office is loaded), and the new-question mail is
 * sent while a shopper is on the storefront. The address is therefore assembled
 * here from the shop address and the name of the admin folder, which is found by
 * looking at the shop root.
 *
 * Deliberately free of PrestaShop dependencies so it can be unit tested with
 * plain PHP - see tests/AdminUrlTest.php.
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_') && !defined('MEGFAQ_TESTS')) {
    exit;
}

class MegFaqAdminUrl
{
    /**
     * Name of the admin folder directly under the shop root, or '' when none
     * can be recognised. Every admin folder of PrestaShop 1.7, 8 and 9 carries
     * both init.php and bootstrap.php; no other folder of the shop root does.
     *
     * @param string $root Shop root, with or without a trailing slash
     *
     * @return string
     */
    public static function findAdminDirectory($root)
    {
        $root = rtrim((string) $root, '/\\');
        $entries = $root === '' ? false : @scandir($root);

        if (!is_array($entries)) {
            return '';
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $root . '/' . $entry;
            if (is_dir($path)
                && is_file($path . '/init.php')
                && is_file($path . '/bootstrap.php')
            ) {
                return $entry;
            }
        }

        return '';
    }

    /**
     * Address of the configuration page. Without a token: the back office asks
     * the merchant to confirm once, after logging in if needed, which is the
     * standard behaviour for an address typed by hand.
     *
     * Returns the shop address itself when the admin folder is unknown, so the
     * mail never carries an empty or half-built link.
     *
     * @param string $shopUrl  Shop domain with scheme, no trailing slash
     * @param string $baseUri  Shop base URI, starting and ending with a slash
     * @param string $adminDir Result of findAdminDirectory()
     * @param string $module   Module name
     *
     * @return string
     */
    public static function build($shopUrl, $baseUri, $adminDir, $module)
    {
        $base = rtrim((string) $shopUrl, '/') . '/' . ltrim((string) $baseUri, '/');

        if ((string) $adminDir === '') {
            return $base;
        }

        return $base . rawurlencode((string) $adminDir)
            . '/index.php?controller=AdminModules&configure=' . rawurlencode((string) $module);
    }
}