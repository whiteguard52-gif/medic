<?php

namespace Vit\Doctor;

use Bitrix\Iblock\Elements\ElementVddoctorsTable;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\Date;
use Bitrix\Main\Type\DateTime;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use Vit\Doctor\ORM\ScheduleExceptionTable;
use Vit\Doctor\ORM\ScheduleTable;
use Vit\Doctor\ORM\ScheduleWeekTable;

Loader::includeModule('iblock');

final class Schedule
{
    public const DEFAULT_SLOT_DURATION = 1800;
    public const DEFAULT_HORIZON_DAYS = 60;

    private const DEFAULT_TIME_FROM = '09:00:00';
    private const DEFAULT_TIME_TO = '18:00:00';

    private const WEEKDAY_LABELS = [
        1 => 'Понедельник',
        2 => 'Вторник',
        3 => 'Среда',
        4 => 'Четверг',
        5 => 'Пятница',
        6 => 'Суббота',
        7 => 'Воскресенье',
    ];

    /**
     * Создает недостающие ORM-таблицы для управления расписанием.
     */
    public static function ensureSchema(): void
    {
        $connection = Application::getConnection();
        $entities = [
            ScheduleWeekTable::class,
            ScheduleExceptionTable::class,
        ];

        foreach ($entities as $entityClass) {
            if (!$connection->isTableExists($entityClass::getTableName())) {
                $entityClass::getEntity()->createDbTable();
            }
        }
    }

    /**
     * Возвращает список активных врачей и доступных им филиалов.
     */
    public static function getDoctors(): array
    {
        self::ensureSchema();

        $doctorsIblockId = (int)Helper::getIblockIdByCode('vd-doctors');
        $addressesIblockId = (int)Helper::getIblockIdByCode('vd-addresses');
        if ($doctorsIblockId <= 0 || $addressesIblockId <= 0) {
            return [];
        }

        $result = [];
        $doctorIds = [];
        $addressIds = [];
        $doctors = \CIBlockElement::GetList(
            ['SORT' => 'ASC', 'NAME' => 'ASC'],
            ['IBLOCK_ID' => $doctorsIblockId, 'ACTIVE' => 'Y'],
            false,
            false,
            ['ID', 'NAME']
        );

        while ($doctor = $doctors->Fetch()) {
            $doctorId = (int)$doctor['ID'];
            $doctorIds[] = $doctorId;
            $result[$doctorId] = [
                'id' => $doctorId,
                'name' => (string)$doctor['NAME'],
                'branches' => [],
            ];

            $addressProperty = \CIBlockElement::GetProperty(
                $doctorsIblockId,
                $doctorId,
                ['sort' => 'asc'],
                ['CODE' => 'ADDRESS']
            );

            while ($address = $addressProperty->Fetch()) {
                $addressId = (int)$address['VALUE'];
                if ($addressId <= 0) {
                    continue;
                }

                $addressIds[$addressId] = $addressId;
                $result[$doctorId]['branches'][$addressId] = [
                    'id' => $addressId,
                    'name' => '',
                ];
            }
        }

        if ($doctorIds === [] || $addressIds === []) {
            return [];
        }

        $addressNames = [];
        $addresses = \CIBlockElement::GetList(
            ['NAME' => 'ASC'],
            ['IBLOCK_ID' => $addressesIblockId, 'ACTIVE' => 'Y', 'ID' => array_values($addressIds)],
            false,
            false,
            ['ID', 'NAME']
        );

        while ($address = $addresses->Fetch()) {
            $addressNames[(int)$address['ID']] = (string)$address['NAME'];
        }

        foreach ($result as $doctorId => $doctor) {
            foreach ($doctor['branches'] as $addressId => $branch) {
                if (!isset($addressNames[$addressId])) {
                    unset($result[$doctorId]['branches'][$addressId]);
                    continue;
                }

                $result[$doctorId]['branches'][$addressId]['name'] = $addressNames[$addressId];
            }

            if ($result[$doctorId]['branches'] === []) {
                unset($result[$doctorId]);
            }
        }

        foreach ($result as &$doctor) {
            $doctor['branches'] = array_values($doctor['branches']);
        }
        unset($doctor);

        return array_values($result);
    }

