<?php

namespace Vit\Doctor\ORM;

use Bitrix\Iblock\Elements\ElementVdaddressesTable;
use Bitrix\Iblock\Elements\ElementVddoctorsTable;
use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\BooleanField;
use Bitrix\Main\ORM\Fields\DateField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\Relations\Reference;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Query\Join;

final class ScheduleExceptionTable extends DataManager
{
    public static function getTableName(): string
    {
        return 'vd_schedule_exception';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new IntegerField('DOCTOR_ID'))
                ->configureRequired(),

            new Reference(
                'DOCTOR',
                ElementVddoctorsTable::class,
                Join::on('this.DOCTOR_ID', 'ref.ID')
            ),

            (new IntegerField('ADDRESS_ID'))
                ->configureRequired(),

            new Reference(
                'ADDRESS',
                ElementVdaddressesTable::class,
                Join::on('this.ADDRESS_ID', 'ref.ID')
            ),

            (new DateField('DATE_VALUE'))
                ->configureRequired(),

            (new BooleanField('IS_WORKING'))
                ->configureValues('N', 'Y')
                ->configureDefaultValue('N'),

            (new StringField('TIME_FROM'))
                ->configureSize(8),

            (new StringField('TIME_TO'))
                ->configureSize(8),
        ];
    }
}
