<?php
/**
 * Product FAQ and Customer Questions
 *
 * A FAQ that a shop with forty products can actually keep filled in.
 *
 * The design follows from one observation: most FAQ modules make you write the
 * same answer once per product. "How many shops does the licence cover?" is the
 * same sentence on every page, and a merchant who has to paste it forty times
 * writes it twice and gives up. So an entry either belongs to one product or to
 * all of them, and the product page shows both sets with the product's own
 * questions first.
 *
 * There is no FAQPage structured data here, and its absence is deliberate rather
 * than an omission. Google stopped showing FAQ rich results on 7 May 2026 and
 * removed the documentation on 15 June 2026. Emitting the markup would cost
 * nothing and do nothing, and a module that advertises a search feature that no
 * longer exists is selling something it cannot deliver. What the module does
 * instead is put the questions and answers in the HTML the server sends, where a
 * shopper, a crawler and an answer engine can all read them.
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/*
 * WidgetInterface lived in the global namespace on PrestaShop 1.7.x
 * (classes/module/WidgetInterface.php) and moved to
 * PrestaShop\PrestaShop\Core\Module\WidgetInterface on newer core versions,
 * with no global-namespace alias shipped. Without this, the class declaration
 * below fatals on 8.x and 9.x - which the module manager reports as a bare
 * "Server responded with 500 code" and nothing else.
 */
if (!interface_exists('WidgetInterface', false)
    && interface_exists('PrestaShop\\PrestaShop\\Core\\Module\\WidgetInterface')
) {
    class_alias('PrestaShop\\PrestaShop\\Core\\Module\\WidgetInterface', 'WidgetInterface');
}

require_once __DIR__ . '/classes/MegFaqValidator.php';
require_once __DIR__ . '/classes/MegFaqEntry.php';
require_once __DIR__ . '/classes/MegFaqAdminUrl.php';

use PrestaShop\PrestaShop\Core\Module\WidgetInterface;

class MegFaq extends Module implements WidgetInterface
{
    const HOOKS = [
        'actionFrontControllerSetMedia',
        'actionAdminControllerSetMedia',
        'moduleRoutes',
        'displayFooterProduct',
        'actionDeleteGDPRCustomer',
        'actionExportGDPRData',
    ];

    /**
     * Hooks the module is better with and still correct without.
     *
     * Both GDPR hooks are created by PrestaShop on demand, which means
     * registering them writes a row to the hook table. On a shop where that
     * write fails - a restored database that lost an AUTO_INCREMENT is the case
     * we have actually met - the old code returned false from install() and the
     * merchant got "PrestaShop could not install this module" with no clue
     * which of the twenty steps had failed. A FAQ module that cannot answer an
     * export request is a smaller problem than a FAQ module that will not
     * install, so these two are allowed to fail loudly in the log and quietly
     * on screen.
     */
    const OPTIONAL_HOOKS = [
        'actionDeleteGDPRCustomer',
        'actionExportGDPRData',
    ];

    const SETTINGS = [
        // Where it shows.
        'MEGFAQ_ON_PRODUCT' => 1,
        'MEGFAQ_GLOBAL_ON_PRODUCT' => 1,
        'MEGFAQ_PAGE' => 1,
        'MEGFAQ_OPEN_FIRST' => 1,
        // When an entry has no complete translation, show the shop default
        // language rather than nothing. See MegFaqEntry::published().
        'MEGFAQ_FALLBACK' => 1,
        // Questions from shoppers.
        'MEGFAQ_ASK' => 1,
        'MEGFAQ_ASK_WHO' => 'all',
        'MEGFAQ_FLOOD' => 3,
        'MEGFAQ_CONSENT_CMS' => 0,
        // Mail.
        'MEGFAQ_NOTIFY' => 1,
        'MEGFAQ_NOTIFY_EMAIL' => '',
        'MEGFAQ_ANSWER_MAIL' => 1,
        // Back office.
        'MEGFAQ_PER_PAGE' => 20,
    ];

    /** Rows a back office page shows before paging. */
    const PER_PAGE_MAX = 100;

    /**
     * Questions per hour, for the whole shop, above which the merchant stops
     * being told about each one by e-mail.
     *
     * MEGFAQ_FLOOD limits one address; it cannot limit a script, because the
     * address is in the form the script is filling in. The ceiling that cannot
     * be chosen by the sender has to be counted on something else, and the only
     * thing the shop owns here is "how many questions arrived".
     *
     * Twenty is well above what a shop that sells things produces in an hour and
     * well below what makes a mailbox unusable. The questions are all still
     * stored and all still in the moderation queue; only the notification for
     * each one past the ceiling is skipped, and the next hour starts clean.
     */
    const NOTIFY_MAX_PER_HOUR = 20;

    /**
     * Above this many products the "shown on" picker becomes an id field
     * again. A select with every product in a large catalogue is a page that
     * takes seconds to render and megabytes to send.
     */
    const PRODUCT_PICKER_MAX = 800;

    /** @var string */
    private $html = '';

    public function __construct()
    {
        $this->name = 'megfaq';
        $this->tab = 'front_office_features';
        $this->version = '1.3.2';
        $this->author = 'MEG Venture';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->l('Product FAQ and Customer Questions - Shared Answers, Ask a Question and One FAQ Page');
        $this->description = $this->l('Answer the questions that stop people buying, on the page where they stop. Write an answer once and show it on every product, or attach it to one product only. Shoppers can ask their own question from the product page; it lands in a moderation queue, and publishing your answer turns it into a FAQ entry. Everything is written into the page the server sends, so shoppers, crawlers and AI answer engines all read the same text.');
        $this->confirmUninstall = $this->l('Every question and answer will be permanently deleted. Export them first if you want to keep them. Continue?');
    }

    /* ----------------------------------------------------------- lifecycle */

    public function install()
    {
        require_once dirname(__FILE__) . '/classes/MegVentureReviewNudge.php';

        if (!parent::install()) {
            return $this->installFailed('PrestaShop itself refused the module (parent::install returned false).');
        }

        if (!$this->installDb()) {
            return $this->installFailed(
                'The three megfaq tables could not be created.'
                . ' Check that the database user is allowed to CREATE TABLE.'
            );
        }

        foreach (self::HOOKS as $hook) {
            if ($this->registerHook($hook)) {
                continue;
            }

            if (in_array($hook, self::OPTIONAL_HOOKS, true)) {
                $this->installNote(
                    'The optional hook ' . $hook . ' could not be registered, so this module will not'
                    . ' answer GDPR export and erasure requests. Everything else works.'
                    . ' Usually this means the hook table would not accept a new row.'
                );
                continue;
            }

            return $this->installFailed(
                'The hook ' . $hook . ' could not be registered.'
                . ' If this hook does not already exist in the shop, PrestaShop has to add a row to the'
                . ' hook table, and on a restored database that table sometimes no longer accepts one.'
            );
        }

        // A setting that will not save is not a reason to refuse the install:
        // getSettings() falls back to the same defaults we are writing here, so
        // the module works either way and the merchant can save the settings
        // screen later. It is worth a line in the log, though - a shop that
        // cannot write configuration has something wrong with it.
        foreach (self::SETTINGS as $key => $value) {
            if (!Configuration::updateValue($key, $value)) {
                $this->installNote(
                    'The default for ' . $key . ' could not be written to the configuration table.'
                    . ' The module falls back to the same value in code, so it still behaves correctly.'
                );
            }
        }

        return MegVentureReviewNudge::onInstall();
    }

