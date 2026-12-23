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
