import React, { useEffect, useMemo, useState } from 'react'

const toRuDate = (date) => date.toLocaleDateString('ru-RU')

const toIsoDate = (date) => {
  const year = date.getFullYear()
  const month = `${date.getMonth() + 1}`.padStart(2, '0')
  const day = `${date.getDate()}`.padStart(2, '0')

  return `${year}-${month}-${day}`
}

const buildWeeks = (monthValue) => {
  const [yearString, monthString] = monthValue.split('-')
  const year = Number(yearString)
  const month = Number(monthString) - 1
  const firstDay = new Date(year, month, 1)
  const lastDay = new Date(year, month + 1, 0)
  const weeks = []
  let currentWeek = []

  let weekday = firstDay.getDay()
  weekday = weekday === 0 ? 7 : weekday
  for (let index = 1; index < weekday; index += 1) {
    currentWeek.push(null)
  }

  for (let day = 1; day <= lastDay.getDate(); day += 1) {
    currentWeek.push(new Date(year, month, day))
    if (currentWeek.length === 7) {
      weeks.push(currentWeek)
      currentWeek = []
    }
  }

  if (currentWeek.length) {
    while (currentWeek.length < 7) {
      currentWeek.push(null)
    }
    weeks.push(currentWeek)
  }

  while (weeks.length < 6) {
    weeks.push([null, null, null, null, null, null, null])
  }

  return weeks
}

const ScheduleAdminCalendar = ({
  month,
  availableDays,
  exceptionDays,
  selectedDate,
  onSelectDate,
  onChangeMonth,
}) => {
  const [title, setTitle] = useState('')

  const weeks = useMemo(() => buildWeeks(month), [month])

  useEffect(() => {
    const [yearString, monthString] = month.split('-')
    const date = new Date(Number(yearString), Number(monthString) - 1, 1)
    let monthName = date.toLocaleString('ru', { month: 'long' })
    monthName = monthName.charAt(0).toUpperCase() + monthName.slice(1)
    setTitle(`${monthName} ${date.getFullYear()}`)
  }, [month])

  const prevMonth = () => {
    const [yearString, monthString] = month.split('-')
    const date = new Date(Number(yearString), Number(monthString) - 2, 1)
    onChangeMonth(`${date.getFullYear()}-${`${date.getMonth() + 1}`.padStart(2, '0')}`)
  }

  const nextMonth = () => {
    const [yearString, monthString] = month.split('-')
    const date = new Date(Number(yearString), Number(monthString), 1)
    onChangeMonth(`${date.getFullYear()}-${`${date.getMonth() + 1}`.padStart(2, '0')}`)
  }

  return (
    <div className="vc-calendar vc-schedule-admin__calendar">
      <div className="vc-calendar__header">
        <div className="vc-calendar__arrow" onClick={prevMonth}>
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M10 3L5 8L10 13" stroke="black" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </div>
        <div className="vc-calendar__title">{title}</div>
        <div className="vc-calendar__arrow vc-schedule-admin__calendar-arrow-next" onClick={nextMonth}>
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path d="M6 3L11 8L6 13" stroke="black" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </div>
      </div>
      <div className="vc-calendar__main">
        <div className="vc-calendar__weekdays">
          <div className="vc-calendar__weekday">пн</div>
          <div className="vc-calendar__weekday">вт</div>
          <div className="vc-calendar__weekday">ср</div>
          <div className="vc-calendar__weekday">чт</div>
          <div className="vc-calendar__weekday">пт</div>
          <div className="vc-calendar__weekday vc-calendar__weekday--weekend">сб</div>
          <div className="vc-calendar__weekday vc-calendar__weekday--weekend">вс</div>
        </div>
        <div className="vc-calendar__days">
          {weeks.map((week, weekIndex) =>
            week.map((day, dayIndex) => {
              if (!day) {
                return (
                  <div
                    className="vc-calendar__day vc-calendar__day--empty"
                    key={`${weekIndex}-${dayIndex}`}
                  ></div>
                )
              }

              const ruDate = toRuDate(day)
              const isoDate = toIsoDate(day)
              const isSelected = isoDate === selectedDate
              const isAvailable = availableDays.includes(ruDate)
              const isException = exceptionDays.includes(ruDate)
              const isWeekend = day.getDay() === 0 || day.getDay() === 6

              return (
                <div
                  className={`vc-calendar__day${isSelected ? ' vc-calendar__day--selected' : ''}${isAvailable ? ' vc-calendar__day--available' : ''}${isException ? ' vc-schedule-admin__calendar-day--exception' : ''}${isWeekend ? ' vc-calendar__day--inactive' : ''}`}
                  key={isoDate}
                  onClick={() => onSelectDate(isoDate)}
                >
                  {day.getDate()}
                </div>
              )
            }),
          )}
        </div>
      </div>
    </div>
  )
}

export default ScheduleAdminCalendar