    /**
     * Возвращает недельный шаблон врача по филиалу.
     */
    public static function getWeekTemplate(int $doctorId, int $addressId): array
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $template = self::getDefaultWeekTemplate();
        $rows = ScheduleWeekTable::getList([
            'filter' => [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
            ],
            'order' => ['WEEKDAY' => 'ASC'],
        ])->fetchAll();

        foreach ($rows as $row) {
            $weekday = (int)$row['WEEKDAY'];
            $template[$weekday] = [
                'weekday' => $weekday,
                'label' => self::WEEKDAY_LABELS[$weekday],
                'isWorking' => $row['IS_WORKING'] === 'Y',
                'timeFrom' => self::normalizeTimeForUi((string)$row['TIME_FROM']),
                'timeTo' => self::normalizeTimeForUi((string)$row['TIME_TO']),
            ];
        }

        return array_values($template);
    }

    /**
     * Сохраняет недельный шаблон врача по филиалу.
     */
    public static function saveWeekTemplate(int $doctorId, int $addressId, array $weekTemplate): void
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $normalizedTemplate = [];
        foreach ($weekTemplate as $day) {
            $weekday = self::normalizeWeekday((int)($day['weekday'] ?? 0));
            $isWorking = (bool)($day['isWorking'] ?? false);
            $timeFrom = self::normalizeTime((string)($day['timeFrom'] ?? ''));
            $timeTo = self::normalizeTime((string)($day['timeTo'] ?? ''));

            self::assertDayTimeRange($isWorking, $timeFrom, $timeTo);

            $normalizedTemplate[$weekday] = [
                'weekday' => $weekday,
                'isWorking' => $isWorking,
                'timeFrom' => $timeFrom,
                'timeTo' => $timeTo,
            ];
        }

        foreach (self::getDefaultWeekTemplate() as $day) {
            $weekday = $day['weekday'];
            if (!isset($normalizedTemplate[$weekday])) {
                $normalizedTemplate[$weekday] = [
                    'weekday' => $weekday,
                    'isWorking' => false,
                    'timeFrom' => self::DEFAULT_TIME_FROM,
                    'timeTo' => self::DEFAULT_TIME_TO,
                ];
            }
        }

        self::deleteRows(
            ScheduleWeekTable::class,
            [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
            ]
        );

        foreach ($normalizedTemplate as $day) {
            ScheduleWeekTable::add([
                'DOCTOR_ID' => $doctorId,
                'ADDRESS_ID' => $addressId,
                'WEEKDAY' => $day['weekday'],
                'IS_WORKING' => $day['isWorking'] ? 'Y' : 'N',
                'TIME_FROM' => $day['timeFrom'],
                'TIME_TO' => $day['timeTo'],
            ]);
        }
    }

    /**
     * Сохраняет исключение для конкретной даты.
     */
    public static function saveException(
        int $doctorId,
        int $addressId,
        string $date,
        bool $isWorking,
        ?string $timeFrom = null,
        ?string $timeTo = null
    ): void {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $normalizedDate = self::normalizeDate($date);
        $normalizedTimeFrom = self::normalizeTime((string)$timeFrom);
        $normalizedTimeTo = self::normalizeTime((string)$timeTo);

        self::assertDayTimeRange($isWorking, $normalizedTimeFrom, $normalizedTimeTo);

        self::deleteRows(
            ScheduleExceptionTable::class,
            [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '=DATE_VALUE' => self::createBitrixDate($normalizedDate),
            ]
        );

        ScheduleExceptionTable::add([
            'DOCTOR_ID' => $doctorId,
            'ADDRESS_ID' => $addressId,
            'DATE_VALUE' => self::createBitrixDate($normalizedDate),
            'IS_WORKING' => $isWorking ? 'Y' : 'N',
            'TIME_FROM' => $isWorking ? $normalizedTimeFrom : null,
            'TIME_TO' => $isWorking ? $normalizedTimeTo : null,
        ]);
    }

    /**
     * Удаляет исключение для конкретной даты.
     */
    public static function clearException(int $doctorId, int $addressId, string $date): void
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        self::deleteRows(
            ScheduleExceptionTable::class,
            [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '=DATE_VALUE' => self::createBitrixDate(self::normalizeDate($date)),
            ]
        );
    }

    /**
     * Возвращает данные календаря на выбранный месяц.
     */
    public static function getMonthCalendarData(int $doctorId, int $addressId, string $month): array
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $monthStart = self::createMonthStart($month);
        $monthEnd = $monthStart->modify('last day of this month');
        $availableDays = [];
        $exceptionDays = [];

        $periods = ScheduleTable::getList([
            'select' => ['START_PERIOD'],
            'filter' => [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '>=START_PERIOD' => DateTime::createFromPhp(new \DateTime($monthStart->format('Y-m-d 00:00:00'))),
                '<=START_PERIOD' => DateTime::createFromPhp(new \DateTime($monthEnd->format('Y-m-d 23:59:59'))),
            ],
            'order' => ['START_PERIOD' => 'ASC'],
        ])->fetchAll();

        foreach (($periods ?? []) as $period) {
            $availableDays[$period['START_PERIOD']->format('d.m.Y')] = $period['START_PERIOD']->format('d.m.Y');
        }

        $exceptions = ScheduleExceptionTable::getList([
            'select' => ['DATE_VALUE'],
            'filter' => [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '>=DATE_VALUE' => self::createBitrixDate($monthStart->format('Y-m-d')),
                '<=DATE_VALUE' => self::createBitrixDate($monthEnd->format('Y-m-d')),
            ],
        ])->fetchAll();

        foreach ($exceptions as $exception) {
            $exceptionDays[$exception['DATE_VALUE']->format('d.m.Y')] = $exception['DATE_VALUE']->format('d.m.Y');
        }

        return [
            'month' => $monthStart->format('Y-m'),
            'availableDays' => array_values($availableDays),
            'exceptionDays' => array_values($exceptionDays),
        ];
    }

    /**
     * Возвращает эффективную конфигурацию и слоты выбранного дня.
     */
    public static function getDayData(int $doctorId, int $addressId, string $date): array
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $normalizedDate = self::normalizeDate($date);
        $effectiveConfig = self::getEffectiveDayConfig($doctorId, $addressId, $normalizedDate);
        $periods = ScheduleTable::getList([
            'filter' => [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '>=START_PERIOD' => self::createBitrixDateTime($normalizedDate . ' 00:00:00'),
                '<=START_PERIOD' => self::createBitrixDateTime($normalizedDate . ' 23:59:59'),
            ],
            'order' => ['START_PERIOD' => 'ASC'],
        ])->fetchCollection() ?: [];

        $slots = [];
        $schedulePeriods = [];
        foreach ($periods as $period) {
            $schedulePeriods[] = [
                'startTime' => $period->getStartPeriod()->format('H:i'),
                'endTime' => $period->getEndPeriod()->format('H:i'),
            ];

            $duration = max((int)$period->getDuration(), self::DEFAULT_SLOT_DURATION);
            $startTimestamp = $period->getStartPeriod()->getTimestamp();
            $endTimestamp = $period->getEndPeriod()->getTimestamp();
            for ($timestamp = $startTimestamp; $timestamp < $endTimestamp; $timestamp += $duration) {
                $slots[] = date('H:i', $timestamp);
            }
        }

        $dateObject = new DateTimeImmutable($normalizedDate);

        return [
            'date' => $normalizedDate,
            'dateFormatted' => $dateObject->format('d.m.Y'),
            'weekday' => (int)$dateObject->format('N'),
            'weekdayName' => self::WEEKDAY_LABELS[(int)$dateObject->format('N')],
            'source' => $effectiveConfig['source'],
            'hasException' => $effectiveConfig['source'] === 'exception',
            'isWorking' => $effectiveConfig['isWorking'],
            'timeFrom' => self::normalizeTimeForUi($effectiveConfig['timeFrom']),
            'timeTo' => self::normalizeTimeForUi($effectiveConfig['timeTo']),
            'slots' => array_values(array_unique($slots)),
            'periods' => $schedulePeriods,
        ];
    }

    /**
     * Полностью перестраивает расписание врача по филиалу на горизонт вперед.
     */
    public static function rebuildSchedule(
        int $doctorId,
        int $addressId,
        int $horizonDays = self::DEFAULT_HORIZON_DAYS
    ): void {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $startDate = new DateTimeImmutable('today');
        $endDate = $startDate->modify('+' . max($horizonDays, 1) . ' days');

        self::deleteScheduleRange($doctorId, $addressId, $startDate, $endDate);

        $period = new DatePeriod(
            $startDate,
            new DateInterval('P1D'),
            $endDate->modify('+1 day')
        );

        foreach ($period as $date) {
            self::buildDay($doctorId, $addressId, $date->format('Y-m-d'));
        }
    }

    /**
     * Перестраивает расписание только на один день.
     */
    public static function rebuildDay(int $doctorId, int $addressId, string $date): void
    {
        self::ensureSchema();
        self::assertDoctorBranch($doctorId, $addressId);

        $normalizedDate = self::normalizeDate($date);
        $dateObject = new DateTimeImmutable($normalizedDate);

        self::deleteScheduleRange($doctorId, $addressId, $dateObject, $dateObject);
        self::buildDay($doctorId, $addressId, $normalizedDate);
    }

    /**
     * Генерирует демонстрационное расписание для установленного решения.
     */
    public static function __seedData(): bool
    {
        if (
            $rows = ElementVddoctorsTable::getList([
                'select' => ['ID', 'ADDRESS_ID' => 'ADDRESS.ELEMENT.ID'],
                'filter' => ['ACTIVE' => 'Y', 'ADDRESS.ELEMENT.ACTIVE' => 'Y'],
                'order' => ['NAME'],
            ])->fetchAll()
        ) {
            $dates = [];
            $schedule = [];
            foreach (
                new DatePeriod(
                    new \DateTime('now'),
                    new DateInterval('P1D'),
                    new \DateTime('+2 month'),
                    1
                ) as $date
            ) {
                $dates[] = $date->format('d.m.Y');
            }

            $schedule = [];
            foreach ($rows as $row) {
                foreach ($dates as $date) {
                    if (rand(0, 1)) {
                        $timePeriod = [
                            '08:00:00 - 10:00:00',
                            '11:00:00 - 13:00:00',
                            '14:00:00 - 16:00:00',
                        ][rand(0, 2)];
                        $schedule[$row['ID']][$date][$timePeriod] = $row['ADDRESS_ID'];
                    }
                }
            }

            Application::getConnection()->truncateTable(ScheduleTable::getTableName());

            foreach ($schedule as $doctorId => $doctorDates) {
                foreach ($doctorDates as $date => $timePeriods) {
                    foreach ($timePeriods as $timePeriod => $branchId) {
                        $time = explode(' - ', $timePeriod);

                        ScheduleTable::add([
                            'DOCTOR_ID' => $doctorId,
                            'ADDRESS_ID' => $branchId,
                            'START_PERIOD' => self::createBitrixDateTime($date . ' ' . $time[0]),
                            'END_PERIOD' => self::createBitrixDateTime($date . ' ' . $time[1]),
                            'DURATION' => [600, 1200, 1800][rand(0, 2)],
                        ]);
                    }
                }
            }

            return true;
        }

        return false;
    }

    /**
     * Возвращает шаблон недели по умолчанию.
     */
    public static function getDefaultWeekTemplate(): array
    {
        $template = [];
        foreach (self::WEEKDAY_LABELS as $weekday => $label) {
            $template[$weekday] = [
                'weekday' => $weekday,
                'label' => $label,
                'isWorking' => $weekday <= 5,
                'timeFrom' => self::normalizeTimeForUi(self::DEFAULT_TIME_FROM),
                'timeTo' => self::normalizeTimeForUi(self::DEFAULT_TIME_TO),
            ];
        }

        return $template;
    }

    /**
     * Возвращает конфигурацию дня с учетом исключения и недельного шаблона.
     */
    public static function getEffectiveDayConfig(int $doctorId, int $addressId, string $date): array
    {
        $normalizedDate = self::normalizeDate($date);
        $exception = ScheduleExceptionTable::getList([
            'filter' => [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '=DATE_VALUE' => self::createBitrixDate($normalizedDate),
            ],
            'limit' => 1,
        ])->fetch();

        if ($exception) {
            return [
                'source' => 'exception',
                'isWorking' => $exception['IS_WORKING'] === 'Y',
                'timeFrom' => (string)$exception['TIME_FROM'],
                'timeTo' => (string)$exception['TIME_TO'],
            ];
        }

        $weekday = (int)(new DateTimeImmutable($normalizedDate))->format('N');
        foreach (self::getWeekTemplate($doctorId, $addressId) as $day) {
            if ((int)$day['weekday'] === $weekday) {
                return [
                    'source' => 'template',
                    'isWorking' => (bool)$day['isWorking'],
                    'timeFrom' => self::normalizeTime((string)$day['timeFrom']),
                    'timeTo' => self::normalizeTime((string)$day['timeTo']),
                ];
            }
        }

        return [
            'source' => 'template',
            'isWorking' => false,
            'timeFrom' => '',
            'timeTo' => '',
        ];
    }

    private static function buildDay(int $doctorId, int $addressId, string $date): void
    {
        $config = self::getEffectiveDayConfig($doctorId, $addressId, $date);
        if (!$config['isWorking']) {
            return;
        }

        $startDateTime = self::createBitrixDateTime($date . ' ' . $config['timeFrom']);
        $endDateTime = self::createBitrixDateTime($date . ' ' . $config['timeTo']);
        if ($endDateTime->getTimestamp() <= $startDateTime->getTimestamp()) {
            return;
        }

        ScheduleTable::add([
            'DOCTOR_ID' => $doctorId,
            'ADDRESS_ID' => $addressId,
            'START_PERIOD' => $startDateTime,
            'END_PERIOD' => $endDateTime,
            'DURATION' => self::getDoctorSlotDuration($doctorId),
        ]);
    }

    private static function deleteRows(string $tableClass, array $filter): void
    {
        $rows = $tableClass::getList([
            'select' => ['ID'],
            'filter' => $filter,
        ])->fetchAll();

        foreach ($rows as $row) {
            $tableClass::delete((int)$row['ID']);
        }
    }

    private static function deleteScheduleRange(
        int $doctorId,
        int $addressId,
        DateTimeImmutable $startDate,
        DateTimeImmutable $endDate
    ): void {
        self::deleteRows(
            ScheduleTable::class,
            [
                '=DOCTOR_ID' => $doctorId,
                '=ADDRESS_ID' => $addressId,
                '>=START_PERIOD' => DateTime::createFromPhp(new \DateTime($startDate->format('Y-m-d 00:00:00'))),
                '<=START_PERIOD' => DateTime::createFromPhp(new \DateTime($endDate->format('Y-m-d 23:59:59'))),
            ]
        );
    }

    private static function getDoctorSlotDuration(int $doctorId): int
    {
        $durations = [];
        $doctorsIblockId = (int)Helper::getIblockIdByCode('vd-doctors');
        if ($doctorsIblockId <= 0) {
            return self::DEFAULT_SLOT_DURATION;
        }

        $serviceProperty = \CIBlockElement::GetProperty(
            $doctorsIblockId,
            $doctorId,
            ['sort' => 'asc'],
            ['CODE' => 'SERVICE_SCHEDULE']
        );

        $serviceIds = [];
        while ($service = $serviceProperty->Fetch()) {
            $serviceId = (int)$service['VALUE'];
            if ($serviceId > 0) {
                $serviceIds[$serviceId] = $serviceId;
            }
        }

        if ($serviceIds === []) {
            return self::DEFAULT_SLOT_DURATION;
        }

        $services = \CIBlockElement::GetList(
            ['SORT' => 'ASC'],
            ['ID' => array_values($serviceIds), 'ACTIVE' => 'Y'],
            false,
            false,
            ['ID']
        );

        while ($service = $services->GetNextElement()) {
            $properties = $service->GetProperties();
            $value = (int)($properties['DURATION']['VALUE'] ?? 0);
            if ($value > 0) {
                $durations[] = $value;
            }
        }

        if ($durations === []) {
            return self::DEFAULT_SLOT_DURATION;
        }

        return min($durations);
    }

    private static function assertDoctorBranch(int $doctorId, int $addressId): void
    {
        foreach (self::getDoctors() as $doctor) {
            if ((int)$doctor['id'] !== $doctorId) {
                continue;
            }

            foreach ($doctor['branches'] as $branch) {
                if ((int)$branch['id'] === $addressId) {
                    return;
                }
            }

            throw new RuntimeException('Врач или филиал недоступен.');
        }

        throw new RuntimeException('Врач или филиал недоступен.');
    }

    private static function assertDayTimeRange(bool $isWorking, string $timeFrom, string $timeTo): void
    {
        if (!$isWorking) {
            return;
        }

        if ($timeFrom === '' || $timeTo === '') {
            throw new InvalidArgumentException('Для рабочего дня нужно указать время начала и окончания.');
        }

        if (strtotime($timeFrom) >= strtotime($timeTo)) {
            throw new InvalidArgumentException('Время окончания должно быть больше времени начала.');
        }
    }

    private static function normalizeWeekday(int $weekday): int
    {
        if ($weekday < 1 || $weekday > 7) {
            throw new InvalidArgumentException('Некорректный день недели.');
        }

        return $weekday;
    }

    private static function normalizeDate(string $date): string
    {
        $normalizedDate = DateTimeImmutable::createFromFormat('Y-m-d', $date)
            ?: DateTimeImmutable::createFromFormat('d.m.Y', $date);

        if ($normalizedDate === false) {
            throw new InvalidArgumentException('Некорректная дата.');
        }

        return $normalizedDate->format('Y-m-d');
    }

    private static function normalizeTime(string $time): string
    {
        $time = trim($time);
        if ($time === '') {
            return '';
        }

        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
            throw new InvalidArgumentException('Некорректный формат времени.');
        }

        if (strlen($time) === 5) {
            $time .= ':00';
        }

        return $time;
    }

    private static function normalizeTimeForUi(string $time): string
    {
        return substr(self::normalizeTime($time), 0, 5);
    }

    private static function createBitrixDate(string $date): Date
    {
        return new Date($date, 'Y-m-d');
    }

    private static function createBitrixDateTime(string $dateTime): DateTime
    {
        return DateTime::createFromPhp(new \DateTime($dateTime));
    }

    private static function createMonthStart(string $month): DateTimeImmutable
    {
        $monthStart = DateTimeImmutable::createFromFormat('Y-m', $month)
            ?: DateTimeImmutable::createFromFormat('Y-m-d', $month);

        if ($monthStart === false) {
            $monthStart = new DateTimeImmutable('first day of this month');
        }

        return $monthStart->modify('first day of this month');
    }
}