    /**
     * Say which step failed, in three places, because the module manager shows
     * none of them reliably: on screen if PrestaShop asks for our errors, in
     * the back office log, and in the PHP error log, which is the one a hosting
     * support ticket can actually reach.
     *
     * @param string $why
     *
     * @return false
     */
    private function installFailed($why)
    {
        $message = 'megfaq install failed: ' . $why;

        $this->_errors[] = $this->trans(
            'megfaq could not be installed: %reason%',
            ['%reason%' => $why],
            'Modules.Megfaq.Admin'
        );

        $this->logLine($message, 3);

        return false;
    }

    /**
     * @param string $what
     *
     * @return void
     */
    private function installNote($what)
    {
        $this->logLine('megfaq install note: ' . $what, 2);
    }

    /**
     * @param string $message
     * @param int    $severity
     *
     * @return void
     */
    private function logLine($message, $severity)
    {
        // The back office log is a database write, and the whole reason we are
        // here may be that database writes are failing. error_log() is the one
        // that still works when the database does not.
        error_log($message);

        try {
            if (class_exists('PrestaShopLogger')) {
                PrestaShopLogger::addLog($message, $severity, null, 'MegFaq', (int) $this->id);
            }
        } catch (Exception $e) {
            // Nothing useful to do here: we are already in the failure path.
        }
    }

