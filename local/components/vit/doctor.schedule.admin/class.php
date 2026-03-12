<?php

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

use Bitrix\Main\Engine\Contract\Controllerable;
use Bitrix\Main\Loader;
use Vit\Doctor\Schedule;

final class VitDoctorScheduleAdminComponent extends CBitrixComponent implements Controllerable
{
    /**
     * @param array $params
     *
     * @return array
     */
    public function onPrepareComponentParams($params): array
    {
        $this->ensureModuleLoaded();
        $params['HORIZON_DAYS'] = max((int)($params['HORIZON_DAYS'] ?? Schedule::DEFAULT_HORIZON_DAYS), 1);

        return $params;
    }

    /**
     * @return void
     */
    public function executeComponent(): void
    {
        if (!$this->ensureModuleLoaded()) {
            ShowError('Модуль vit.doctor не установлен.');

            return;
        }

        $this->arResult['HAS_ACCESS'] = $this->hasAccess();
        $this->includeComponentTemplate();
    }

    /**
     * @return array
     */
    public function configureActions(): array
    {
        return [];
    }

    /**
     * @param int|null $doctorId
     * @param int|null $addressId
     * @param string|null $month
     * @param string|null $date
     *
     * @return array
     */
    public function getConfigAction(
        ?int $doctorId = null,
        ?int $addressId = null,
        ?string $month = null,
        ?string $date = null
    ): array {
        try {
            $this->ensureModuleLoadedOrFail();
            $this->assertAccess();

            return $this->buildPayload($doctorId, $addressId, $month, $date);
        } catch (Throwable $exception) {
            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param int $doctorId
     * @param int $addressId
     * @param array $weekTemplate
     * @param string|null $month
     * @param string|null $date
     *
     * @return array
     */
    public function saveWeekTemplateAction(
        int $doctorId,
        int $addressId,
        array $weekTemplate,
        ?string $month = null,
        ?string $date = null
    ): array {
        try {
            $this->ensureModuleLoadedOrFail();
            $this->assertAccess();

            Schedule::saveWeekTemplate($doctorId, $addressId, $weekTemplate);
            Schedule::rebuildSchedule($doctorId, $addressId, (int)$this->arParams['HORIZON_DAYS']);

            return $this->buildPayload($doctorId, $addressId, $month, $date);
        } catch (Throwable $exception) {
            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param int $doctorId
     * @param int $addressId
     * @param string $date
     * @param bool $isWorking
     * @param string|null $timeFrom
     * @param string|null $timeTo
     * @param string|null $month
     *
     * @return array
     */
    public function saveExceptionAction(
        int $doctorId,
        int $addressId,
        string $date,
        bool $isWorking,
        ?string $timeFrom = null,
        ?string $timeTo = null,
        ?string $month = null
    ): array {
        try {
            $this->ensureModuleLoadedOrFail();
            $this->assertAccess();

            Schedule::saveException($doctorId, $addressId, $date, $isWorking, $timeFrom, $timeTo);
            Schedule::rebuildDay($doctorId, $addressId, $date);

            return $this->buildPayload($doctorId, $addressId, $month, $date);
        } catch (Throwable $exception) {
            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param int $doctorId
     * @param int $addressId
     * @param string $date
     * @param string|null $month
     *
     * @return array
     */
    public function clearExceptionAction(
        int $doctorId,
        int $addressId,
        string $date,
        ?string $month = null
    ): array {
        try {
            $this->ensureModuleLoadedOrFail();
            $this->assertAccess();

            Schedule::clearException($doctorId, $addressId, $date);
            Schedule::rebuildDay($doctorId, $addressId, $date);

            return $this->buildPayload($doctorId, $addressId, $month, $date);
        } catch (Throwable $exception) {
            throw new RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @return array
     */
    protected function listKeysSignedParameters(): array
    {
        return ['HORIZON_DAYS'];
    }

    /**
     * @return bool
     */
    private function hasAccess(): bool
    {
        global $USER;
        global $APPLICATION;

        return is_object($USER)
            && $USER->IsAuthorized()
            && ($USER->IsAdmin() || $APPLICATION->GetGroupRight('vit.doctor') >= 'W');
    }

    /**
     * @return void
     */
    private function assertAccess(): void
    {
        if (!$this->hasAccess()) {
            throw new RuntimeException('Недостаточно прав для управления расписанием.');
        }
    }

    /**
     * @param int|null $doctorId
     * @param int|null $addressId
     * @param string|null $month
     * @param string|null $date
     *
     * @return array
     */
    private function buildPayload(
        ?int $doctorId = null,
        ?int $addressId = null,
        ?string $month = null,
        ?string $date = null
    ): array {
        $doctors = Schedule::getDoctors();
        if ($doctors === []) {
            return [
                'doctors' => [],
                'selectedDoctorId' => null,
                'selectedAddressId' => null,
                'weekTemplate' => [],
                'calendar' => [
                    'month' => date('Y-m'),
                    'availableDays' => [],
                    'exceptionDays' => [],
                ],
                'selectedDay' => null,
            ];
        }

        [$selectedDoctorId, $selectedAddressId] = $this->resolveDoctorAndAddress($doctors, $doctorId, $addressId);
        $selectedDate = $date ?: date('Y-m-d');
        $selectedMonth = $month ?: substr($selectedDate, 0, 7);

        return [
            'doctors' => $doctors,
            'selectedDoctorId' => $selectedDoctorId,
            'selectedAddressId' => $selectedAddressId,
            'weekTemplate' => Schedule::getWeekTemplate($selectedDoctorId, $selectedAddressId),
            'calendar' => Schedule::getMonthCalendarData($selectedDoctorId, $selectedAddressId, $selectedMonth),
            'selectedDay' => Schedule::getDayData($selectedDoctorId, $selectedAddressId, $selectedDate),
        ];
    }

    /**
     * @param array $doctors
     * @param int|null $doctorId
     * @param int|null $addressId
     *
     * @return array
     */
    private function resolveDoctorAndAddress(array $doctors, ?int $doctorId, ?int $addressId): array
    {
        $selectedDoctor = $doctors[0];
        foreach ($doctors as $doctor) {
            if ((int)$doctor['id'] === $doctorId) {
                $selectedDoctor = $doctor;
                break;
            }
        }

        $selectedAddress = $selectedDoctor['branches'][0] ?? null;
        foreach ($selectedDoctor['branches'] as $branch) {
            if ((int)$branch['id'] === $addressId) {
                $selectedAddress = $branch;
                break;
            }
        }

        if ($selectedAddress === null) {
            throw new RuntimeException('У выбранного врача нет доступных филиалов.');
        }

        return [(int)$selectedDoctor['id'], (int)$selectedAddress['id']];
    }

    /**
     * @return bool
     */
    private function ensureModuleLoaded(): bool
    {
        return Loader::includeModule('vit.doctor');
    }

    /**
     * @return void
     */
    private function ensureModuleLoadedOrFail(): void
    {
        if (!$this->ensureModuleLoaded()) {
            throw new RuntimeException('Модуль vit.doctor не установлен.');
        }
    }
}
