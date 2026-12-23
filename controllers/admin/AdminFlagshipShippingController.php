<?php
/**
* 2007-2015 PrestaShop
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
*  @author PrestaShop SA <contact@prestashop.com>
*  @copyright  2007-2015 PrestaShop SA
*  @license    http://opensource.org/licenses/afl-3.0.php  Academic Free License (AFL 3.0)
*  International Registred Trademark & Property of PrestaShop SA
*/

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminFlagshipShippingController extends ModuleAdminController
{
    public function postProcess()
    {
        $employee = $this->context->employee;
        if (!$employee || !$employee->isLoggedBack() || !$this->module->active) {
            $this->reject(403);
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->ajax) {
            $this->reject(405);
        }

        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'XMLHttpRequest' || !$this->checkToken()) {
            $this->reject(403);
        }

        $action = $_POST['action'] ?? '';
        if ($action === 'deleteBox') {
            exit($this->deleteBox());
        }

        if (!in_array($action, ['prepare', 'update'], true)) {
            $this->reject(400);
        }

        exit($this->processShipment($action));
    }

    protected function reject(int $status): void
    {
        http_response_code($status);
        exit;
    }

    protected function positiveId(string $field): int
    {
        $id = filter_var($_POST[$field] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            $this->reject(400);
        }

        return $id;
    }

    protected function deleteBox(): string
    {
        if (!$this->module->getPermission('configure')) {
            $this->reject(403);
        }

        $id = $this->positiveId('box_id');
        if (!Db::getInstance()->delete('flagship_boxes', 'id = '.$id)) {
            $this->reject(500);
        }

        return '<div class="alert alert-success">Box deleted.</div>'.$this->module->getBoxesString();
    }

    protected function processShipment(string $action): string
    {
        $employee = $this->context->employee;
        $rights = Profile::getProfileAccess($employee->id_profile, Tab::getIdFromClassName('AdminOrders'));
        if (empty($rights['edit'])) {
            $this->reject(403);
        }

        $orderId = $this->positiveId('order_id');
        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order) || !$employee->hasAuthOnShop($order->id_shop)) {
            $this->reject(404);
        }

        if (!in_array((int) $order->id_shop, Shop::getContextListShopID(), false)) {
            $this->reject(403);
        }

        $token = Configuration::get('flagship_api_token', null, null, $order->id_shop);
        if ($action === 'prepare') {
            return $this->module->prepareShipment($token, $orderId);
        }

        $shipmentId = $this->module->getShipmentId($orderId);
        if (!$shipmentId) {
            $this->reject(409);
        }

        return $this->module->updateShipment($token, $orderId, $shipmentId);
    }
}
