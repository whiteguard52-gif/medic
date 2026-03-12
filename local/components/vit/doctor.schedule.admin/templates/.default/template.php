<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}
?>

<div class="vc-section vc-schedule-admin-page">
    <div class="vc-center">
        <div class="vc-section__header">
            <div class="vc-section__title">Управление расписанием</div>
        </div>

        <?php if (!$arResult['HAS_ACCESS']) { ?>
            <div class="vc-schedule-admin-page__error">
                Недостаточно прав для управления расписанием.
            </div>
        <?php } else { ?>
            <div
                id="schedule-admin-component"
                data-component-name="<?= htmlspecialcharsbx($component->getName()) ?>"
                data-signed-parameters="<?= htmlspecialcharsbx($this->getComponent()->getSignedParameters()) ?>"
            ></div>
        <?php } ?>
    </div>
</div>
