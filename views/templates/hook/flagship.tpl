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
{if $isDeleted}
    <p>Shipment cannot be retrieved. Please visit your FlagShip dashboard</p>
{elseif !empty($trackingNumber)}
    Tracking Number: {$trackingNumber|escape:'htmlall':'UTF-8'}
    <br/>
    <a class="btn btn-default shipmentLink" href="{$trackingUrl|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">
        Track your shipment
    </a>
{else}
    <style>
        #send_to_flagship,
        #flagship-shipment:not([hidden]) {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 4px 10px;
            width: fit-content;
            max-width: 100%;
            margin: 12px 0;
            padding: 10px 14px;
            border-left: 4px solid #007c91;
            border-radius: 4px;
            background: #eaf7fa;
            color: #173b48;
            font-size: 18px;
            line-height: 1.4;
        }
        #send_to_flagship {
            align-items: center;
            justify-content: center;
            border: 1px solid #8ac9d3;
            border-left: 4px solid #007c91;
            color: #00647a;
            font-weight: 700;
            white-space: normal;
            cursor: pointer;
        }
        #send_to_flagship:hover:not(:disabled) {
            background: #d4eff4;
            border-color: #007c91;
            color: #003e50;
        }
        #send_to_flagship:focus-visible {
            outline: 2px solid #00647a;
            outline-offset: 3px;
        }
        #send_to_flagship:disabled {
            opacity: .7;
            cursor: progress;
        }
        #flagship-shipment .shipmentLink {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 20px;
            font-weight: 700;
            color: #00647a;
        }
        #flagship-shipment .flagship-number {
            text-decoration: underline;
            text-underline-offset: 3px;
        }
        #flagship-shipment .shipmentLink:hover,
        #flagship-shipment .shipmentLink:focus {
            color: #003e50;
        }
    </style>
    <div id="flagship-shipment" role="status"{if $isNew} hidden{/if}>
        <strong>FlagShip Shipment:</strong>
        <a class="shipmentLink" {if !$isNew}href="{$url|escape:'html':'UTF-8'}"{/if}
           target="_blank" rel="noopener noreferrer"
           title="You can confirm or modify your shipment by clicking on this link.">
            <span class="flagship-number">{if !$isNew}{$shipmentFlag|escape:'html':'UTF-8'}{/if}</span>
            <svg width="17" height="17" viewBox="0 0 16 16" fill="none" stroke="currentColor"
                 stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                 role="img" aria-label="Opens in a new tab">
                <path d="M6 3H2v11h11v-4M9 2h5v5M14 2L7 9"/>
            </svg>
        </a>
    </div>
{/if}
{if $isNew}
<button type="button" id="send_to_flagship">
    <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M4 17H2V5h12v12H8m6-9h4l4 5v4h-2m-4 0h-2m0-4h8"/>
        <circle cx="6" cy="17" r="2.2"/>
        <circle cx="18" cy="17" r="2.2"/>
    </svg>
    <span>Send To FlagShip</span>
</button>
<div id="flagship-response" role="alert"></div>
<script>
$('#send_to_flagship').on('click', function() {
    var button = $(this);
    button.prop('disabled', true).find('span').text('Sending...');
    $('#flagship-response').empty();
    $.post("{$flagshipAdminUrl|escape:'javascript'}", {
        ajax: 1,
        token: "{$flagshipToken|escape:'javascript'}",
        order_id: "{$orderId|escape:'javascript'}",
        action: 'prepare'
    }, 'json').done(function(response) {
        var shipment = $('#flagship-shipment');
        var url = "{$SMARTSHIP_WEB_URL|escape:'javascript'}/shipping/" + encodeURIComponent(response.shipmentId) + "/convert";
        shipment.find('.shipmentLink').attr('href', url);
        shipment.find('.flagship-number').text(response.shipmentId);
        shipment.prop('hidden', false);
        button.remove();
        shipment.find('.shipmentLink').trigger('focus');
    }).fail(function() {
        $('#flagship-response').text('Unable to save this shipment.');
        button.prop('disabled', false).find('span').text('Send To FlagShip');
    });
});
</script>
{/if}
