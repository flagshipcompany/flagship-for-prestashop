<?php
require __DIR__.'/bootstrap.php';

class Order
{
    public int $id_shop = 1;
    public function __construct(public int $id) {}
}

class Validate
{
    public static function isLoadedObject($order) { return $order->id > 0; }
}

class Profile
{
    public static function getProfileAccess($profile, $tab)
    {
        return ['edit' => $profile === 1 && $tab === 'AdminOrders'];
    }
}

class Tab
{
    public static function getIdFromClassName($name) { return $name; }
}

class Shop
{
    public static array $scope = [1];
    public static function getContextListShopID() { return self::$scope; }
}

class Employee
{
    public bool $loggedIn = true;
    public int $id_profile = 1;
    public function isLoggedBack() { return $this->loggedIn; }
    public function hasAuthOnShop($shop) { return $shop === 1; }
}

class ModuleAdminController
{
    public object $module;
    public object $context;
    public bool $ajax = true;
    public bool $validToken = true;

    public function checkToken() { return $this->validToken; }
}

require_once dirname(__DIR__).'/controllers/admin/AdminFlagshipShippingController.php';

class TestController extends AdminFlagshipShippingController
{
    protected function reject(int $status): void
    {
        throw new RuntimeException('Denied', $status);
    }

    public function status(): int
    {
        try {
            $this->postProcess();
        } catch (RuntimeException $error) {
            return $error->getCode();
        }

        throw new RuntimeException('Expected rejection');
    }
}

class AdminModule extends FlagshipShipping
{
    public ?int $savedId = null;
    public StubClient $client;

    public function __construct()
    {
        $this->client = new StubClient('fixture', SMARTSHIP_TEST_API_URL);
        $this->context = (object) ['employee' => new Employee()];
    }

    public function getShipmentId(int $id_order): ?int { return $this->savedId; }
    protected function shopClient(?int $shopId = null): FlagshipApiClient { return $this->client; }
    protected function getPayloadForShipment(int $orderId): array
    {
        return ['packages' => ['items' => [['weight' => 1]]]];
    }

    protected function updateOrder(int $shipmentId, int $orderId): bool
    {
        $this->savedId = $shipmentId;
        return true;
    }
}

$controller = new TestController();
$module = new AdminModule();
$controller->module = $module;
$controller->context = $module->context;
$employee = $module->context->employee;
$order = new Order(1);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_POST = ['action' => 'deleteBox', 'box_id' => '1'];
expectSame(403, $controller->status(), 'Box deletion requires configure permission');
$module->configure = true;
expectSame(true, $module->canConfigure(), 'Authorized employee may configure module');
$employee->loggedIn = false;
expectSame(403, $controller->status(), 'Signed-out employee denied');
expectSame(false, $module->canConfigure(), 'Signed-out user cannot change configuration');
$employee->loggedIn = true;
$controller->validToken = false;
expectSame(403, $controller->status(), 'Invalid admin token denied');
$controller->validToken = true;
$_SERVER['REQUEST_METHOD'] = 'GET';
expectSame(405, $controller->status(), 'Read-only request cannot mutate data');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['box_id'] = '0';
expectSame(400, $controller->status(), 'Positive box ID required');
$_POST = ['action' => 'prepare', 'order_id' => '1'];
$employee->id_profile = 2;
expectSame(403, $controller->status(), 'Order edit permission required');
$employee->id_profile = 1;
expectSame(true, $module->canManageOrder($order), 'Order editor in authorized shop allowed');
Shop::$scope = [2];
expectSame(403, $controller->status(), 'Outside current shop scope denied');
$order->id_shop = 2;
expectSame(false, $module->canManageOrder($order), 'Shop permission required even in current scope');

Shop::$scope = [1];
$order->id_shop = 1;
$module->client->responses = [[201, '{"content":{"id":72}}'], [200, '{"content":{"id":72}}']];
expectSame(null, $module->saveShipment($order, true), 'An update requires an existing shipment');
expectSame(72, $module->saveShipment($order, false), 'Authorized shipment preparation saves the ID');
expectSame(null, $module->saveShipment($order, false), 'Existing shipment cannot be prepared twice');
expectSame(72, $module->saveShipment($order, true), 'Authorized update uses the stored shipment');
expectSame(SMARTSHIP_TEST_API_URL.'/ship/shipments/72', $module->client->requests[1][CURLOPT_URL], 'Update sent to the correct shipment');
