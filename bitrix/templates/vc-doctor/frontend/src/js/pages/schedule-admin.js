import React from 'react'
import ReactDOM from 'react-dom'
import ScheduleAdmin from '../../jsx/ScheduleAdmin'

window.addEventListener('DOMContentLoaded', () => {
  const domElement = document.querySelector('#schedule-admin-component')
  if (!domElement) {
    return
  }

  ReactDOM.render(
    React.createElement(ScheduleAdmin, {
      componentName: domElement.dataset.componentName,
      signedParameters: domElement.dataset.signedParameters,
    }),
    domElement,
  )
})
