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

<div class="panel">
	<div class = "panel-heading"><i class="icon icon-archive"></i> Boxes (Units: {$units|escape:'htmlall':'UTF-8'})</div>
	<div class="panel-body" id="flagship-boxes">
    	{$boxes}
    </div>
</div>
<script>
$(document).on('click', '#flagship-boxes .delete', function(event) {
    event.preventDefault();
    $.post("{$flagshipAdminUrl|escape:'javascript'}", {
        ajax: 1,
        action: 'deleteBox',
        token: "{$flagshipToken|escape:'javascript'}",
        box_id: $(this).parent().attr('id')
    }).done(function(response) {
        $('#flagship-boxes').html(response);
    }).fail(function() {
        alert('Unable to delete this box.');
    });
});
</script>
