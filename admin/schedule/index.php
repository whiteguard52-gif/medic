<?php

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/header.php');

$APPLICATION->SetTitle('Управление расписанием врача');

$APPLICATION->IncludeComponent(
    'vit:doctor.schedule.admin',
    '.default',
    [
        'HORIZON_DAYS' => 90,
    ]
);

require($_SERVER['DOCUMENT_ROOT'] . '/bitrix/footer.php');
