import { useEffect, useId, useRef, useState } from 'react'
import { AlertCircle, FileImage, FileText, Lock, Trash2, Upload } from 'lucide-react'
import {
  DOC_TYPE_OPTIONS,
  VERIFICATION_LIMITS,
  formatFileSize,
  validateSingleVerificationFile,
  validateVerificationSubmission,
} from '../constants/farmConstants'

let nextItemSeq = 1

/**
 * Biểu mẫu kéo-thả / chọn 1..5 tài liệu xác minh (JPG/PNG/PDF, <= 5 MB/tệp) và gán doc_type.
 * Giữ nguyên danh sách tệp khi gặp 422/429 và chỉ có duy nhất 1 CTA chính brand-coral.
 * @param {{ isResubmission?: boolean, onSubmit: (items: Array<{ file: File, docType: string }>) => Promise<void> }} props
 */
export function VerificationUploadForm({ isResubmission = false, onSubmit }) {
  const inputId = useId()
  const [items, setItems] = useState([])
  const [itemErrors, setItemErrors] = useState({})
  const [formError, setFormError] = useState('')
  const [isDragging, setIsDragging] = useState(false)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequest, setFocusRequest] = useState({ seq: 0, target: null })

  const formRef = useRef(null)
  const fileInputRef = useRef(null)

  useEffect(() => {
    if (focusRequest.seq === 0) {
      return
    }
    if (focusRequest.target === 'file-input') {
      fileInputRef.current?.focus()
      return
    }
    const firstInvalid = formRef.current?.querySelector('select[aria-invalid="true"]')
    if (firstInvalid instanceof HTMLElement) {
      firstInvalid.focus()
    } else {
      fileInputRef.current?.focus()
    }
  }, [focusRequest])

  const remainingSlots = Math.max(0, VERIFICATION_LIMITS.MAX_FILES - items.length)

  const handleIncomingFiles = (fileList) => {
    const incoming = Array.from(fileList || [])
    if (incoming.length === 0) {
      return
    }

    const rejectedMessages = []
    const acceptedItems = []
    const remaining = VERIFICATION_LIMITS.MAX_FILES - items.length

    for (const file of incoming) {
      const fileError = validateSingleVerificationFile(file)
      if (fileError) {
        rejectedMessages.push(fileError)
        continue
      }

      acceptedItems.push({
        id: `verif-file-${nextItemSeq++}`,
        file,
        docType: '',
      })
    }

    if (acceptedItems.length > remaining) {
      setFormError('Mỗi lần chỉ được gửi tối đa 5 tài liệu.')
      return
    }

    if (acceptedItems.length > 0) {
      setItems((prev) => [...prev, ...acceptedItems])
    }

    if (rejectedMessages.length > 0) {
      setFormError(rejectedMessages[0])
    } else {
      setFormError('')
    }
  }

  const handleFileInputChange = (event) => {
    handleIncomingFiles(event.target.files)
    event.target.value = ''
  }

  const handleDrop = (event) => {
    event.preventDefault()
    setIsDragging(false)
    if (isSubmitting) {
      return
    }
    handleIncomingFiles(event.dataTransfer?.files)
  }

  const handleDocTypeChange = (itemId, nextDocType) => {
    setItems((prev) =>
      prev.map((item) => (item.id === itemId ? { ...item, docType: nextDocType } : item)),
    )
    if (itemErrors[itemId]) {
      setItemErrors((prev) => {
        const next = { ...prev }
        delete next[itemId]
        return next
      })
    }
    if (formError) {
      setFormError('')
    }
  }

  const handleRemoveItem = (itemId) => {
    setItems((prev) => prev.filter((item) => item.id !== itemId))
    setItemErrors((prev) => {
      if (!prev[itemId]) {
        return prev
      }
      const next = { ...prev }
      delete next[itemId]
      return next
    })
    if (formError) {
      setFormError('')
    }
  }

  const mapServerErrorsToItems = (serverErrors) => {
    /** @type {Record<string, string>} */
    const nextItemErrors = {}
    let topMessage = ''

    if (!serverErrors || typeof serverErrors !== 'object') {
      return { nextItemErrors, topMessage }
    }

    for (const [key, messages] of Object.entries(serverErrors)) {
      const firstMessage = Array.isArray(messages) && typeof messages[0] === 'string'
        ? messages[0]
        : ''
      if (!firstMessage) {
        continue
      }

      const match = /^(?:documents|doc_types)\.(\d+)$/.exec(key)
      if (match) {
        const idx = Number(match[1])
        const targetItem = items[idx]
        if (targetItem && !nextItemErrors[targetItem.id]) {
          nextItemErrors[targetItem.id] = firstMessage
        }
      } else if (!topMessage) {
        topMessage = firstMessage
      }
    }

    return { nextItemErrors, topMessage }
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateVerificationSubmission(items)
    if (!validation.isValid) {
      setFormError(validation.formError)
      setItemErrors(validation.itemErrors)
      setFocusRequest((prev) => ({
        seq: prev.seq + 1,
        target: items.length === 0 ? 'file-input' : 'first-invalid',
      }))
      return
    }

    setIsSubmitting(true)
    setFormError('')
    setItemErrors({})

    try {
      await onSubmit(items.map((item) => ({ file: item.file, docType: item.docType })))
      setItems([])
    } catch (error) {
      if (error && error.status === 429) {
        setFormError(
          error.message ||
            'Bạn đã gửi quá nhiều lần trong thời gian ngắn. Vui lòng thử lại sau ít phút.',
        )
      } else if (error && error.status === 422) {
        const mapped = mapServerErrorsToItems(error.errors)
        setItemErrors(mapped.nextItemErrors)
        setFormError(mapped.topMessage || error.message || 'Dữ liệu hồ sơ xác minh không hợp lệ.')
        setFocusRequest((prev) => ({ seq: prev.seq + 1, target: 'first-invalid' }))
      } else {
        setFormError(error?.message || 'Không thể gửi hồ sơ xác minh. Vui lòng thử lại.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <section className="farm-card farm-stack" aria-labelledby="verif-upload-heading">
      <h2 id="verif-upload-heading" className="farm-card__heading">
        {isResubmission ? 'Gửi lại hồ sơ xác minh' : 'Gửi tài liệu xác minh'}
      </h2>

      <div className="farm-notice farm-notice--mint">
        <Lock className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
        <span>
          Tài liệu xác minh được lưu trữ riêng tư và chỉ quản trị viên có thẩm quyền mới được xem để
          đối chiếu. Chấp nhận JPG, PNG, PDF — tối đa 5 MB/tệp, từ 1 đến 5 tệp.
        </span>
      </div>

      <form ref={formRef} className="farm-stack" noValidate onSubmit={handleSubmit}>
        <label
          htmlFor={inputId}
          className={`verif-dropzone${isDragging ? ' verif-dropzone--dragging' : ''}${
            isSubmitting ? ' verif-dropzone--disabled' : ''
          }`}
          onDragOver={(event) => {
            event.preventDefault()
            if (!isSubmitting) {
              setIsDragging(true)
            }
          }}
          onDragLeave={() => setIsDragging(false)}
          onDrop={handleDrop}
        >
          <input
            ref={fileInputRef}
            id={inputId}
            type="file"
            multiple
            accept={VERIFICATION_LIMITS.ACCEPT_ATTR}
            className="sr-only"
            disabled={isSubmitting}
            aria-describedby={`${inputId}-hint`}
            onChange={handleFileInputChange}
          />
          <span className="farm-btn farm-btn--secondary">
            <Upload size={18} aria-hidden="true" focusable="false" />
            <span>Chọn tệp từ thiết bị</span>
          </span>
          <span id={`${inputId}-hint`} className="verif-dropzone__hint">
            Kéo thả tệp vào đây hoặc chọn từ thiết bị · JPG, PNG hoặc PDF · Tối đa 5 MB/tệp · Còn lại{' '}
            {remainingSlots}/{VERIFICATION_LIMITS.MAX_FILES} tệp
          </span>
        </label>

        {formError ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <AlertCircle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{formError}</span>
          </div>
        ) : null}

        {items.length > 0 ? (
          <ul className="verif-file-list" aria-label="Danh sách tài liệu đã chọn">
            {items.map((item) => {
              const isPdf =
                item.file.type === 'application/pdf' ||
                item.file.name.toLowerCase().endsWith('.pdf')
              const errorText = itemErrors[item.id]
              const selectId = `${item.id}-doc-type`
              const errorId = `${item.id}-error`

              return (
                <li key={item.id} className="verif-file-item">
                  <div className="verif-file-row">
                    <div className="verif-file-meta">
                      {isPdf ? (
                        <FileText
                          className="verif-file-meta__icon"
                          size={20}
                          aria-hidden="true"
                          focusable="false"
                        />
                      ) : (
                        <FileImage
                          className="verif-file-meta__icon"
                          size={20}
                          aria-hidden="true"
                          focusable="false"
                        />
                      )}
                      <div className="verif-file-meta__text">
                        <p className="verif-file-meta__name" title={item.file.name}>
                          {item.file.name}
                        </p>
                        <p className="verif-file-meta__size">{formatFileSize(item.file.size)}</p>
                      </div>
                    </div>

                    <div className="verif-file-controls">
                      <select
                        id={selectId}
                        className="farm-input verif-doc-select"
                        value={item.docType}
                        disabled={isSubmitting}
                        aria-label={`Loại tài liệu cho ${item.file.name}`}
                        aria-invalid={errorText ? 'true' : undefined}
                        aria-describedby={errorText ? errorId : undefined}
                        onChange={(event) => handleDocTypeChange(item.id, event.target.value)}
                      >
                        <option value="">Chọn loại tài liệu</option>
                        {DOC_TYPE_OPTIONS.map((option) => (
                          <option key={option.value} value={option.value}>
                            {option.label}
                          </option>
                        ))}
                      </select>

                      <button
                        type="button"
                        className="farm-icon-btn"
                        disabled={isSubmitting}
                        aria-label={`Xóa tệp ${item.file.name}`}
                        onClick={() => handleRemoveItem(item.id)}
                      >
                        <Trash2 size={18} aria-hidden="true" focusable="false" />
                      </button>
                    </div>
                  </div>

                  {errorText ? (
                    <p id={errorId} className="farm-field__error" role="alert">
                      {errorText}
                    </p>
                  ) : null}
                </li>
              )
            })}
          </ul>
        ) : null}

        <div className="verif-form-footer">
          <p className="verif-form-footer__count">
            Đã chọn {items.length} / {VERIFICATION_LIMITS.MAX_FILES} tệp
          </p>
          <button type="submit" className="farm-btn farm-btn--primary" disabled={isSubmitting}>
            {isSubmitting ? 'Đang tải lên...' : 'Gửi hồ sơ xác minh'}
          </button>
        </div>
      </form>
    </section>
  )
}
