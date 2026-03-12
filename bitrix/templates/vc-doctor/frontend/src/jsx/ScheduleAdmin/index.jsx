import React, { useEffect, useMemo, useState } from 'react'
import ScheduleAdminCalendar from './Calendar'

const weekDayLabels = {
  1: 'Понедельник',
  2: 'Вторник',
  3: 'Среда',
  4: 'Четверг',
  5: 'Пятница',
  6: 'Суббота',
  7: 'Воскресенье',
}

const emptyDay = {
  date: '',
  dateFormatted: '',
  weekday: 1,
  weekdayName: '',
  source: 'template',
  hasException: false,
  isWorking: false,
  timeFrom: '09:00',
  timeTo: '18:00',
  slots: [],
  periods: [],
}

const normalizeError = (error) => {
  if (Array.isArray(error) && error[0]?.message) {
    return error[0].message
  }

  if (error?.errors?.[0]?.message) {
    return error.errors[0].message
  }

  if (error?.message) {
    return error.message
  }

  return 'Не удалось выполнить действие.'
}

const runComponentAction = async (componentName, signedParameters, action, data = {}) =>
  BX.ajax
    .runComponentAction(componentName, action, {
      mode: 'class',
      signedParameters,
      data,
    })
    .then((response) => response.data)

const ScheduleAdmin = ({ componentName, signedParameters }) => {
  const [config, setConfig] = useState(null)
  const [weekTemplate, setWeekTemplate] = useState([])
  const [dayForm, setDayForm] = useState(emptyDay)
  const [loading, setLoading] = useState(true)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')

  const selectedDoctor = useMemo(
    () => config?.doctors?.find((doctor) => doctor.id === config?.selectedDoctorId) || null,
    [config],
  )

  const selectedBranches = selectedDoctor?.branches || []

  const updateFromPayload = (payload) => {
    setConfig(payload)
    setWeekTemplate(payload.weekTemplate || [])
    setDayForm(payload.selectedDay || emptyDay)
  }

  const loadConfig = async (params = {}) => {
    setLoading(true)
    setError('')

    try {
      const payload = await runComponentAction(componentName, signedParameters, 'getConfig', params)
      updateFromPayload(payload)
    } catch (exception) {
      setError(normalizeError(exception))
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    loadConfig()
  }, [])

  const handleDoctorChange = async (event) => {
    const doctorId = Number(event.target.value)
    const doctor = config.doctors.find((item) => item.id === doctorId)
    const addressId = doctor?.branches?.[0]?.id
    if (!addressId) {
      return
    }

    await loadConfig({
      doctorId,
      addressId,
      month: config.calendar.month,
      date: config.selectedDay?.date,
    })
  }

  const handleBranchChange = async (event) => {
    await loadConfig({
      doctorId: config.selectedDoctorId,
      addressId: Number(event.target.value),
      month: config.calendar.month,
      date: config.selectedDay?.date,
    })
  }

  const handleMonthChange = async (month) => {
    await loadConfig({
      doctorId: config.selectedDoctorId,
      addressId: config.selectedAddressId,
      month,
      date: config.selectedDay?.date || `${month}-01`,
    })
  }

  const handleDateChange = async (date) => {
    await loadConfig({
      doctorId: config.selectedDoctorId,
      addressId: config.selectedAddressId,
      month: config.calendar.month,
      date,
    })
  }

  const updateTemplateField = (weekday, field, value) => {
    setWeekTemplate((currentTemplate) =>
      currentTemplate.map((day) => {
        if (day.weekday !== weekday) {
          return day
        }

        return {
          ...day,
          [field]: value,
        }
      }),
    )
  }

  const saveWeekTemplate = async () => {
    setSaving(true)
    setError('')
    setMessage('')

    try {
      const payload = await runComponentAction(componentName, signedParameters, 'saveWeekTemplate', {
        doctorId: config.selectedDoctorId,
        addressId: config.selectedAddressId,
        weekTemplate,
        month: config.calendar.month,
        date: dayForm.date,
      })

      updateFromPayload(payload)
      setMessage('Недельный график сохранен.')
    } catch (exception) {
      setError(normalizeError(exception))
    } finally {
      setSaving(false)
    }
  }

  const saveDay = async () => {
    setSaving(true)
    setError('')
    setMessage('')

    try {
      const payload = await runComponentAction(componentName, signedParameters, 'saveException', {
        doctorId: config.selectedDoctorId,
        addressId: config.selectedAddressId,
        date: dayForm.date,
        isWorking: dayForm.isWorking,
        timeFrom: dayForm.timeFrom,
        timeTo: dayForm.timeTo,
        month: config.calendar.month,
      })

      updateFromPayload(payload)
      setMessage('Изменения дня сохранены.')
    } catch (exception) {
      setError(normalizeError(exception))
    } finally {
      setSaving(false)
    }
  }

  const clearDay = async () => {
    setSaving(true)
    setError('')
    setMessage('')

    try {
      const payload = await runComponentAction(componentName, signedParameters, 'clearException', {
        doctorId: config.selectedDoctorId,
        addressId: config.selectedAddressId,
        date: dayForm.date,
        month: config.calendar.month,
      })

      updateFromPayload(payload)
      setMessage('Исключение удалено.')
    } catch (exception) {
      setError(normalizeError(exception))
    } finally {
      setSaving(false)
    }
  }

  if (loading && !config) {
    return <div className="vc-schedule-admin__state">Загрузка расписания...</div>
  }

  if (error && !config) {
    return (
      <div className="vc-schedule-admin__state">
        <div className="vc-schedule-admin__state-error">{error}</div>
      </div>
    )
  }

  if (!config?.doctors?.length) {
    return <div className="vc-schedule-admin__state">В системе нет врачей с доступными филиалами.</div>
  }

  return (
    <div className="vc-record vc-schedule-admin">
      {(error || message) && (
        <div className={`vc-schedule-admin__alert${error ? ' vc-schedule-admin__alert--error' : ''}`}>
          {error || message}
        </div>
      )}

      <div className="vc-record__container vc-schedule-admin__container">
        <div className="vc-record__filters">
          <div className="vc-record__filters-section">
            <div className="vc-record__filters-section-title">Врач</div>
            <select
              className="vc-schedule-admin__select"
              value={config.selectedDoctorId}
              onChange={handleDoctorChange}
            >
              {config.doctors.map((doctor) => (
                <option key={doctor.id} value={doctor.id}>
                  {doctor.name}
                </option>
              ))}
            </select>
          </div>

          <div className="vc-record__filters-section">
            <div className="vc-record__filters-section-title">Филиал</div>
            <select
              className="vc-schedule-admin__select"
              value={config.selectedAddressId}
              onChange={handleBranchChange}
            >
              {selectedBranches.map((branch) => (
                <option key={branch.id} value={branch.id}>
                  {branch.name}
                </option>
              ))}
            </select>
          </div>

          <div className="vc-record__filters-section">
            <div className="vc-record__filters-section-title">Недельный график</div>
            <div className="vc-schedule-admin__week">
              {weekTemplate.map((day) => (
                <div className="vc-schedule-admin__week-row" key={day.weekday}>
                  <div className="vc-schedule-admin__week-day">{day.label}</div>
                  <label className="vc-schedule-admin__checkbox">
                    <input
                      type="checkbox"
                      checked={day.isWorking}
                      onChange={(event) => updateTemplateField(day.weekday, 'isWorking', event.target.checked)}
                    />
                    <span>Рабочий день</span>
                  </label>
                  <div className="vc-schedule-admin__time-group">
                    <input
                      type="time"
                      className="vc-schedule-admin__time-input"
                      value={day.timeFrom}
                      disabled={!day.isWorking}
                      onChange={(event) => updateTemplateField(day.weekday, 'timeFrom', event.target.value)}
                    />
                    <span className="vc-schedule-admin__time-separator">—</span>
                    <input
                      type="time"
                      className="vc-schedule-admin__time-input"
                      value={day.timeTo}
                      disabled={!day.isWorking}
                      onChange={(event) => updateTemplateField(day.weekday, 'timeTo', event.target.value)}
                    />
                  </div>
                </div>
              ))}
            </div>

            <div className="vc-schedule-admin__actions">
              <button type="button" className="vc-btn" onClick={saveWeekTemplate} disabled={saving}>
                Сохранить неделю
              </button>
            </div>
          </div>
        </div>

        <div className="vc-record__schedule-wrapper">
          <div className="vc-record__schedule">
            <div className="vc-record__schedule-header">
              <div className="vc-record__schedule-title">Календарь и точечная правка</div>
            </div>

            <div className="vc-record__calendar-wrapper">
              <ScheduleAdminCalendar
                month={config.calendar.month}
                availableDays={config.calendar.availableDays}
                exceptionDays={config.calendar.exceptionDays}
                selectedDate={dayForm.date}
                onSelectDate={handleDateChange}
                onChangeMonth={handleMonthChange}
              />
            </div>

            <div className="vc-schedule-admin__day-card">
              <div className="vc-schedule-admin__day-header">
                <div>
                  <div className="vc-schedule-admin__day-title">
                    {dayForm.dateFormatted || 'Выберите день'}
                  </div>
                  <div className="vc-schedule-admin__day-subtitle">
                    {dayForm.weekdayName || weekDayLabels[dayForm.weekday]}
                  </div>
                </div>
                <div className="vc-schedule-admin__badge">
                  {dayForm.hasException ? 'Есть исключение' : 'По шаблону'}
                </div>
              </div>

              <label className="vc-schedule-admin__checkbox">
                <input
                  type="checkbox"
                  checked={dayForm.isWorking}
                  onChange={(event) => setDayForm((current) => ({ ...current, isWorking: event.target.checked }))}
                />
                <span>Рабочий день</span>
              </label>

              <div className="vc-schedule-admin__time-group vc-schedule-admin__time-group--day">
                <input
                  type="time"
                  className="vc-schedule-admin__time-input"
                  value={dayForm.timeFrom || ''}
                  disabled={!dayForm.isWorking}
                  onChange={(event) => setDayForm((current) => ({ ...current, timeFrom: event.target.value }))}
                />
                <span className="vc-schedule-admin__time-separator">—</span>
                <input
                  type="time"
                  className="vc-schedule-admin__time-input"
                  value={dayForm.timeTo || ''}
                  disabled={!dayForm.isWorking}
                  onChange={(event) => setDayForm((current) => ({ ...current, timeTo: event.target.value }))}
                />
              </div>

              <div className="vc-schedule-admin__actions">
                <button type="button" className="vc-btn" onClick={saveDay} disabled={saving}>
                  Сохранить день
                </button>
                {dayForm.hasException && (
                  <button
                    type="button"
                    className="vc-schedule-admin__link-btn"
                    onClick={clearDay}
                    disabled={saving}
                  >
                    Сбросить исключение
                  </button>
                )}
              </div>

              <div className="vc-schedule-admin__slots-title">Сгенерированные интервалы</div>
              {dayForm.slots?.length ? (
                <div className="vc-record__time vc-schedule-admin__slots">
                  {dayForm.slots.map((slot) => (
                    <div className="vc-record__time-item" key={slot}>
                      {slot}
                    </div>
                  ))}
                </div>
              ) : (
                <div className="vc-schedule__empty">На выбранный день свободные интервалы не сформированы.</div>
              )}
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}

export default ScheduleAdmin
