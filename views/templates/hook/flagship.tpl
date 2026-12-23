{*
* FlagShip Courier Solutions
*
* NOTICE OF LICENSE
*
* This source file is subject to The MIT License
* that is bundled with this package in the file LICENSE.txt.
* It is also available through the world-wide-web at this URL:
* http://opensource.org/licenses/afl-3.0.php
* If you did not receive a copy of the license and are unable to
* obtain it through the world-wide-web, please send an email
* to support@flagshipcompany.com so we can send you a copy immediately.
*
* DISCLAIMER
*
* Do not edit or add to this file if you wish to upgrade PrestaShop to newer
* versions in the future. If you wish to customize PrestaShop for your
* needs please refer to http://www.prestashop.com for more information.
*
*  @author FlagShip Courier Solutions <support@flagshipcompany.com>
*  @copyright  FlagShip Courier Solutions
*  @license    https://opensource.org/licenses/MIT
*
*}
{if $isNew}
	<a href="#" class="btn btn-default send_to_flagship" id="send_to_flagship"><i class="icon-truck"></i>Send To FlagShip</a>
{elseif $isDeleted}
	<p>Shipment cannot be retrieved. Please visit your FlagShip dashboard</p>
{else}
	<div>
	{if $shipmentFlag}
		{if !empty($trackingNumber) }
			Tracking Number: {$trackingNumber|escape:'htmlall':'UTF-8'}
			<br/>
			<a class="btn btn-default" href="{$trackingUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer" class="shipmentLink">
				Track your shipment
			</a>
		{else}
		<span class="success font-weight-bold">FlagShip Shipment: </span>
		<a href="{$url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer" class="shipmentLink">
		{$shipmentFlag|escape:'htmlall':'UTF-8'}
		</a>
		<br/>
		<a class="btn btn-default send_to_flagship" id="update_shipment">Update Shipment</a>
		<a class="btn btn-default convert" id="convert_shipment" href="{$url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">Convert Shipment</a>
		{/if}
	{else}
		
	{/if}
	</div>
{/if}
<div id="flagship-response"></div>
<script>
$(document).on('click', '.send_to_flagship', function(event) {
    event.preventDefault();
    var button = $(this);
    if (button.hasClass('disabled')) {
        return;
    }
    button.addClass('disabled');
    $.post("{$flagshipAdminUrl|escape:'javascript'}", {
        ajax: 1,
        token: "{$flagshipToken|escape:'javascript'}",
        order_id: "{$orderId|escape:'javascript'}",
        action: this.id === 'update_shipment' ? 'update' : 'prepare'
    }, 'json').done(function(response) {
        var message = button.is('#update_shipment') ? 'Updated shipment ' : 'Prepared shipment ';
        $('#flagship-response').text(message + response.shipmentId);
        $('#send_to_flagship').hide();
    }).fail(function() {
        $('#flagship-response').text('Unable to save this shipment.');
    }).always(function() {
        button.removeClass('disabled');
    });
});
</script>