    public function uninstall()
    {
        require_once dirname(__FILE__) . '/classes/MegVentureReviewNudge.php';
        MegVentureReviewNudge::onUninstall();

        foreach (array_keys(self::SETTINGS) as $key) {
            Configuration::deleteByName($key);
        }

        // Language and shop rows first: they carry the foreign keys, and a
        // half-dropped set is harder to explain than a clean one.
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'megfaq_lang`');
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'megfaq_shop`');
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'megfaq`');

        return parent::uninstall();
    }

    /**
     * @return bool
     */
    private function installDb()
    {
        $engine = defined('_MYSQL_ENGINE_') ? _MYSQL_ENGINE_ : 'InnoDB';

        $sql = [
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'megfaq` (
                `id_megfaq` int(10) unsigned NOT NULL AUTO_INCREMENT,
                `id_product` int(10) unsigned NOT NULL DEFAULT 0,
                `id_customer` int(10) unsigned NOT NULL DEFAULT 0,
                `customer_name` varchar(60) NOT NULL DEFAULT \'\',
                `customer_email` varchar(128) NOT NULL DEFAULT \'\',
                `position` int(10) unsigned NOT NULL DEFAULT 0,
                `active` tinyint(1) unsigned NOT NULL DEFAULT 0,
                `date_add` datetime NOT NULL,
                `date_upd` datetime NOT NULL,
                PRIMARY KEY (`id_megfaq`),
                KEY `idx_product` (`id_product`, `active`, `position`),
                KEY `idx_email` (`customer_email`, `date_add`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;',

            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'megfaq_lang` (
                `id_megfaq` int(10) unsigned NOT NULL,
                `id_lang` int(10) unsigned NOT NULL,
                `question` varchar(500) NOT NULL DEFAULT \'\',
                `answer` text,
                PRIMARY KEY (`id_megfaq`, `id_lang`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;',

            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'megfaq_shop` (
                `id_megfaq` int(10) unsigned NOT NULL,
                `id_shop` int(10) unsigned NOT NULL,
                PRIMARY KEY (`id_megfaq`, `id_shop`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;',
        ];

        foreach ($sql as $statement) {
            if (!Db::getInstance()->execute($statement)) {
                return false;
            }
        }

        return true;
    }

    /* -------------------------------------------------------------- shared */

    /**
     * @return array<string, mixed>
     */
    public function getSettings()
    {
        $out = [];
        foreach (self::SETTINGS as $key => $default) {
            $value = Configuration::get($key);
            $out[$key] = ($value === false || $value === null) ? $default : $value;
        }

        return $out;
    }

    /**
     * @return int
     */
    private function getShopId()
    {
        return (int) $this->context->shop->id;
    }

    /**
     * The shops the back office is looking at: the one shop, or every shop of
     * the selected group or of "All shops". Always at least the context shop,
     * so with one shop the queries are exactly what they were.
     *
     * @return int[]
     */
    private function contextShopIds()
    {
        if (!Shop::isFeatureActive()) {
            return [$this->getShopId()];
        }

        $ids = MegFaqEntry::cleanShopIds(Shop::getContextListShopID());

        return $ids ? $ids : [$this->getShopId()];
    }

    /**
     * Shops an employee can put an entry in, for the form's checkbox list, with
     * the ones in $checked ticked. Empty when multistore is off.
     *
     * @param int[] $checked
     *
     * @return array<int, array{id: int, name: string, checked: bool}>
     */
    private function shopChoices(array $checked)
    {
        if (!Shop::isFeatureActive()) {
            return [];
        }

        $employee = isset($this->context->employee) ? $this->context->employee : null;
        $out = [];
        foreach (Shop::getShops(true) as $shop) {
            $idShop = (int) $shop['id_shop'];
            if ($employee && method_exists($employee, 'hasAuthOnShop') && !$employee->hasAuthOnShop($idShop)) {
                continue;
            }
            $out[] = [
                'id' => $idShop,
                'name' => (string) $shop['name'],
                'checked' => in_array($idShop, $checked, true),
            ];
        }

        return $out;
    }

    /**
     * Warning shown on the configuration page outside a single-shop context.
     *
     * @return string
     */
    private function renderShopContextNotice()
    {
        if (!Shop::isFeatureActive() || Shop::getContext() == Shop::CONTEXT_SHOP) {
            return '';
        }

        return '<div class="alert alert-warning">'
            . $this->l('You are working in All shops or a shop group. Settings saved here become the default for every shop that has no value of its own. The list shows the entries of the shops in this selection, and one entry can belong to several shops. Deleting an entry here removes it from every shop in this selection; choose a single shop to remove it from that shop only.')
            . '</div>';
    }

    /**
     * @return int
     */
    private function getLangId()
    {
        return (int) $this->context->language->id;
    }

    /**
     * Which language an untranslated entry falls back to, or 0 for none.
     *
     * The shop default rather than a hardcoded English: a shop that runs in
     * French with an English translation should fall back to French, and only
     * the shop knows which of its languages is the one that is always written.
     *
     * @param array $settings
     *
     * @return int
     */
    private function fallbackLang(array $settings)
    {
        return (int) $settings['MEGFAQ_FALLBACK']
            ? (int) Configuration::get('PS_LANG_DEFAULT')
            : 0;
    }

    /**
     * @param string $controller
     * @param array  $params
     *
     * @return string
     */
    public function frontUrl($controller, array $params = [])
    {
        return $this->context->link->getModuleLink($this->name, $controller, $params, true);
    }

    /* --------------------------------------------------------------- hooks */

    public function hookModuleRoutes()
    {
        return [
            'module-megfaq-faq' => [
                'controller' => 'faq',
                'rule' => 'faq',
                'keywords' => [],
                'params' => ['fc' => 'module', 'module' => $this->name, 'controller' => 'faq'],
            ],
        ];
    }

    public function hookActionFrontControllerSetMedia()
    {
        if (!$this->shouldLoadFrontAssets()) {
            return;
        }

        $this->context->controller->registerStylesheet(
            'megfaq-front',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 150, 'version' => $this->version]
        );

        $this->context->controller->registerJavascript(
            'megfaq-formcheck',
            'modules/' . $this->name . '/views/js/formcheck.js',
            ['position' => 'bottom', 'priority' => 149, 'version' => $this->version]
        );

        $this->context->controller->registerJavascript(
            'megfaq-front',
            'modules/' . $this->name . '/views/js/front.js',
            ['position' => 'bottom', 'priority' => 150, 'version' => $this->version]
        );
    }

    /**
     * Front CSS/JS are only needed on product pages (hook + typical widget) and
     * on this module's own controllers. Loading them on cart/checkout/CMS was
     * wasted bytes with no FAQ UI.
     *
     * @return bool
     */
    private function shouldLoadFrontAssets()
    {
        $controller = $this->context->controller;
        $phpSelf = isset($controller->php_self) ? (string) $controller->php_self : '';

        if ($phpSelf === 'product') {
            return true;
        }

        $module = (string) Tools::getValue('module');
        $controllerName = (string) Tools::getValue('controller');

        return $module === $this->name && in_array($controllerName, ['faq', 'askquestion'], true);
    }

    public function hookActionAdminControllerSetMedia()
    {
        if (Tools::getValue('configure') !== $this->name) {
            return;
        }

        $this->context->controller->addCSS($this->_path . 'views/css/admin.css');
        $this->context->controller->addJS($this->_path . 'views/js/admin.js');
    }

    /**
     * The FAQ block under the product.
     *
     * displayFooterProduct rather than displayProductAdditionalInfo: the block is
     * a list of prose, it belongs below the description, and the additional-info
     * slot sits beside the price where it would push the buy button down.
     */
    public function hookDisplayFooterProduct($params)
    {
        try {
            $settings = $this->getSettings();

            if (!(int) $settings['MEGFAQ_ON_PRODUCT']) {
                return '';
            }

            $idProduct = $this->currentProductId($params);
            if (!$idProduct) {
                return '';
            }

            $entries = MegFaqEntry::getForProduct(
                $idProduct,
                $this->getShopId(),
                $this->getLangId(),
                (bool) $settings['MEGFAQ_GLOBAL_ON_PRODUCT'],
                $this->fallbackLang($settings)
            );

            $canAsk = $this->canAsk($settings);

            // Nothing to show and nothing to offer is not an empty block, it is
            // no block at all. An empty "Questions" heading on a product page
            // reads as a broken module.
            if (!$entries && !$canAsk) {
                return '';
            }

            $this->smarty->assign([
                'mf_entries' => $this->presentEntries($entries),
                'mf_id_product' => $idProduct,
                'mf_can_ask' => $canAsk,
                'mf_ask_url' => $this->frontUrl('askquestion'),
                'mf_ask_token' => $this->askFormToken(),
                'mf_page_url' => (int) $settings['MEGFAQ_PAGE'] ? $this->frontUrl('faq') : '',
                'mf_open_first' => (int) $settings['MEGFAQ_OPEN_FIRST'],
                'mf_consent' => $this->consentText($settings),
                'mf_prefill' => $this->askPrefill(),
                'mf_notice' => $this->frontNotice(),
            ]);

            return $this->display(__FILE__, 'views/templates/hook/product-faq.tpl');
        } catch (Throwable $e) {
            $this->logError($e);

            return '';
        }
    }

    /**
     * Widget interface, so a theme can drop the FAQ list into a template or a
     * merchant can place it with {widget name='megfaq'}.
     *
     * @param string $hookName
     * @param array  $params
     *
     * @return string
     */
    public function renderWidget($hookName, array $params)
    {
        $variables = $this->getWidgetVariables($hookName, $params);

        // Match the product-hook empty rule: ask-only is a real block, not silence.
        if (!$variables['mf_entries'] && empty($variables['mf_can_ask'])) {
            return '';
        }

        $this->smarty->assign($variables);

        return $this->display(__FILE__, 'views/templates/hook/product-faq.tpl');
    }

    /**
     * @param string $hookName
     * @param array  $params
     *
     * @return array
     */
    public function getWidgetVariables($hookName, array $params)
    {
        $settings = $this->getSettings();
        $idProduct = $this->currentProductId($params);

        $entries = $idProduct
            ? MegFaqEntry::getForProduct(
                $idProduct,
                $this->getShopId(),
                $this->getLangId(),
                (bool) $settings['MEGFAQ_GLOBAL_ON_PRODUCT'],
                $this->fallbackLang($settings)
            )
            : MegFaqEntry::getAll(
                $this->getShopId(),
                $this->getLangId(),
                $this->fallbackLang($settings)
            );

        return [
            'mf_entries' => $this->presentEntries($entries),
            'mf_id_product' => $idProduct,
            'mf_can_ask' => $idProduct ? $this->canAsk($settings) : false,
            'mf_ask_url' => $this->frontUrl('askquestion'),
            'mf_ask_token' => $this->askFormToken(),
            'mf_page_url' => (int) $settings['MEGFAQ_PAGE'] ? $this->frontUrl('faq') : '',
            'mf_open_first' => (int) $settings['MEGFAQ_OPEN_FIRST'],
            'mf_consent' => $this->consentText($settings),
            'mf_prefill' => $this->askPrefill(),
            'mf_notice' => '',
        ];
    }

    /**
     * CSRF token for the storefront ask form. Stable across the product page and
     * the askquestion POST target (page-independent Tools::getToken(false)).
     *
     * @return string
     */
    public function askFormToken()
    {
        return Tools::getToken(false);
    }

    /* ----------------------------------------------------------------- GDPR */

    /**
     * A question carries a name and an address, so it is personal data and the
     * shop has to be able to hand it over and to erase it.
     *
     * Erasure blanks the asker rather than deleting the row: the answer is the
     * shop's own writing and other shoppers are relying on it. What leaves is
     * everything that points at a person.
     */
    public function hookActionDeleteGDPRCustomer($customer)
    {
        $email = isset($customer['email']) ? (string) $customer['email'] : '';

        if ($email === '' || !Validate::isEmail($email)) {
            return json_encode(true);
        }

        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'megfaq`'
            . " SET `customer_name` = '', `customer_email` = '', `id_customer` = 0"
            . " WHERE `customer_email` = '" . pSQL($email) . "'"
        );

        return json_encode(true);
    }

    public function hookActionExportGDPRData($customer)
    {
        $email = isset($customer['email']) ? (string) $customer['email'] : '';

        if ($email === '' || !Validate::isEmail($email)) {
            return json_encode([]);
        }

        $rows = Db::getInstance()->executeS(
            'SELECT f.`id_megfaq`, f.`id_product`, f.`customer_name`, f.`date_add`, fl.`question`'
            . ' FROM `' . _DB_PREFIX_ . 'megfaq` f'
            . ' LEFT JOIN `' . _DB_PREFIX_ . 'megfaq_lang` fl'
            . ' ON fl.`id_megfaq` = f.`id_megfaq` AND fl.`id_lang` = ' . $this->getLangId()
            . " WHERE f.`customer_email` = '" . pSQL($email) . "'"
        );

        return json_encode(is_array($rows) ? $rows : []);
    }

    /* ------------------------------------------------------------- helpers */

    /**
     * @param array $settings
     *
     * @return bool
     */
    private function canAsk(array $settings)
    {
        if (!(int) $settings['MEGFAQ_ASK']) {
            return false;
        }

        if ($settings['MEGFAQ_ASK_WHO'] === 'customers') {
            return (bool) $this->context->customer->isLogged();
        }

        return true;
    }

    /**
     * Name and address for a signed-in customer, so they do not retype what the
     * shop already knows.
     *
     * @return array{name: string, email: string}
     */
    private function askPrefill()
    {
        $customer = $this->context->customer;

        if (!$customer || !$customer->isLogged()) {
            return ['name' => '', 'email' => ''];
        }

        return [
            'name' => trim($customer->firstname . ' ' . $customer->lastname),
            'email' => (string) $customer->email,
        ];
    }

    /**
     * @param array $settings
     *
     * @return array{text: string, url: string}|null
     */
    private function consentText(array $settings)
    {
        $idCms = (int) $settings['MEGFAQ_CONSENT_CMS'];

        if (!$idCms) {
            return null;
        }

        $cms = new CMS($idCms, $this->getLangId());

        if (!Validate::isLoadedObject($cms)) {
            return null;
        }

        return [
            'text' => (string) $cms->meta_title,
            'url' => $this->context->link->getCMSLink($cms),
        ];
    }

    /**
     * The one-line result of a submission, carried back on the redirect rather
     * than in the session so a refresh cannot replay it.
     *
     * @return string
     */
    private function frontNotice()
    {
        $code = (int) Tools::getValue('mf_sent');

        switch ($code) {
            case 1:
                return $this->l('Thank you - your question has been sent. We will answer it here, and by e-mail if you left an address.');
            case 2:
                return $this->l('That question could not be sent. Please check the fields and try again.');
            case 3:
                return $this->l('You have asked several questions already. Please wait a little before sending another.');
            default:
                return '';
        }
    }

    /**
     * Escape once, here, rather than in the template where a missed |escape is
     * invisible until it is not.
     *
     * @param array $entries
     *
     * @return array
     */
    private function presentEntries(array $entries)
    {
        $out = [];

        foreach ($entries as $row) {
            $out[] = [
                'id' => (int) $row['id_megfaq'],
                'id_product' => (int) $row['id_product'],
                'question' => self::escape($row['question']),
                // nl2br after escaping: the answer is stored as plain text with
                // paragraph breaks, and the breaks are the only markup it gets.
                'answer' => nl2br(self::escape($row['answer'])),
                'is_global' => (int) $row['id_product'] === 0,
            ];
        }

        return $out;
    }

    /**
     * Escape once, on the way out.
     *
     * Not Tools::htmlentitiesUTF8(): deprecated since PrestaShop 8.0, and it
     * encodes every character it can rather than the five that matter, which
     * turns a Turkish or Polish answer into a wall of entities.
     *
     * @param string $value
     *
     * @return string
     */
    public static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param array $params
     *
     * @return int
     */
    private function currentProductId($params)
    {
        if (isset($params['product'])) {
            $product = $params['product'];

            if (is_object($product) && isset($product->id)) {
                return (int) $product->id;
            }

            if (is_array($product) && isset($product['id_product'])) {
                return (int) $product['id_product'];
            }
        }

        if (isset($params['id_product'])) {
            return (int) $params['id_product'];
        }

        if ($this->context->controller instanceof ProductController) {
            return (int) Tools::getValue('id_product');
        }

        return 0;
    }

    /**
     * @param Throwable $e
     *
     * @return void
     */
    public function logError($e)
    {
        PrestaShopLogger::addLog(
            'megfaq: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')',
            3, null, 'MegFaq'
        );
    }

    /* ---------------------------------------------------------------- mail */

    /**
     * Tell the shop a question has arrived.
     *
     * @param MegFaqEntry $entry
     * @param string      $question
     *
     * @return void
     */
    public function notifyNewQuestion(MegFaqEntry $entry, $question)
    {
        $settings = $this->getSettings();

        if (!(int) $settings['MEGFAQ_NOTIFY']) {
            return;
        }

        $to = trim((string) $settings['MEGFAQ_NOTIFY_EMAIL']);
        if ($to === '' || !Validate::isEmail($to)) {
            $to = (string) Configuration::get('PS_SHOP_EMAIL');
        }

        if (!Validate::isEmail($to)) {
            return;
        }

        if (!$this->notificationIsWithinBudget()) {
            return;
        }

        $product = $entry->id_product ? new Product((int) $entry->id_product, false, $this->getLangId()) : null;

        $this->send('megfaq_new', $to, $this->l('A customer asked a question'), [
            '{question}' => $question,
            '{asked_by}' => $entry->customer_name !== '' ? $entry->customer_name : $this->l('a guest'),
            '{product}' => ($product && Validate::isLoadedObject($product))
                ? $product->name
                : $this->l('No particular product'),
            '{answer_url}' => $this->getConfigureUrl(),
        ]);
    }

    /**
     * Address of this module's configuration page for the notification mail.
     *
     * Link::getAdminLink() returns an empty string on the storefront, which is
     * where the new-question mail is sent from, so it is only used when the back
     * office is loaded. See MegFaqAdminUrl.
     *
     * @return string
     */
    private function getConfigureUrl()
    {
        if (defined('_PS_ADMIN_DIR_')) {
            $link = (string) $this->context->link->getAdminLink('AdminModules', true);
            if ($link !== '') {
                return $link . '&configure=' . $this->name;
            }
        }

        return MegFaqAdminUrl::build(
            Tools::getShopDomainSsl(true),
            __PS_BASE_URI__,
            MegFaqAdminUrl::findAdminDirectory(_PS_ROOT_DIR_),
            $this->name
        );
    }
    /**
     * Whether this shop has any notification mail left this hour.
     *
     * The ask endpoint is anonymous, and its only rate limit keys on the e-mail
     * address in the request - which the sender writes. A script that changes
     * that address on every POST is not rate limited at all, and each accepted
     * POST used to send one mail, so the endpoint was a way of making the shop
     * send unbounded mail to the merchant from outside: an unusable inbox, and
     * the shop's own sending reputation and hosting mail quota spent on it.
     *
     * The count is taken from rows this module has already written, so nothing
     * new is stored and no new personal data (an IP address, which is what a
     * per-sender limit would need) is collected. It is the shop's own volume,
     * which means a shop genuinely receiving more than the ceiling loses the
     * notifications for the rest of that hour - a bounded, self-clearing loss of
     * a convenience, against an unbounded loss of the mailbox.
     *
     * The question itself is never refused here. It is stored, it is in the
     * moderation queue, and the Questions tab shows its own pending count
     * whether or not the mail went.
     *
     * @return bool
     */
    private function notificationIsWithinBudget()
    {
        $sent = MegFaqEntry::countRecentFromShoppers($this->getShopId(), 60);

        if ($sent <= self::NOTIFY_MAX_PER_HOUR) {
            return true;
        }

        // One line, at the moment the ceiling is crossed rather than on every
        // question after it, so a flood does not simply move from the mailbox
        // into the log.
        if ($sent === self::NOTIFY_MAX_PER_HOUR + 1) {
            $this->logLine(
                'megfaq: more than ' . self::NOTIFY_MAX_PER_HOUR . ' questions arrived in one hour on shop '
                . $this->getShopId() . '. Notification mail is paused for the rest of the hour;'
                . ' the questions are all in the moderation queue.',
                2
            );
        }

        return false;
    }

    /**
     * Tell the shopper their question has been answered.
     *
     * @param MegFaqEntry $entry
     * @param string      $question
     * @param string      $answer
     *
     * @return void
     */
    public function notifyAnswered(MegFaqEntry $entry, $question, $answer)
    {
        $settings = $this->getSettings();

        if (!(int) $settings['MEGFAQ_ANSWER_MAIL']) {
            return;
        }

        $to = trim((string) $entry->customer_email);

        if ($to === '' || !Validate::isEmail($to)) {
            return;
        }

        $product = $entry->id_product ? new Product((int) $entry->id_product, false, $this->getLangId()) : null;

        $this->send('megfaq_answered', $to, $this->l('Your question has been answered'), [
            '{question}' => $question,
            '{answer}' => $answer,
            '{name}' => $entry->customer_name,
            '{product_url}' => ($product && Validate::isLoadedObject($product))
                ? $this->context->link->getProductLink($product)
                : $this->frontUrl('faq'),
        ]);
    }

    /**
     * @param string $template
     * @param string $to
     * @param string $subject
     * @param array  $vars
     *
     * @return void
     */
    private function send($template, $to, $subject, array $vars)
    {
        try {
            Mail::Send(
                $this->getLangId(),
                $template,
                $subject,
                $vars,
                $to,
                null,
                null,
                null,
                null,
                null,
                dirname(__FILE__) . '/mails/',
                false,
                $this->getShopId()
            );
        } catch (Throwable $e) {
            // A shop with no working mail transport must still be able to take
            // a question. The row is saved before this runs.
            $this->logError($e);
        }
    }
    /* ---------------------------------------------------------------- admin */

    /**
     * One line pointing to the free MEG Venture Updates module, shown on the
     * configuration page until that module is installed. A static link only:
     * nothing is requested from megventure.com.
     */
    private function renderMvuNotice()
    {
        if (Module::isInstalled('megventureupdates')) {
            return '';
        }
        $iso = Tools::strtolower((string) $this->context->language->iso_code);
        if (!in_array($iso, array('en', 'tr', 'fr', 'es', 'de', 'it', 'nl', 'pl', 'pt'), true)) {
            $iso = 'en';
        }
        $this->context->smarty->assign(array(
            'mvu_notice_text' => $this->l('Get updates for this module in one click: install the free MEG Venture Updates module.'),
            'mvu_notice_link' => $this->l('How it works'),
            'mvu_notice_url' => 'https://megventure.com/' . $iso . '/content/17-module-updates',
        ));

        return $this->display(__FILE__, 'views/templates/admin/mvu_notice.tpl');
    }

    public function getContent()
    {
        require_once _PS_MODULE_DIR_ . 'megfaq/classes/MegVentureAdsWidget.php';
        require_once _PS_MODULE_DIR_ . 'megfaq/classes/MegVentureReviewNudge.php';

        // May redirect (review click) — before anything renders on purpose.
        // Concatenated configure URL on purpose: getAdminLink()'s $params
        // argument does not exist on the oldest supported cores.
        $nudge = MegVentureReviewNudge::handleRequest($this)
            . MegVentureReviewNudge::render(
                $this,
                $this->context->link->getAdminLink('AdminModules', true) . '&configure=' . $this->name
            );

        $this->postProcess();

        $settings = $this->getSettings();
        $idLang = $this->getLangId();
        // One id, or the list of shops of the selected context: the list, its
        // count and the badges all read the entries of every shop in it.
        $idShop = $this->contextShopIds();

        $tab = Tools::getValue('mf_tab', 'list');
        if (!in_array($tab, ['list', 'settings', 'help'], true)) {
            $tab = 'list';
        }

        $filters = [
            'status' => Tools::getValue('mf_status', ''),
            'scope' => Tools::getValue('mf_scope', ''),
            'search' => trim((string) Tools::getValue('mf_search', '')),
        ];

        $perPage = min(self::PER_PAGE_MAX, max(5, (int) $settings['MEGFAQ_PER_PAGE']));
        $total = MegFaqEntry::countSearch($filters, $idLang, $idShop);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($pages, max(1, (int) Tools::getValue('mf_page', 1)));

        $rows = MegFaqEntry::search($filters, $idLang, $perPage, ($page - 1) * $perPage, $idShop);

        $edit = $this->editing();
        $shopChoices = $this->shopChoices($edit ? $edit['shop_ids'] : $idShop);

        $this->smarty->assign([
            'mf_tab' => $tab,
            'mf_module_name' => $this->displayName,
            'mf_version' => $this->version,
            'mf_settings' => $settings,
            'mf_filters' => $filters,
            'mf_rows' => $this->presentAdminRows($rows),
            'mf_total' => $total,
            'mf_page' => $page,
            'mf_pages' => $pages,
            'mf_pending' => MegFaqEntry::countPending($idLang, $idShop),
            'mf_published' => MegFaqEntry::countSearch(['status' => 'published'], $idLang, $idShop),
            'mf_globals' => MegFaqEntry::countSearch(['scope' => 'global'], $idLang, $idShop),
            'mf_languages' => $this->languageChoices(),
            'mf_edit' => $edit,
            'mf_multistore' => Shop::isFeatureActive(),
            'mf_shop_choices' => $shopChoices,
            'mf_form_url' => $this->configUrl(),
            'mf_page_url' => $this->frontUrl('faq'),
            'mf_page_urls' => $this->faqPageUrls(),
            'mf_page_short_url' => $this->faqShortUrl(),
            'mf_products' => $this->productChoices(),
            'mf_cms_pages' => $this->cmsPageChoices(),
            'mf_who_choices' => [
                'all' => $this->l('Anyone'),
                'customers' => $this->l('Signed-in customers only'),
            ],
            'mf_html' => $this->html,
        ]);

        $mfContent = $this->display(__FILE__, 'views/templates/admin/configure.tpl');

        return $nudge . $this->renderShopContextNotice() . $mfContent . $this->renderMvuNotice() . MegVentureAdsWidgetV2::render('https://megventure.com/index.php?fc=module&module=virtualproductcombination&controller=adswidget');
    }

    /**
     * @param array $params
     *
     * @return string
     */
    private function configUrl(array $params = [])
    {
        $base = $this->context->link->getAdminLink('AdminModules', true)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab
            . '&module_name=' . $this->name;

        foreach ($params as $key => $value) {
            $base .= '&' . $key . '=' . urlencode((string) $value);
        }

        return $base;
    }

    /**
     * @return void
     */
    private function postProcess()
    {
        $isPost = isset($_SERVER['REQUEST_METHOD'])
            && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST';
        $submitted = Tools::isSubmit('submitMegFaqSettings')
            || Tools::isSubmit('submitMegFaqEntry')
            || Tools::isSubmit('submitMegFaqDelete')
            || Tools::isSubmit('submitMegFaqToggle');

        if (!$isPost || !$submitted) {
            return;
        }

        if ($this->employeeWriteIsDenied()) {
            $this->html .= $this->displayError(
                $this->l('Your account may open this page but not change anything on it. Ask an administrator for permission to edit modules.')
            );

            return;
        }

        try {
            if (Tools::isSubmit('submitMegFaqSettings')) {
                $this->saveSettings();
            } elseif (Tools::isSubmit('submitMegFaqEntry')) {
                $this->saveEntry();
            } elseif (Tools::isSubmit('submitMegFaqDelete')) {
                $this->deleteEntry((int) Tools::getValue('mf_id'));
            } elseif (Tools::isSubmit('submitMegFaqToggle')) {
                $this->toggleEntry((int) Tools::getValue('mf_id'));
            }
        } catch (Throwable $e) {
            $this->logError($e);
            $this->html .= $this->displayError($this->l('Something went wrong. The details are in the shop logs.'));
        }
    }

    /**
     * Whether this employee's profile is explicitly refused edit rights on the
     * Modules page.
     *
     * PrestaShop lets an employee reach a module's configure page on View
     * permission alone - View is what opens AdminModules - and then asks the
     * module nothing. So a profile created to let someone read the shop was able
     * to delete every FAQ entry, publish an unanswered question, and rewrite the
     * module's settings, because this page's writes are POSTs to AdminModules and
     * nothing between the browser and saveEntry() had an opinion about it. The
     * core does check edit rights before installing or uninstalling a module; it
     * does not check them for what the module then does with a form.
     *
     * Deliberately phrased as "is denied" rather than "is allowed", and it fails
     * open. Profile::getProfileAccess() has changed shape across the versions
     * this module supports - the access table on 1.7, authorization roles on 8
     * and 9, and a special case for the super-admin profile in both - and a
     * permission check that goes wrong in the other direction locks a merchant
     * out of their own configuration page with no way back in from the
     * interface. A missing or unrecognisable answer therefore means yes. Only a
     * profile whose row says edit = 0 is turned away.
     *
     * @return bool
     */
    private function employeeWriteIsDenied()
    {
        $employee = isset($this->context->employee) ? $this->context->employee : null;

        if (!$employee || !(int) $employee->id_profile) {
            return false;
        }

        if (defined('_PS_ADMIN_PROFILE_') && (int) $employee->id_profile === (int) _PS_ADMIN_PROFILE_) {
            return false;
        }

        if (!class_exists('Profile') || !method_exists('Profile', 'getProfileAccess')) {
            return false;
        }

        $idTab = (int) Tab::getIdFromClassName('AdminModules');
        if (!$idTab) {
            return false;
        }

        $access = Profile::getProfileAccess((int) $employee->id_profile, $idTab);

        return is_array($access) && isset($access['edit']) && !$access['edit'];
    }

    /**
     * @return void
     */
    private function saveSettings()
    {
        $email = trim((string) Tools::getValue('MEGFAQ_NOTIFY_EMAIL'));

        if ($email !== '' && !Validate::isEmail($email)) {
            $this->html .= $this->displayError($this->l('That notification address is not a valid e-mail address.'));

            return;
        }

        $who = Tools::getValue('MEGFAQ_ASK_WHO');
        if (!in_array($who, ['all', 'customers'], true)) {
            $who = 'all';
        }

        Configuration::updateValue('MEGFAQ_ON_PRODUCT', (int) Tools::getValue('MEGFAQ_ON_PRODUCT'));
        Configuration::updateValue('MEGFAQ_GLOBAL_ON_PRODUCT', (int) Tools::getValue('MEGFAQ_GLOBAL_ON_PRODUCT'));
        Configuration::updateValue('MEGFAQ_PAGE', (int) Tools::getValue('MEGFAQ_PAGE'));
        Configuration::updateValue('MEGFAQ_OPEN_FIRST', (int) Tools::getValue('MEGFAQ_OPEN_FIRST'));
        Configuration::updateValue('MEGFAQ_FALLBACK', (int) Tools::getValue('MEGFAQ_FALLBACK'));
        Configuration::updateValue('MEGFAQ_ASK', (int) Tools::getValue('MEGFAQ_ASK'));
        Configuration::updateValue('MEGFAQ_ASK_WHO', $who);
        Configuration::updateValue('MEGFAQ_FLOOD', max(0, (int) Tools::getValue('MEGFAQ_FLOOD')));
        Configuration::updateValue('MEGFAQ_CONSENT_CMS', (int) Tools::getValue('MEGFAQ_CONSENT_CMS'));
        Configuration::updateValue('MEGFAQ_NOTIFY', (int) Tools::getValue('MEGFAQ_NOTIFY'));
        Configuration::updateValue('MEGFAQ_NOTIFY_EMAIL', $email);
        Configuration::updateValue('MEGFAQ_ANSWER_MAIL', (int) Tools::getValue('MEGFAQ_ANSWER_MAIL'));
        Configuration::updateValue('MEGFAQ_PER_PAGE', min(self::PER_PAGE_MAX, max(5, (int) Tools::getValue('MEGFAQ_PER_PAGE'))));

        $this->html .= $this->displayConfirmation($this->l('Settings saved.'));
    }

    /**
     * Create or update one entry, in every language the form carried.
     *
     * A language left blank is stored blank rather than skipped, so clearing a
     * translation actually clears it - and a blank answer means "not published
     * in this language", which is the rule the front office reads.
     *
     * @return void
     */
    private function saveEntry()
    {
        $id = (int) Tools::getValue('mf_id');
        $entry = $id ? new MegFaqEntry($id) : new MegFaqEntry();
        $isNew = !$id || !Validate::isLoadedObject($entry);

        if ($isNew) {
            $entry = new MegFaqEntry();
        } elseif (!MegFaqEntry::belongsToShop($id, $this->contextShopIds())) {
            $this->html .= $this->displayError($this->l('That entry does not belong to this shop.'));

            return;
        }

        $idProduct = (int) Tools::getValue('mf_id_product');
        if ($idProduct) {
            $product = new Product($idProduct);
            if (!Validate::isLoadedObject($product)) {
                $this->html .= $this->displayError($this->l('There is no product with that id.'));

                return;
            }
        }

        $questions = (array) Tools::getValue('mf_question', []);
        $answers = (array) Tools::getValue('mf_answer', []);
        $shopLang = (int) Configuration::get('PS_LANG_DEFAULT');

        if (MegFaqValidator::isBlank(isset($questions[$shopLang]) ? $questions[$shopLang] : '')) {
            $this->html .= $this->displayError($this->l('An entry needs a question in the shop default language.'));

            return;
        }

        $wasUnanswered = !$isNew && $this->answerIsEmpty($entry, $shopLang);

        $entry->id_product = $idProduct;
        $entry->active = (bool) Tools::getValue('mf_active');
        $entry->position = (int) Tools::getValue('mf_position', $isNew ? MegFaqEntry::nextPosition($idProduct) : $entry->position);

        $entry->question = [];
        $entry->answer = [];
        foreach (Language::getLanguages(false) as $language) {
            $idLang = (int) $language['id_lang'];
            $entry->question[$idLang] = Tools::substr(
                MegFaqValidator::cleanLine(isset($questions[$idLang]) ? $questions[$idLang] : ''),
                0,
                MegFaqValidator::QUESTION_MAX
            );
            $entry->answer[$idLang] = Tools::substr(
                MegFaqValidator::cleanText(isset($answers[$idLang]) ? $answers[$idLang] : ''),
                0,
                MegFaqValidator::ANSWER_MAX
            );
        }

        // Shops. With several shops a new entry belongs to the ticked shops
        // (the shops of the context when the form did not carry the list), and
        // an edit rewrites the association only when the selection changed.
        if (Shop::isFeatureActive()) {
            $current = $isNew ? [] : MegFaqEntry::getShopIdsFor([(int) $entry->id]);
            $current = isset($current[(int) $entry->id]) ? $current[(int) $entry->id] : [];

            if (Tools::getValue('mf_shops_sent')) {
                $visible = [];
                foreach ($this->shopChoices([]) as $choice) {
                    $visible[] = $choice['id'];
                }
                $wanted = MegFaqEntry::mergeShopList(Tools::getValue('mf_shops'), $visible, $current);
                if (!$wanted) {
                    $this->html .= $this->displayError($this->l('Choose at least one shop.'));

                    return;
                }
            } else {
                $wanted = $isNew ? $this->contextShopIds() : $current;
            }

            if ($isNew || $wanted !== $current) {
                $entry->id_shop_list = $wanted;
            }
        }

        $saved = $isNew ? $entry->add() : $entry->update();

        if (!$saved) {
            $this->html .= $this->displayError($this->l('That entry could not be saved.'));

            return;
        }

        // The shopper hears back the moment their question stops being a
        // question - not when it was received, which tells them nothing.
        if ($wasUnanswered
            && $entry->active
            && !MegFaqValidator::isBlank($entry->answer[$shopLang])
        ) {
            $this->notifyAnswered($entry, $entry->question[$shopLang], $entry->answer[$shopLang]);
        }

        $this->html .= $this->displayConfirmation($isNew ? $this->l('Entry added.') : $this->l('Entry saved.'));
    }

    /**
     * @param MegFaqEntry $entry
     * @param int         $idLang
     *
     * @return bool
     */
    private function answerIsEmpty(MegFaqEntry $entry, $idLang)
    {
        $answer = is_array($entry->answer)
            ? (isset($entry->answer[$idLang]) ? $entry->answer[$idLang] : '')
            : $entry->answer;

        return MegFaqValidator::isBlank($answer);
    }

    /**
     * @param int $id
     *
     * @return void
     */
    private function deleteEntry($id)
    {
        $entry = new MegFaqEntry($id);
        $shopIds = $this->contextShopIds();

        if (!Validate::isLoadedObject($entry) || !MegFaqEntry::belongsToShop($id, $shopIds)) {
            $this->html .= $this->displayError($this->l('That entry could not be deleted.'));

            return;
        }

        // An entry that also belongs to shops outside this context is only
        // taken out of the shops of this context; it is deleted outright when
        // nothing else holds it (always, in "All shops" and with one shop).
        if (Shop::isFeatureActive()) {
            $held = MegFaqEntry::getShopIdsFor([(int) $id]);
            $held = isset($held[(int) $id]) ? $held[(int) $id] : [];

            if (MegFaqEntry::remainingShops($held, $shopIds)) {
                if (!$entry->detachFromShops($shopIds)) {
                    $this->html .= $this->displayError($this->l('That entry could not be deleted.'));

                    return;
                }

                $this->html .= $this->displayConfirmation($this->l('Entry removed from the shops in this selection. It is still shown in its other shops.'));

                return;
            }
        }

        if (!$entry->delete()) {
            $this->html .= $this->displayError($this->l('That entry could not be deleted.'));

            return;
        }

        $this->html .= $this->displayConfirmation($this->l('Entry deleted.'));
    }

    /**
     * @param int $id
     *
     * @return void
     */
    private function toggleEntry($id)
    {
        $entry = new MegFaqEntry($id);

        if (!Validate::isLoadedObject($entry) || !MegFaqEntry::belongsToShop($id, $this->contextShopIds())) {
            return;
        }

        $shopLang = (int) Configuration::get('PS_LANG_DEFAULT');

        if (!$entry->active && $this->answerIsEmpty($entry, $shopLang)) {
            $this->html .= $this->displayError($this->l('Write an answer before publishing this question.'));

            return;
        }

        $wasUnanswered = !$entry->active;
        $entry->active = !$entry->active;

        if (!$entry->update()) {
            $this->html .= $this->displayError($this->l('That entry could not be saved.'));

            return;
        }

        if ($wasUnanswered && $entry->active) {
            $question = is_array($entry->question) ? $entry->question[$shopLang] : $entry->question;
            $answer = is_array($entry->answer) ? $entry->answer[$shopLang] : $entry->answer;
            $this->notifyAnswered($entry, $question, $answer);
        }

        $this->html .= $this->displayConfirmation($entry->active
            ? $this->l('Published.')
            : $this->l('Unpublished.'));
    }

    /**
     * The entry the form is editing, with one question/answer pair per language.
     *
     * @return array|null
     */
    private function editing()
    {
        $id = (int) Tools::getValue('mf_edit');

        if (!$id) {
            return null;
        }

        $entry = new MegFaqEntry($id);

        if (!Validate::isLoadedObject($entry) || !MegFaqEntry::belongsToShop($id, $this->contextShopIds())) {
            return null;
        }

        $held = MegFaqEntry::getShopIdsFor([(int) $entry->id]);

        $text = [];
        foreach (Language::getLanguages(false) as $language) {
            $idLang = (int) $language['id_lang'];
            $text[$idLang] = [
                'question' => isset($entry->question[$idLang]) ? $entry->question[$idLang] : '',
                'answer' => isset($entry->answer[$idLang]) ? $entry->answer[$idLang] : '',
            ];
        }

        $product = (int) $entry->id_product ? new Product((int) $entry->id_product) : null;

        return [
            'id' => (int) $entry->id,
            'id_product' => (int) $entry->id_product,
            // So the picker can offer the deleted product as an option instead
            // of quietly resetting the entry to a shared answer on the next save.
            'product_found' => $product ? Validate::isLoadedObject($product) : true,
            'position' => (int) $entry->position,
            'active' => (bool) $entry->active,
            'customer_name' => $entry->customer_name,
            'shop_ids' => isset($held[(int) $entry->id]) ? $held[(int) $entry->id] : [],
            'text' => $text,
        ];
    }

    /**
     * @return array
     */
    private function languageChoices()
    {
        $out = [];

        foreach (Language::getLanguages(false) as $language) {
            $out[] = [
                'id_lang' => (int) $language['id_lang'],
                'name' => $language['name'],
                'iso_code' => Tools::strtoupper($language['iso_code']),
                'is_default' => (int) $language['id_lang'] === (int) Configuration::get('PS_LANG_DEFAULT'),
            ];
        }

        return $out;
    }

    /**
     * The short, prefix-free address, when the shop has one.
     *
     * It is worth printing on the settings screen for the same reason it exists:
     * a merchant who asked for /faq and then sees nine prefixed URLs listed has
     * every reason to think nothing happened.
     *
     * Empty when friendly URLs are off - there is no short address then, only
     * index.php?fc=module&..., and offering it as one would be a lie.
     *
     * @return string
     */
    private function faqShortUrl()
    {
        if (!(int) Configuration::get('PS_REWRITING_SETTINGS')) {
            return '';
        }

        return $this->context->shop->getBaseURL(true) . 'faq';
    }

    /**
     * The FAQ page as each language actually reaches it.
     *
     * The settings screen used to print one URL, which was the URL for whichever
     * language the employee happened to be working in - and on a nine-language
     * shop that is the one question the screen was there to answer.
     *
     * @return array
     */
    private function faqPageUrls()
    {
        $out = [];

        foreach (Language::getLanguages(true, $this->getShopId()) as $language) {
            $out[] = [
                'iso_code' => Tools::strtoupper($language['iso_code']),
                'name' => $language['name'],
                'url' => $this->context->link->getModuleLink(
                    $this->name,
                    'faq',
                    [],
                    true,
                    (int) $language['id_lang'],
                    $this->getShopId()
                ),
            ];
        }

        return $out;
    }

    /**
     * The catalogue, for the "shown on" picker.
     *
     * Typing a product id was asking the merchant to do the database's job: to
     * write an entry about one product you had to leave the screen, find the id,
     * come back and type it, and a typo produced an entry attached to a product
     * you never meant.
     *
     * Capped, because a select carrying twenty thousand products is a page that
     * never finishes rendering. Above the cap the form falls back to the id
     * field and says so, which is worse but honest - and no shop that size is
     * writing FAQ entries one product at a time anyway.
     *
     * @return array
     */
    private function productChoices()
    {
        $shopIds = $this->contextShopIds();

        if (count($shopIds) > 1) {
            // Several shops: one row per product, named from whichever of the
            // shops has it.
            $rows = Db::getInstance()->executeS(
                'SELECT pl.`id_product`, MIN(pl.`name`) AS `name`, MIN(p.`reference`) AS `reference`'
                . ' FROM `' . _DB_PREFIX_ . 'product_lang` pl'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = pl.`id_product`'
                . ' WHERE pl.`id_lang` = ' . $this->getLangId()
                . ' AND pl.`id_shop` IN (' . implode(',', $shopIds) . ')'
                . ' GROUP BY pl.`id_product`'
                . ' ORDER BY MIN(pl.`name`) ASC'
                . ' LIMIT ' . (self::PRODUCT_PICKER_MAX + 1)
            );
        } else {
            $rows = Db::getInstance()->executeS(
                'SELECT pl.`id_product`, pl.`name`, p.`reference`'
                . ' FROM `' . _DB_PREFIX_ . 'product_lang` pl'
                . ' INNER JOIN `' . _DB_PREFIX_ . 'product` p ON p.`id_product` = pl.`id_product`'
                . ' WHERE pl.`id_lang` = ' . $this->getLangId()
                . ' AND pl.`id_shop` = ' . $this->getShopId()
                . ' ORDER BY pl.`name` ASC'
                . ' LIMIT ' . (self::PRODUCT_PICKER_MAX + 1)
            );
        }

        $rows = is_array($rows) ? $rows : [];

        if (count($rows) > self::PRODUCT_PICKER_MAX) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id_product'],
                'name' => (string) $row['name'],
                'reference' => (string) $row['reference'],
            ];
        }

        return $out;
    }

    /**
     * @return array
     */
    private function cmsPageChoices()
    {
        $pages = CMS::getCMSPages($this->getLangId(), null, true, $this->getShopId());

        $out = [];
        foreach (is_array($pages) ? $pages : [] as $page) {
            $out[] = ['id' => (int) $page['id_cms'], 'name' => $page['meta_title']];
        }

        return $out;
    }

    /**
     * One product name per row, in one query rather than one per row.
     *
     * @param array $rows
     *
     * @return array
     */
    private function presentAdminRows(array $rows)
    {
        $names = $this->productNames($rows);
        $out = [];

        $shopNames = [];
        $held = [];
        $ctx = $this->contextShopIds();
        if (Shop::isFeatureActive() && $rows) {
            foreach (Shop::getShops(false) as $shop) {
                $shopNames[(int) $shop['id_shop']] = (string) $shop['name'];
            }
            $ids = [];
            foreach ($rows as $row) {
                $ids[] = (int) $row['id_megfaq'];
            }
            $held = MegFaqEntry::getShopIdsFor($ids);
        }

        foreach ($rows as $row) {
            $idProduct = (int) $row['id_product'];
            $answer = (string) $row['answer'];

            $entryShops = isset($held[(int) $row['id_megfaq']]) ? $held[(int) $row['id_megfaq']] : [];
            $labels = [];
            foreach ($entryShops as $idShopOfEntry) {
                $labels[] = isset($shopNames[$idShopOfEntry]) ? $shopNames[$idShopOfEntry] : '#' . $idShopOfEntry;
            }

            $out[] = [
                'shop_names' => implode(', ', $labels),
                // True when deleting here only detaches the entry from this
                // context, because other shops still hold it.
                'detaches' => Shop::isFeatureActive() && (bool) MegFaqEntry::remainingShops($entryShops, $ctx),
                'id' => (int) $row['id_megfaq'],
                'id_product' => $idProduct,
                'product' => $idProduct
                    ? (isset($names[$idProduct]) ? $names[$idProduct] : $this->l('Deleted product'))
                    : $this->l('Every product'),
                'is_global' => $idProduct === 0,
                'question' => (string) $row['question'],
                'answer' => $answer,
                'answered' => !MegFaqValidator::isBlank($answer),
                'active' => (bool) $row['active'],
                'asked_by' => (string) $row['customer_name'],
                'from_customer' => trim((string) $row['customer_name']) !== '',
                'date_add' => (string) $row['date_add'],
                'edit_url' => $this->configUrl(['mf_edit' => (int) $row['id_megfaq']]),
            ];
        }

        return $out;
    }

    /**
     * @param array $rows
     *
     * @return array<int, string>
     */
    private function productNames(array $rows)
    {
        $ids = [];
        foreach ($rows as $row) {
            if ((int) $row['id_product']) {
                $ids[(int) $row['id_product']] = (int) $row['id_product'];
            }
        }

        if (!$ids) {
            return [];
        }

        $shopIds = $this->contextShopIds();
        $found = Db::getInstance()->executeS(
            'SELECT `id_product`, `name` FROM `' . _DB_PREFIX_ . 'product_lang`'
            . ' WHERE `id_lang` = ' . $this->getLangId()
            . (count($shopIds) > 1
                ? ' AND `id_shop` IN (' . implode(',', $shopIds) . ')'
                : ' AND `id_shop` = ' . $this->getShopId())
            . ' AND `id_product` IN (' . implode(',', $ids) . ')'
        );

        $names = [];
        foreach (is_array($found) ? $found : [] as $row) {
            $names[(int) $row['id_product']] = (string) $row['name'];
        }

        return $names;
    }
}
