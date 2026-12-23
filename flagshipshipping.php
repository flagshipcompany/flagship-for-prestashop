<?php
/**
 * 2007-2019 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License (AFL 3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/afl-3.0.php
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2019 PrestaShop SA
 * @license   http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
 *  International Registered Trademark & Property of PrestaShop SA
 */

if (!defined('_PS_VERSION_')) {
    exit;
}
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    include_once __DIR__ . '/vendor/autoload.php';
}

require_once __DIR__ . '/flagshipApiClient.php';
require_once __DIR__ . '/flagshipCredentials.php';
require_once __DIR__ . '/flagshipInputs.php';

//NO Trailing slashes please
define('SMARTSHIP_WEB_URL', 'https://smartship-ng.flagshipcompany.com');
define('SMARTSHIP_API_URL', 'https://api.smartship.io');
define('SMARTSHIP_TEST_API_URL', 'https://test-api.smartship.io');
define('SMARTSHIP_TEST_WEB_URL','https://test-smartshipng.flagshipcompany.com');

class FlagshipShipping extends CarrierModule
{
    public $id_carrier;
    protected $config_form = false;
    public $url;

    public function __construct()
    {
        $this->name = 'flagshipshipping';
        $this->tab = 'shipping_logistics';
        $this->version = '2.0.1';
        $this->author = 'FlagShip Courier Solutions';
        $this->need_instance = 0;
        $this->url = SMARTSHIP_WEB_URL;


        /**
         * Set $this->bootstrap to true if your module is compliant with bootstrap (PrestaShop 1.6)
         */
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('FlagShip For PrestaShop');
        $this->description = $this->l('Send your shipments with FlagShip now.');
        $this->description .= $this->l(' Drop the hassle of figuring out the best prices.');
        $this->description .= $this->l(' Get real time prices from major courier service providers.');
        $this->description .= $this->l(' Your customers will never have to deal with a delayed delivery again.');
        $this->description .= $this->l(' A happy customer is a happy You!');

        $this->confirmUninstall = $this->l('Uninstalling FlagShip will remove all shipments.');
        $this->confirmUninstall .= $this->l(' Are you sure you want to uninstall?');

        $this->ps_versions_compliancy = array('min' => '1.7.8', 'max' => _PS_VERSION_);

        $this->registerHook('displayAdminOrderSide');
    }

