<?php
// Supply the path to an installed PrestaShop root. Only the Smarty library is loaded.
if (PHP_SAPI !== 'cli') {
    exit;
}
require $argv[1].'/vendor/smarty/smarty/libs/Smarty.class.php';
$smarty = new Smarty();
$smarty->setCompileDir(sys_get_temp_dir());
$smarty->setTemplateDir(dirname(__DIR__).'/views/templates');
$smarty->force_compile = true;
$smarty->assign([
    'flagshipAdminUrl' => 'https://example.invalid/',
    'flagshipToken' => 'fixture',
    'units' => 'cm',
    'boxes' => [[
        'id' => 2, 'model' => 'Box <sample>', 'length' => 1, 'width' => 2,
        'height' => 3, 'weight' => 4, 'max_weight' => 5,
    ]],
    'isNew' => false, 'isDeleted' => false, 'shipmentFlag' => 12, 'orderId' => 10,
    'trackingNumber' => 'Item <test>', 'trackingUrl' => 'https://example.invalid/?a=1&b=2',
]);

function checkTemplate(Smarty $smarty, string $template, string $expected): void
{
    $html = $smarty->fetch($template);
    if (!str_contains($html, $expected) || str_contains($html, '.html(response)')) {
        throw new RuntimeException("Unexpected output from $template");
    }
    echo "PASS $template escaped output\n";
}

checkTemplate($smarty, 'admin/boxes.tpl', 'Box &lt;sample&gt;');
checkTemplate($smarty, 'hook/flagship.tpl', 'Item &lt;test&gt;');

$smarty->assign([
    'trackingNumber' => '',
    'url' => 'https://example.invalid/shipping/12/convert',
    'SMARTSHIP_WEB_URL' => 'https://example.invalid',
]);
$prepared = $smarty->fetch('hook/flagship.tpl');
$expected = [
    '<strong>FlagShip Shipment:</strong>',
    'href="https://example.invalid/shipping/12/convert"',
    'target="_blank"',
    'rel="noopener noreferrer"',
    'You can confirm or modify your shipment by clicking on this link.',
    'Opens in a new tab',
];
$missing = array_filter($expected, fn($part) => !str_contains($prepared, $part));
if ($missing) {
    throw new RuntimeException('Missing shipment link details: '.implode(', ', $missing));
}
echo "PASS prepared shipment link and tooltip\n";

$smarty->assign('isNew', true);
$new = $smarty->fetch('hook/flagship.tpl');
if (!str_contains($new, 'Send To FlagShip') || str_contains($prepared, 'Send To FlagShip')) {
    throw new RuntimeException('Send button should only appear before preparation');
}
if (preg_match('/Prepared shipment|Update Shipment|Convert Shipment/i', $new.$prepared)) {
    throw new RuntimeException('Obsolete shipment controls or message rendered');
}
echo "PASS shipment controls match order state\n";
