import { useCallback, useEffect, useState } from 'react'
import {
  buildRaftFormValues,
  mapServerFieldErrors,
  validateRaftForm,
} from '../constants/farmConstants'

const RAFT_FIELDS = ['code', 'name', 'area_id', 'latitude', 'longitude', 'note']

/**
 * Quản lý state, validation và submit cho biểu mẫu Thêm / Sửa bè nuôi.
 */
export function useRaftFormState({ isOpen, raft, areas, onSubmit }) {
  const [values, setValues] = useState(() => buildRaftFormValues(raft))
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)

  useEffect(() => {
    if (!isOpen) return
    setValues(buildRaftFormValues(raft))
    setFieldErrors({})
    setSubmitError('')
  }, [isOpen, raft])

  const clearErrors = useCallback((fields) => {
    setFieldErrors((prev) => {
      const next = { ...prev }
      let changed = false
      for (const field of fields) {
        if (next[field]) {
          delete next[field]
          changed = true
        }
      }
      return changed ? next : prev
    })
    setSubmitError((prev) => (prev ? '' : prev))
  }, [])

  const updateField = useCallback(
    (field, nextValue) => {
      setValues((prev) => ({ ...prev, [field]: nextValue }))
      clearErrors([field])
    },
    [clearErrors],
  )

  const updateCoordinatesPair = useCallback(
    (nextLat, nextLng) => {
      setValues((prev) => ({ ...prev, latitude: nextLat, longitude: nextLng }))
      clearErrors(['latitude', 'longitude'])
    },
    [clearErrors],
  )

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) return

    const validation = validateRaftForm(values, areas)
    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError('')
      setFocusRequestId((id) => id + 1)
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError('')
    try {
      await onSubmit(validation.payload)
    } catch (error) {
      if (error?.status === 422) {
        setFieldErrors(mapServerFieldErrors(error.errors, RAFT_FIELDS))
        setFocusRequestId((id) => id + 1)
      }
      setSubmitError(error?.message || 'Không thể lưu thông tin bè nuôi.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return {
    values,
    fieldErrors,
    submitError,
    isSubmitting,
    focusRequestId,
    updateField,
    updateCoordinatesPair,
    handleSubmit,
  }
}