    public function install()
    {
        if (!FlagshipCredentials::supported()) {
            $this->_errors[] = $this->l('Enable PHP OpenSSL with AES-256-GCM and configure the shop secret to protect API tokens.');
            return false;
        }

        if (extension_loaded('curl') == false) {
            $this->_errors[] = $this->l('You have to enable the cURL extension on your server to install this module');
            return false;
        }

        Db::getInstance()->execute('
                CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'flagship_shipping` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order` INT(10) UNSIGNED NOT NULL,
                `flagship_shipment_id` INT(10) UNSIGNED NULL,
                PRIMARY KEY (`id`)
                )
            ');

        Db::getInstance()->execute('
                CREATE TABLE IF NOT EXISTS `'._DB_PREFIX_.'flagship_boxes` (
                `id` INT(2) UNSIGNED NOT NULL AUTO_INCREMENT,
                `model` VARCHAR(25) NOT NULL,
                `length` INT(2) UNSIGNED NOT NULL,
                `width` INT(2) UNSIGNED NOT NULL,
                `height` INT(2) UNSIGNED NOT NULL,
                `weight` FLOAT(4,2) UNSIGNED NOT NULL,
                `max_weight` FLOAT(4,2) UNSIGNED NOT NULL,
                PRIMARY KEY(`id`)
                )
            ');

        return parent::install();
    }

    public function uninstall()
    {
        Configuration::deleteByName('flagship_api_token');
        Configuration::deleteByName('flagship_packing_api');
        Configuration::deleteByName('flagship_tracking_email');
        Configuration::deleteByName('flagship_fee');
        Configuration::deleteByName('flagship_markup');
        Configuration::deleteByName('flagship_residential');
        Configuration::deleteByName('flagship_test_env');
        Configuration::deleteByName('flagship_email_on_label');
        Configuration::deleteByName('flagship_postal_code');
        Configuration::deleteByName('flagship_city');
        Configuration::deleteByName('flagship_state');
        Configuration::deleteByName('flagship_attn');
        Configuration::deleteByName('flagship_name');
        Configuration::deleteByName('flagship_phone');
        Configuration::deleteByName('flagship_phone_ext');
        Configuration::deleteByName('flagship_addr');
        Configuration::deleteByName('flagship_suite');

        $query = new DbQuery();
        $query->select('*')->from('flagship_shipping');

        $rows = Db::getInstance()->executeS($query);

        if (count($rows) == 0) {
            Db::getInstance()->execute('DROP TABLE `'._DB_PREFIX_.'flagship_shipping`');
        }
        
        Db::getInstance()->execute('DROP TABLE `'._DB_PREFIX_.'flagship_boxes`');
        Db::getInstance()->execute('DELETE FROM `'._DB_PREFIX_.'carrier` WHERE external_module_name = "flagshipshipping"');

        return parent::uninstall();
    }

    /**
     * Load the configuration form
     */
    public function getContent() : string
    {
        if (!$this->canConfigure()) {
            return $this->displayError($this->l('You cannot configure this module.'));
        }

        $output = $this->processForms();
        $this->assignAdminAction();
        $this->context->smarty->assign('module_dir', $this->_path);
        $this->context->smarty->assign('boxes', $this->boxRows());
        $this->context->smarty->assign('units', $this->getStoreUnits());
        $output .= $this->context->smarty->fetch($this->local_path.'views/templates/admin/note.tpl');
        $output .= $this->renderForm();
        $output .= $this->context->smarty->fetch($this->local_path.'views/templates/admin/boxes.tpl');
        $output .= $this->renderBoxesForm();
        return $output;
    }

    public function canConfigure(): bool
    {
        $employee = $this->context->employee;
        return $employee && $employee->isLoggedBack() && $this->getPermission('configure', $employee);
    }

    public function canManageOrder(Order $order): bool
    {
        $employee = $this->context->employee;
        if (!$employee || !$employee->isLoggedBack() || !Validate::isLoadedObject($order)) {
            return false;
        }

        $rights = Profile::getProfileAccess($employee->id_profile, Tab::getIdFromClassName('AdminOrders'));
        return !empty($rights['edit']) && $employee->hasAuthOnShop($order->id_shop)
            && in_array((int) $order->id_shop, array_map('intval', Shop::getContextListShopID()), true);
    }

    protected function assignAdminAction(): void
    {
        $controller = 'AdminFlagshipShipping';
        $this->context->smarty->assign('flagshipAdminUrl', $this->context->link->getAdminLink($controller));
        $this->context->smarty->assign('flagshipToken', Tools::getAdminTokenLite($controller));
    }

    public function hookDisplayBackOfficeOrderActions(array $params)
    {
        $id_order = (int) $params['id_order'];
        $order = new Order($id_order);
        if (!$this->canManageOrder($order)) {
            return '';
        }

        $this->assignAdminAction();
        $this->url = Configuration::get('flagship_test_env', null, null, $order->id_shop) ? SMARTSHIP_TEST_WEB_URL : SMARTSHIP_WEB_URL;
        $shipmentId = $this->getShipmentId($id_order);
        $shipmentFlag = is_null($shipmentId) ? 0 : $shipmentId;
        $convertUrl = $this->url."/shipping/$shipmentId/convert";
        $shipmentData = null !== $shipmentId ? $this->getShipment($shipmentId, (int) $order->id_shop) : [];
        
        $this->context->smarty->assign(array(
            'url' => $convertUrl,
            'shipmentFlag' => $shipmentFlag,
            'isDeleted' => $shipmentId !== null && !$shipmentData,
            'isNew' => $shipmentId === null,
            'SMARTSHIP_WEB_URL' => $this->url,
            'orderId' => $id_order,
            'img_dir' => _PS_IMG_DIR_,
            'trackingNumber' => is_string($shipmentData['tracking_number'] ?? null) ? $shipmentData['tracking_number'] : '',
            'trackingUrl' => empty($shipmentData) ? '' : $this->getTrackingUrl($shipmentData)
        ));

        return $this->display(__FILE__, 'flagship.tpl');
    }

    public function saveShipment(Order $order, bool $update): ?int
    {
        if (!$this->canManageOrder($order)) {
            return null;
        }

        $orderId = (int) $order->id;
        $shipmentId = $this->getShipmentId($orderId);
        if ($update !== ($shipmentId !== null)) {
            return null;
        }

        $shopId = (int) $order->id_shop;
        $client = $this->shopClient($shopId);
        $payload = $this->getPayloadForShipment($orderId);
        if (empty($payload['packages']['items'])) {
            return null;
        }

        if ($update) {
            $shipment = $client->updateShipment($shipmentId, $payload);
            return $shipment['id'] ?? null;
        }

        $shipment = $client->prepareShipment($payload);
        if (!$shipment || !$this->updateOrder($shipment['id'], $orderId)) {
            return null;
        }

        return $shipment['id'];
    }

    //do not use return type or argument type
    public function getOrderShippingCost($params, $shipping_cost)
    {
        $controller = Context::getContext()->controller->php_self ?? '';
        if (str_contains($controller, 'order-detail') || !$params->id_address_delivery) {
            return $shipping_cost;
        }

        $address = new Address($params->id_address_delivery);
        if (!$address->id) {
            return false;
        }

        $prices = $this->getCartPrices($params, $address);
        $carrier = new Carrier($this->id_carrier);
        if (!isset($prices[$carrier->name])) {
            return false;
        }

        $subtotal = $prices[$carrier->name];
        $markup = (float) Configuration::get('flagship_markup') / 100;
        $price = $subtotal + $subtotal * $markup + (float) Configuration::get('flagship_fee');
        return is_finite($price) && $price >= 0 ? $price : false;
    }

    protected function getCartPrices(Cart $cart, Address $address): array
    {
        $products = $cart->getProducts();
        $key = $this->quoteCacheKey($cart, $address, $products);

        // PrestaShop's local cache shares a quote across carriers only during this request.
        if (Cache::isStored($key)) {
            return Cache::retrieve($key);
        }

        $rates = $this->fetchRates($address, $products);
        $prices = $this->prepareRates($rates);
        Cache::store($key, $prices);

        return $prices;
    }

    protected function quoteCacheKey(Cart $cart, Address $address, array $products): string
    {
        $destination = array_intersect_key((array) $address, array_flip([
            'id', 'address1', 'address2', 'city', 'postcode', 'id_state', 'id_country', 'company',
        ]));
        $fields = array_flip([
            'id_product', 'id_product_attribute', 'id_customization', 'id_address_delivery',
            'quantity', 'cart_quantity', 'is_virtual', 'width', 'height', 'depth', 'weight', 'name',
        ]);
        $items = array_map(fn($product) => array_intersect_key($product, $fields), $products);
        $inputs = [
            $cart->id_shop, $cart->id, $cart->id_address_delivery, $destination, $items,
            $cart->id_currency ?? null, Configuration::get('flagship_packing_api'),
        ];

        return 'flagshipshipping.quotes.'.hash('sha256', serialize($inputs));
    }

    protected function fetchRates(Address $address, array $products): array
    {
        $payload = $this->getPayload($address, $products);
        if (empty($payload['packages']['items'])) {
            return [];
        }

        return $this->shopClient()->createQuote($payload);
    }

    public function getOrderShippingCostExternal($params) : bool
    {
        return true;
    }

    protected function boxRows(): array
    {
        $query = new DbQuery();
        $query->select('*')->from('flagship_boxes');
        return Db::getInstance()->executeS($query) ?: [];
    }

    public function getShipmentId(int $id_order) : ?int
    {
        $sql = new DbQuery();
        $sql->select('flagship_shipment_id');
        $sql->from('flagship_shipping', 'fs');
        $sql->where('fs.id_order = '.$id_order);
        $shipmentId = Db::getInstance()->executeS($sql);
        if (empty($shipmentId)) {
            return null;
        }

        return $shipmentId[0]['flagship_shipment_id'];
    }

    /**
     * Create the form that will be displayed in the configuration of your module.
     */
    protected function renderForm() : string
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);

        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitflagshipshippingModule';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            .'&configure='.$this->name.'&tab_module='.$this->tab.'&module_name='.$this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = array(
            'fields_value' => $this->getConfigFormValues(), /* Add values for your inputs */
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        );

        return $helper->generateForm([$this->getConfigForm()]);
    }

    protected function renderBoxesForm() : string
    {
        $helper = new HelperForm();

        $helper->show_toolbar = false;
        $helper->table = 'flagship_boxes';
        $helper->module = $this;
        $helper->identifier = 'id_flagship_boxes';
        $helper->submit_action = 'submitFlagshipBox';

        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false)
            .'&configure='.$this->name
            .'&tab_module='.$this->tab
            .'&module_name='.$this->name;

        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $helper->tpl_vars = [
            'fields_value' => [
                'model'      => '',
                'length'     => '',
                'width'      => '',
                'height'     => '',
                'weight'     => '',
                'max_weight' => '',
            ],
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$this->getBoxesForm()]);
    }

    protected function getStoreUnits()
    {
        $units = Configuration::get("PS_DIMENSION_UNIT");
        $units .= ",".Configuration::get("PS_WEIGHT_UNIT");

        return $units;
    }

    protected function getPayloadForShipment(int $orderId) : array
    {
        $from = [
            "name"=>substr(Configuration::get('flagship_name'),0,29),
            "attn"=>substr(Configuration::get('flagship_attn'),0,20),
            "address"=>substr(Configuration::get('flagship_addr'),0,29),
            "suite"=>substr(Configuration::get('flagship_suite'),0,17),
            "city"=>Configuration::get('flagship_city'),
            "country"=>Country::getIsoById(Configuration::get('PS_SHOP_COUNTRY_ID')),
            "state"=> $this->getStateCode(Configuration::get('flagship_state')),
            "postal_code"=>Configuration::get('flagship_postal_code'),
            "phone"=> Configuration::get('flagship_phone'),
            "is_commercial"=>true
        ];

        $order = new Order($orderId);
        $addressTo = new Address($order->id_address_delivery);
        $customer = new Customer($order->id_customer);

        $products = $order->getProductsDetail();

        $name = empty($addressTo->company) ? $addressTo->firstname : $addressTo->company;
        $isCommercial = Configuration::get('flagship_residential') ? false : true;
        $driverInstructions = Configuration::get('flagship_email_on_label') ? $customer->email : '';
        $trackingEmail =  Configuration::get('flagship_tracking_email') ? $customer->email : Configuration::get('PS_SHOP_EMAIL');

        $to = [
            "name"=>substr($name,0,29),
            "attn"=>substr($addressTo->firstname.' '.$addressTo->lastname,0,20),
            "address"=>substr($addressTo->address1,0,29),
            "suite"=>substr($addressTo->address2,0,17),
            "city"=>$addressTo->city,
            "country"=>Country::getIsoById((int)$addressTo->id_country),
            "state"=> $this->getStateCode((int)$addressTo->id_state),
            "postal_code"=>$addressTo->postcode,
            "phone"=> $addressTo->phone,
            "is_commercial"=>$isCommercial
        ];

        $package = $this->getPackages($order);

        $options = [
            "signature_required"=>false,
            "reference"=>substr(substr(Configuration::get('PS_SHOP_NAME'), 0, 17)." Order#".$orderId, 0, 29),
            "driver_instructions"=>substr($driverInstructions,0,29),
            "shipment_tracking_emails"=> $trackingEmail
        ];

        $payment = [
            "payer"=>"F"
        ];

        $payload = [
            'from' => $from,
            'to'  => $to,
            'packages' => $package,
            'options' => $options,
            'payment' => $payment
        ];
        return $payload;
    }

    protected function getTotalWeight(array $products) : float
    {
        $total = 0;
        foreach ($products as $product) {
            $total += $product["weight"]*$product["product_quantity"];
        }
        if ($total<1) {
            $total = 1;
        }

        return $total;
    }

    protected function getWeightUnits() : string
    {
        if (Configuration::get('PS_WEIGHT_UNIT') === 'kg') {
            return 'metric';
        }

        return 'imperial';
    }

    protected function getConfigForm() : array
    {
        $idCountry = Country::getByIso('CA');
        $states = State::getStatesByIdCountry($idCountry);

        return [
            'form' =>
            [
                'legend' =>
                [
                    'title' => $this->l('Settings'),
                    'icon' => 'icon-cogs',
                ],
                'input' => [
                    [
                        'col' => 4,
                        'type' => 'switch',
                        'label' => $this->l('Test Environment'),
                        'desc' =>  $this->l('Use FlagShip\'s test environment. Any shipments made in the test environment will not be shipped.'),
                        'name' => 'flagship_test_env',
                        'values' => [
                            [
                                'id' => 'test_env_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'test_env_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                    ],
                    [
                        'col' => 4,
                        'type' => 'password',
                        'autocomplete' => false,
                        'desc' => Configuration::get('flagship_api_token') ? 'Leave blank to keep the current token.'
                            : $this->l('Enter API Token'),
                        'name' => 'flagship_api_token',
                        'label' => $this->l('API Token'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_markup',
                        'label' => $this->l('Percentage Markup'),
                        'desc' =>  $this->l('This percentage markup will be added to the rate quoted to the customer on your store front.'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'label' => $this->l('Flat Handling Fee'),
                        'name' => 'flagship_fee',
                        'desc' =>  $this->l('This flat fee will be added to the rate quoted to the customer on your store front.'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'switch',
                        'label' => $this->l('Use Packing Api'),
                        'name' => 'flagship_packing_api',
                        'desc' =>  $this->l('If enabled, an algorithm will pack all products in the cart in the boxes provided below.'),
                        'values' => [
                            [
                                'id' => 'packing_api_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'packing_api_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ]
                    ],
                    [
                        'col' => 4,
                        'type' => 'switch',
                        'label' => $this->l('Residential Shipments'),
                        'desc' =>  $this->l('Mark all shipments as residential'),
                        'name' => 'flagship_residential',
                        'values' => [
                            [
                            'id' => 'residential_on',
                            'value' => 1,
                            'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'residential_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ]
                    ],
                    [
                        'col' => 4,
                        'type' => 'switch',
                        'label' => $this->l('Use customer email as tracking'),
                        'desc' =>  $this->l('Select if you want to use customer email as tracking email'),
                        'name' => 'flagship_tracking_email',
                        'values' => [
                            [
                                'id' => 'customer_email_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'customer_email_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ]
                    ],
                    [
                        'col' => 4,
                        'type' => 'switch',
                        'label' => $this->l('Show customer email on shipping label'),
                        'desc' =>  $this->l('Select if you want to show customer email as reference on the shipping label'),
                        'name' => 'flagship_email_on_label',
                        'values' => [
                            [
                                'id' => 'label_email_on',
                                'value' => 1,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'label_email_off',
                                'value' => 0,
                                'label' => $this->l('Disabled'),
                            ],
                        ]
                    ],
                    [
                        'type' => 'html',
                        'name' => 'separator',
                        'html_content' => '<hr><h4>Shipping Address</h4>',
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_postal_code',
                        'label' => $this->l('Shipper Postal Code'),
                        'desc' =>  $this->l('Postal code for shipper'),
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_city',
                        'label' => $this->l('Shipper City'),
                        'desc' =>  $this->l('City for shipper'),
                        'required' => true,
                    ],
                    [
                        'type' => 'select',
                        'name' => 'flagship_state',
                        'label' => $this->l('Shipper Province'),
                        'options' => [
                            'query' => $states,
                            'id' => 'id_state',
                            'name' => 'name',
                        ],
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_attn',
                        'label' => $this->l('Shipper Name'),
                        'desc' =>  $this->l('Name of the person shipping the package'),
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_name',
                        'label' => $this->l('Shipper Company Name'),
                        'desc' =>  $this->l('Company name for shipper'),
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_phone',
                        'label' => $this->l('Shipper Phone'),
                        'desc' =>  $this->l('Phone number for shipper'),
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_phone_ext',
                        'label' => $this->l('Shipper Phone Extension'),
                        'desc' =>  $this->l('Phone extension for shipper'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_addr',
                        'label' => $this->l('Shipper Street Address'),
                        'desc' =>  $this->l('Street address for shipper'),
                        'required' => true,
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'flagship_suite',
                        'label' => $this->l('Shipper Suite'),
                        'desc' =>  $this->l('Suite number for shipper'),
                    ]
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ],
            ],
        ];

    }

    protected function getBoxesForm() : array
    {
        return [
            'form' => [
                'legend' => [
                    'title' => $this->l('Add New Box (Units: '
                                .Configuration::get('PS_DIMENSION_UNIT').','
                                .Configuration::get('PS_WEIGHT_UNIT').')'),
                    'icon' => 'icon-plus-circle'
                ],
                'input' => [
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'model',
                        'label' => $this->l('Box Model'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'length',
                        'label' => $this->l('Length'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'width',
                        'label' => $this->l('Width'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'height',
                        'label' => $this->l('Height'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'weight',
                        'label' => $this->l('Weight'),
                    ],
                    [
                        'col' => 4,
                        'type' => 'text',
                        'name' => 'max_weight',
                        'label' => $this->l('Max Weight'),
                    ]
                ],
                'submit' => [
                    'title' => $this->l('Save'),
                ]
            ]
        ];
    }

    /**
     * Set values for the inputs.
     */
    protected function getConfigFormValues() : array
    {
        return [
            'flagship_test_env' => Configuration::get('flagship_test_env'),
            'flagship_api_token' => '',
            'flagship_markup' => Configuration::get('flagship_markup'),
            'flagship_fee' => Configuration::get('flagship_fee'),
            'flagship_residential' => Configuration::get('flagship_residential'),
            'flagship_email_on_label' => Configuration::get('flagship_email_on_label'),
            'flagship_packing_api' => Configuration::get('flagship_packing_api'),
            'flagship_tracking_email' => Configuration::get('flagship_tracking_email'),
            'flagship_postal_code' => Configuration::get('flagship_postal_code'),
            'flagship_city' => Configuration::get('flagship_city'),
            'flagship_state' => Configuration::get('flagship_state'),
            'flagship_attn' => Configuration::get('flagship_attn'),
            'flagship_name' => Configuration::get('flagship_name'),
            'flagship_phone' => Configuration::get('flagship_phone'),
            'flagship_phone_ext' => Configuration::get('flagship_phone_ext'),
            'flagship_addr' => Configuration::get('flagship_addr'),
            'flagship_suite' => Configuration::get('flagship_suite'),
        ];
    }

    protected function processForms(): string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            return '';
        }

        try {
            return $this->saveSubmission($_POST);
        } catch (InvalidArgumentException $error) {
            return $this->displayError($this->l($error->getMessage()));
        }
    }

    protected function saveSubmission(array $input): string
    {
        if (isset($input['submitFlagshipBox'])) {
            $box = FlagshipInputs::box($input);
            $box['model'] = pSQL($box['model']);
            return Db::getInstance()->insert('flagship_boxes', $box)
                ? $this->displayConfirmation($this->l('Box added.'))
                : $this->displayError($this->l('Unable to save the box.'));
        }

        if (!isset($input['submitflagshipshippingModule'])) {
            return '';
        }

        $states = State::getStatesByIdCountry(Country::getByIso('CA'));
        $settings = FlagshipInputs::settings($input, array_column($states, 'id_state'));
        return $this->saveSettings($settings, $input['flagship_api_token'] ?? '');
    }

    protected function saveSettings(array $settings, $replacement): string
    {
        $test = (bool) $settings['flagship_test_env'];
        $changed = $test !== (bool) Configuration::get('flagship_test_env');
        if (!is_string($replacement) || ($changed && $replacement === '')) {
            return $this->displayError($this->l('Enter the API token for the selected environment.'));
        }

        $token = $replacement === '' ? FlagshipCredentials::read() : $replacement;
        if ($token === '') {
            return $this->displayError($this->l('Enter the API token. No readable saved token is available.'));
        }

        $client = $this->apiClient($token, $test);
        if (!$client->validateToken()) {
            return $this->displayError($this->l('Could not validate the API token. No settings were saved.'));
        }

        $firstSetup = !Configuration::get('flagship_api_token');
        $services = $firstSetup ? $client->getAvailableServices() : [];
        if ($firstSetup && !$services) {
            return $this->displayError($this->l('Could not load FlagShip services. No settings were saved.'));
        }

        try {
            $settings['flagship_api_token'] = FlagshipCredentials::encrypt($token, $test);
        } catch (RuntimeException $error) {
            return $this->displayError($this->l('Cannot protect credentials. Check PHP OpenSSL, AES-256-GCM support and the shop secret.'));
        }

        if (!$this->writeSettings($settings)) {
            return $this->displayError($this->l('Could not save all settings. Review the configuration and retry.'));
        }
        if ($firstSetup) {
            $this->prepareCarriers($services);
        }

        return $this->displayConfirmation($this->l('FlagShip settings saved.'));
    }

    protected function writeSettings(array $settings): bool
    {
        $saved = true;
        foreach ($settings as $name => $value) {
            $saved = $saved && Configuration::updateValue($name, $value);
        }

        return $saved;
    }

    protected function apiClient(string $token, bool $test): FlagshipApiClient
    {
        return new FlagshipApiClient($token, $test ? SMARTSHIP_TEST_API_URL : SMARTSHIP_API_URL);
    }

    protected function prepareCarriers(array $groups): void
    {
        foreach ($groups as $courier => $services) {
            $this->addServices((string) $courier, $services);
        }
    }

    protected function addServices(string $courier, array $services): void
    {
        foreach ($services as $service) {
            $this->configureCarrier($this->addCarrier($courier, $service));
        }
    }

    protected function configureCarrier($carrier): void
    {
        if (!$carrier) {
            return;
        }

        $this->addZones($carrier);
        $this->addGroups($carrier);
        $this->addRanges($carrier);
    }

    protected function shopClient(?int $shopId = null): FlagshipApiClient
    {
        $test = Configuration::get('flagship_test_env', null, null, $shopId);
        return $this->apiClient(FlagshipCredentials::read($shopId), (bool) $test);
    }

    protected function prepareRates(array $rates): array
    {
        $prices = [];
        foreach (array_filter($rates, [$this, 'hasValidPrice']) as $rate) {
            $service = $rate['service'];
            $prefix = ($service['courier_name'] ?? '') === 'FedEx' ? 'FedEx ' : '';
            $carrier = $prefix.$service['courier_desc'];
            $subtotal = (float) $rate['price']['subtotal'];
            $prices[$carrier] = min($prices[$carrier] ?? $subtotal, $subtotal);
        }

        return $prices;
    }

    protected function hasValidPrice($rate): bool
    {
        $name = $rate['service']['courier_desc'] ?? '';
        $subtotal = $rate['price']['subtotal'] ?? null;

        return is_string($name) && $name !== ''
            && is_numeric($subtotal) && is_finite((float) $subtotal) && $subtotal >= 0;
    }

    protected function getCourierImage(
        $availableService,
        string $courier,
        string $img
    ) : string 
    {
        if (stripos($availableService['courier_description'], $courier) === 0) {
            return Tools::strtolower($courier);
        }
        return $img;
    }

    protected function addCarrier($courier, $availableService) //Mixed return type
    {
        $carrier = new Carrier();
        $carrier->name = $this->l($availableService['courier_description']);
        $carrier->is_module = true;
        $carrier->active = 1;
        $carrier->range_behavior = 1;
        $carrier->need_range = 1;
        $carrier->shipping_external = true;
        $carrier->range_behavior = 0;
        $carrier->external_module_name = $this->name;
        $carrier->shipping_method = 2;
        $img = $courier;
        
        foreach (Language::getLanguages() as $lang) {
            $carrier->delay[$lang['id_lang']] = $this->l('Contact FlagShip');
        }

        if ($carrier->add() == true) {
            @copy(dirname(__FILE__).'/views/img/'.$img.'.png', _PS_SHIP_IMG_DIR_.'/'.(int)$carrier->id.'.jpg');
            Configuration::updateValue($this->name, (int)$carrier->id);
            $this->id_carrier = (int)$carrier->id;

            return $carrier;
        }

        return false;
    }

    protected function addGroups(Carrier $carrier) : int
    {
        $groups_ids = array();
        $groups = Group::getGroups(Context::getContext()->language->id);
        foreach ($groups as $group) {
            $groups_ids[] = $group['id_group'];
        }
        $carrier->setGroups($groups_ids);
        
        return 0;
    }

    protected function addRanges(Carrier $carrier) : int
    {
        $range_price = new RangePrice();
        $range_price->id_carrier = $carrier->id;
        $range_price->delimiter1 = '0';
        $range_price->delimiter2 = '10000';
        $range_price->add();

        $range_weight = new RangeWeight();
        $range_weight->id_carrier = $carrier->id;
        $range_weight->delimiter1 = '0';
        $range_weight->delimiter2 = '10000';
        $range_weight->add();

        return 0;
    }

    protected function addZones(Carrier $carrier) : int
    {
        $zones = Zone::getZones();
        foreach ($zones as $zone) {
            $carrier->addZone($zone['id_zone']);
        }

        return 0;
    }

    protected function getStateCode(int $code) : string
    {
        if ($code == 0) {
            return 'QC';
        }
        $sql = new DbQuery();
        $sql->select('iso_code');
        $sql->from('state', 's');
        $sql->where('s.id_state = '.$code);

        return Db::getInstance()->executeS($sql)[0]['iso_code'];
    }

    protected function getPayload(Address $address, array $products) : array
    {
        $from = [
            "city" => Configuration::get('flagship_city'),
            "country" => Country::getIsoById(Configuration::get('PS_SHOP_COUNTRY_ID')),
            "state" =>  $this->getStateCode(Configuration::get('flagship_state')),
            "postal_code" => Configuration::get('flagship_postal_code'),
            "is_commercial" => true
        ];
        $to = [
            "city" => $address->city,
            "country" => Country::getIsoById($address->id_country),
            "state" =>  $this->getStateCode($address->id_state),
            "postal_code" => $address->postcode,
            "is_commercial" => Configuration::get('flagship_residential') ? false : true
        ];
        $packages = $this->getPackages(null, $products);

        $payment = [
            "payer" => "F"
        ];
        $options = [
            "address_correction" => true
        ];
        $payload = [
            "from" => $from,
            "to" => $to,
            "packages" => $packages,
            "payment" => $payment,
            "options" => $options
        ];

        return $payload;
    }

    protected function getBoxes() : array
    {
        $query = new DbQuery();
        $query->select('model,length,width,height,weight,max_weight')->from('flagship_boxes');
        $rows = Db::getInstance()->executeS($query);
        $boxes = [];
        foreach ($rows as $row) {
            $boxes[] = [
                "box_model" => $row["model"],
                "length" => ceil($this->getDimension($row["length"])),
                "width" => ceil($this->getDimension($row["width"])),
                "height" => ceil($this->getDimension($row["height"])),
                "weight" => $this->getWeight($row["weight"]),
                "max_weight" => $this->getWeight($row["max_weight"])
            ];
        }

        return $boxes;
    }

    protected function getPackages($order, array $products = []) : array
    {
        if ($order !== null) {
            $products = $order->getProductsDetail();
        }
        $packages = [];
        $items = [];
        $boxes = $this->getBoxes();

        foreach ($products as $product) {
            if($product['is_virtual']) continue;
            $items = $this->getItemsByQty($product, $order, $items);
        }

        //use items as they are if boxes are not set
        if(!Configuration::get('flagship_packing_api') || count($boxes) == 0) { 
            $temp = $items;

            return [
                'items' => $temp,
                "units" => "imperial",
                "type"  => "package",
                "content" => "goods"
            ];
        }

        $flagship = $this->shopClient($order ? (int) $order->id_shop : null);
        $packingPayload = [
            'items' => $items,
            'boxes' => $boxes,
            'units' => "imperial"
        ];

        $packings = $flagship->packingRequest($packingPayload);
        if (!$packings) {
            return [];
        }
        $packedItems = $this->getPackedItems($packings['packages']);
        $packages = [
            "items" => $packedItems,
            "units" => "imperial",
            "type"  => "package",
            "content" => "goods"
        ];

        return $packages;
        
    }

    protected function getPackedItems($packings) : array
    {
        $packedItems = [];

        foreach ($packings as $packing) {
            $packedItems[] = [
                'length' => $packing['length'],
                'width' => $packing['width'],
                'height' => $packing['height'],
                'weight' => max($packing['weight'],1),
                'description' => $packing['box_model']
            ];
        }

        return $packedItems;
    }

    protected function getItemsByQty($product, $order, $items) : array
    {
        $qty = is_null($order) ? $product["quantity"] : $product["product_quantity"];
        for ($i=0; $i < $qty; $i++) {
            $items[] = [
                "width"  => $this->getDimension($product["width"]),
                "height" => $this->getDimension($product["height"]),
                "length" => $this->getDimension($product["depth"]),
                "weight" => $this->getWeight($product["weight"]),
                "description"=>is_null($order) ? $product["name"] : $product["product_name"]
            ];
        }

        return $items;
    }

    protected function getDimension($dimension)
    {
        if(Configuration::get('PS_DIMENSION_UNIT') === 'cm') {
            $cmInches = 0.393701;
            $dimension  = $dimension * $cmInches;
        }
        if(!Configuration::get('flagship_packing_api') || 0 == $dimension ) {
            $dimension = max(ceil($dimension),1);
        }

        return $dimension;
    }

    protected function getWeight($weight)
    {
        if(Configuration::get('PS_WEIGHT_UNIT') === 'kg') {
            $kgLbs = 2.20462;
            $weight = $weight * $kgLbs;
        }

        if(!Configuration::get('flagship_packing_api') || 0 == $weight) {
            $weight = max(ceil($weight),1);
        }

        return $weight;
    }

    protected function updateOrder(int $shipmentId, int $orderId) : bool
    {
        $data = [
            "id_order" => $orderId,
            "flagship_shipment_id" => $shipmentId
        ];

        return Db::getInstance()->insert('flagship_shipping', $data);
    }

    protected function getShipment(int $shipmentId, int $shopId): array
    {
        $client = $this->shopClient($shopId);
        return $client->getShipmentById($shipmentId);
    }

    protected function getTrackingUrl($shipment) : string {
        $courier = $shipment['service']['courier_name'] ?? '';
        $trackingNumber = $shipment['tracking_number'] ?? '';
        if (!is_string($trackingNumber) || !is_string($courier)) {
            return '';
        }
        $trackingNumber = rawurlencode($trackingNumber);
        switch ($courier) {
            case 'purolator':
                $url = 'https://eshiponline.purolator.com/ShipOnline/Public/Track/TrackingDetails.aspx?pup=Y&pin='.$trackingNumber.'&lang=E';
                break;
            case 'ups':
                $url = 'https://wwwapps.ups.com/WebTracking/track?HTMLVersion=5.0&loc=en_CA&Requester=UPSHome&trackNums='.$trackingNumber.'&track.x=Track';
                break;
            case 'gls':
                $url = "https://gls-group.com/CA/en/send-and-receive/track-a-shipment/?match=$trackingNumber";
                break;
            case 'dhl':
                $url = 'https://www.dhl.com/en/express/tracking.html?AWB='.$trackingNumber.'&brand=DHL';
                break;
            case 'fedex':
                $url = 'https://www.fedex.com/Tracking?ascend_header=1&clienttype=dotcomreg&track=y&cntry_code=ca_english&language=english&tracknumbers='.$trackingNumber.'&action=1&language=null&cntry_code=ca_english';
                break;
            case 'canpar':
                $url = 'https://www.canpar.com/en/track/TrackingAction.do?reference='.$trackingNumber.'&locale=en';
                break;
            case 'nationex':
                $url = 'https://www.nationex.com/en/track/tracking-report/?tracking[]='.$trackingNumber;
                break;
            case 'canadapost':
                $url = 'https://www.canadapost-postescanada.ca/track-reperage/en#/details/'.$trackingNumber;
                break;
            default:
                $url = "https://www.flagshipcompany.com/log-in/";
                break;
        }
        
        return $url;
    }

}
