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
        {foreach $boxes as $box}
            <div class="flagship-box">
                <button type="button" class="btn btn-default delete" data-box-id="{$box.id|escape:'html':'UTF-8'}" title="Delete box">
                    <i class="icon icon-trash"></i>
                </button>
                <strong>{$box.model|escape:'html':'UTF-8'}</strong>
                {$box.length|escape:'html':'UTF-8'} x {$box.width|escape:'html':'UTF-8'} x {$box.height|escape:'html':'UTF-8'}
                Weight {$box.weight|escape:'html':'UTF-8'}
                Max weight {$box.max_weight|escape:'html':'UTF-8'}
            </div>
        {foreachelse}
            No boxes set
        {/foreach}
    </div>
</div>
<script>
$(document).on('click', '#flagship-boxes .delete', function(event) {
    event.preventDefault();
    var row = $(this).closest('.flagship-box');
    $.post("{$flagshipAdminUrl|escape:'javascript'}", {
        ajax: 1,
        action: 'deleteBox',
        token: "{$flagshipToken|escape:'javascript'}",
        box_id: $(this).data('box-id')
    }, 'json').done(function(response) {
        if (response.deleted) {
            row.remove();
        }
        if (!$('#flagship-boxes .flagship-box').length) {
            $('#flagship-boxes').text('No boxes set');
        }
    }).fail(function() {
        alert('Unable to delete this box.');
    });
});
</script>
