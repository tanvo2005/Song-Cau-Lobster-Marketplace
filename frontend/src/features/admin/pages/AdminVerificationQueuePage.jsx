import { useCallback, useEffect, useRef, useState } from 'react'
import { Download, Lock, RefreshCw, ShieldCheck, X } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import {
  approveAdminVerificationRequest,
  downloadPrivateVerificationDocument,
  fetchAdminVerificationRequestDetail,
  fetchAdminVerificationRequests,
  rejectAdminVerificationRequest,
} from '../api/adminApi'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'
import {
  formatAdminDateTime,
  formatFileSize,
  VERIFICATION_DOC_TYPE_LABELS,
  VERIFICATION_QUEUE_TABS,
  VERIFICATION_REQUEST_STATUS_META,
} from '../constants/adminConstants'

const BLOB_REVOKE_DELAY_MS = 250

export function AdminVerificationQueuePage() {
  const [statusFilter, setStatusFilter] = useState('pending')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [feedback, setFeedback] = useState('')

  const [selectedDetail, setSelectedDetail] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState('')
  const [reviewNote, setReviewNote] = useState('')
  const [noteError, setNoteError] = useState('')
  const [submittingAction, setSubmittingAction] = useState('')
  const [downloadingDocId, setDownloadingDocId] = useState(null)
  const [docDownloadError, setDocDownloadError] = useState({})

  const dialogRef = useRef(null)
  const closeBtnRef = useRef(null)
  const noteInputRef = useRef(null)
  const isMountedRef = useRef(true)
  const activeBlobUrlsRef = useRef(new Set())
  const revokeTimersRef = useRef(new Set())

  useEffect(() => {
    isMountedRef.current = true
    const activeUrls = activeBlobUrlsRef.current
    const revokeTimers = revokeTimersRef.current
    return () => {
      isMountedRef.current = false
      for (const timerId of revokeTimers) {
        window.clearTimeout(timerId)
      }
      revokeTimers.clear()
      for (const url of activeUrls) {
        URL.revokeObjectURL(url)
      }
      activeUrls.clear()
    }
  }, [])

  const loadQueue = useCallback(async (targetStatus, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const response = await fetchAdminVerificationRequests({
        status: targetStatus,
        page: targetPage,
        perPage: 20,
      })
      setItems(Array.isArray(response?.data) ? response.data : [])
      setMeta(response?.meta || { current_page: targetPage, last_page: 1, per_page: 20, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách hồ sơ xác minh.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadQueue(statusFilter, page)
  }, [statusFilter, page, loadQueue])

  const closeModal = useCallback(() => {
    if (submittingAction) {
      return
    }
    setSelectedDetail(null)
    setDetailError('')
    setReviewNote('')
    setNoteError('')
    setDocDownloadError({})
  }, [submittingAction])

  useDialogFocusTrap({
    isOpen: selectedDetail !== null || detailLoading,
    containerRef: dialogRef,
    initialFocusRef: closeBtnRef,
    onClose: closeModal,
  })

  async function handleOpenDetail(requestId) {
    setDetailLoading(true)
    setDetailError('')
    setReviewNote('')
    setNoteError('')
    setDocDownloadError({})
    try {
      const detail = await fetchAdminVerificationRequestDetail(requestId)
      setSelectedDetail(detail)
    } catch (err) {
      setDetailError(err?.message || 'Không thể tải chi tiết hồ sơ xác minh.')
    } finally {
      setDetailLoading(false)
    }
  }

  async function handleDownloadDocument(doc) {
    if (downloadingDocId !== null) {
      return
    }
    setDownloadingDocId(doc.id)
    setDocDownloadError((prev) => ({ ...prev, [doc.id]: '' }))
    let blobUrl = null
    try {
      const blob = await downloadPrivateVerificationDocument(doc.id)
      if (!isMountedRef.current) {
        return
      }
      blobUrl = URL.createObjectURL(blob)
      activeBlobUrlsRef.current.add(blobUrl)
      const anchor = document.createElement('a')
      anchor.href = blobUrl
      anchor.download =
        typeof doc.original_name === 'string' && doc.original_name.trim() !== ''
          ? doc.original_name
          : `tai-lieu-${doc.id}`
      document.body.appendChild(anchor)
      anchor.click()
      anchor.remove()
      const urlToRevoke = blobUrl
      const timerId = window.setTimeout(() => {
        revokeTimersRef.current.delete(timerId)
        if (activeBlobUrlsRef.current.has(urlToRevoke)) {
          URL.revokeObjectURL(urlToRevoke)
          activeBlobUrlsRef.current.delete(urlToRevoke)
        }
      }, BLOB_REVOKE_DELAY_MS)
      revokeTimersRef.current.add(timerId)
      blobUrl = null
    } catch (err) {
      if (!isMountedRef.current) {
        return
      }
      setDocDownloadError((prev) => ({
        ...prev,
        [doc.id]: err?.message || 'Không thể tải tài liệu này.',
      }))
    } finally {
      if (blobUrl) {
        URL.revokeObjectURL(blobUrl)
        activeBlobUrlsRef.current.delete(blobUrl)
      }
      if (isMountedRef.current) {
        setDownloadingDocId(null)
      }
    }
  }

  async function handleApprove() {
    if (!selectedDetail || submittingAction) {
      return
    }
    const trimmed = reviewNote.trim()
    if (trimmed.length > 500) {
      setNoteError('Ghi chú xét duyệt không được vượt quá 500 ký tự.')
      noteInputRef.current?.focus()
      return
    }

    setSubmittingAction('approve')
    setNoteError('')
    setDetailError('')
    try {
      const res = await approveAdminVerificationRequest(selectedDetail.id, trimmed || null)
      setFeedback(res?.message || 'Phê duyệt hồ sơ xác minh thành công.')
      setSelectedDetail(null)
      setReviewNote('')
      await loadQueue(statusFilter, page)
    } catch (err) {
      setDetailError(err?.message || 'Không thể phê duyệt hồ sơ xác minh.')
    } finally {
      setSubmittingAction('')
    }
  }

  async function handleReject() {
    if (!selectedDetail || submittingAction) {
      return
    }
    const trimmed = reviewNote.trim()
    if (trimmed.length < 5) {
      setNoteError('Vui lòng nhập lý do từ chối tối thiểu 5 ký tự để hộ nuôi biết cách bổ sung.')
      noteInputRef.current?.focus()
      return
    }
    if (trimmed.length > 500) {
      setNoteError('Lý do từ chối không được vượt quá 500 ký tự.')
      noteInputRef.current?.focus()
      return
    }

    setSubmittingAction('reject')
    setNoteError('')
    setDetailError('')
    try {
      const res = await rejectAdminVerificationRequest(selectedDetail.id, trimmed)
      setFeedback(res?.message || 'Đã từ chối hồ sơ xác minh.')
      setSelectedDetail(null)
      setReviewNote('')
      await loadQueue(statusFilter, page)
    } catch (err) {
      setDetailError(err?.message || 'Không thể từ chối hồ sơ xác minh.')
    } finally {
      setSubmittingAction('')
    }
  }

  return (
    <AdminWorkspaceLayout
      activeNavId="verification"
      pageTitle="Duyệt hồ sơ xác minh hộ nuôi"
      pageSubtitle="Kiểm tra tài liệu xác minh lưu trữ riêng tư, phê duyệt hoặc từ chối kèm lý do minh bạch."
      breadcrumbLabel="Duyệt xác minh"
    >
      <div className="farm-stack">
        {feedback ? (
          <div className="farm-alert farm-alert--success" role="status">
            <ShieldCheck size={18} aria-hidden="true" focusable="false" />
            <span>{feedback}</span>
          </div>
        ) : null}

        <div className="farm-filter-bar" role="tablist" aria-label="Lọc trạng thái hồ sơ xác minh">
          {VERIFICATION_QUEUE_TABS.map((tab) => {
            const isActive = statusFilter === tab.id
            return (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={isActive}
                className={`farm-btn farm-btn--compact ${isActive ? 'farm-btn--primary' : 'farm-btn--secondary'}`}
                onClick={() => {
                  setStatusFilter(tab.id)
                  setPage(1)
                }}
              >
                {tab.label}
              </button>
            )
          })}
        </div>

        {loading ? (
          <div className="farm-card" aria-busy="true">
            <p className="farm-muted">Đang tải danh sách hồ sơ xác minh...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={() => loadQueue(statusFilter, page)}
              >
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Chưa có hồ sơ xác minh nào</h2>
            <p className="farm-muted">
              Hiện chưa có hồ sơ xác minh hộ nuôi phù hợp với bộ lọc trạng thái đang chọn.
            </p>
          </div>
        ) : (
          <div className="farm-stack">
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th scope="col">Mã hồ sơ</th>
                    <th scope="col">Hộ nuôi</th>
                    <th scope="col">Khu vực</th>
                    <th scope="col">Số tài liệu</th>
                    <th scope="col">Ngày gửi</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const statusMeta = VERIFICATION_REQUEST_STATUS_META[item.status] || {
                      label: item.status,
                      tone: 'neutral',
                      icon: 'fileQuestion',
                    }
                    return (
                      <tr key={item.id}>
                        <td>#{item.id}</td>
                        <td>
                          <strong>{item.farm?.name || '—'}</strong>
                          <div className="farm-muted">{item.farm?.representative_name || ''}</div>
                        </td>
                        <td>{item.farm?.area?.name || '—'}</td>
                        <td>{Array.isArray(item.documents) ? item.documents.length : 0} tệp</td>
                        <td>{formatAdminDateTime(item.submitted_at)}</td>
                        <td>
                          <StatusBadge
                            label={statusMeta.label}
                            tone={statusMeta.tone}
                            icon={statusMeta.icon}
                          />
                        </td>
                        <td>
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => handleOpenDetail(item.id)}
                          >
                            {item.status === 'pending' ? 'Xem & xét duyệt' : 'Xem chi tiết'}
                          </button>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((item) => {
                const statusMeta = VERIFICATION_REQUEST_STATUS_META[item.status] || {
                  label: item.status,
                  tone: 'neutral',
                  icon: 'fileQuestion',
                }
                return (
                  <article key={item.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <div>
                        <p className="farm-muted">Hồ sơ #{item.id}</p>
                        <h2 className="farm-card__title">{item.farm?.name || '—'}</h2>
                      </div>
                      <StatusBadge
                        label={statusMeta.label}
                        tone={statusMeta.tone}
                        icon={statusMeta.icon}
                      />
                    </div>
                    <p className="farm-muted">
                      Khu vực: {item.farm?.area?.name || '—'} · Gửi lúc:{' '}
                      {formatAdminDateTime(item.submitted_at)}
                    </p>
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary"
                      onClick={() => handleOpenDetail(item.id)}
                    >
                      {item.status === 'pending' ? 'Xem & xét duyệt' : 'Xem chi tiết'}
                    </button>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-muted">
                  Trang {meta.current_page} / {meta.last_page} ({meta.total} hồ sơ)
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </div>
        )}
      </div>

      {selectedDetail !== null || detailLoading ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(event) => {
            if (event.target === event.currentTarget) {
              closeModal()
            }
          }}
        >
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-verif-modal-title"
          >
            <div className="farm-modal__header">
              <h2 id="admin-verif-modal-title" className="farm-card__title">
                {selectedDetail
                  ? `Hồ sơ xác minh #${selectedDetail.id} — ${selectedDetail.farm?.name || ''}`
                  : 'Đang tải chi tiết hồ sơ...'}
              </h2>
              <button
                ref={closeBtnRef}
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp chi tiết"
                onClick={closeModal}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            {detailLoading ? (
              <p className="farm-muted">Đang tải thông tin hồ sơ xác minh...</p>
            ) : selectedDetail ? (
              <div className="farm-stack">
                {detailError ? (
                  <p className="farm-error-text" role="alert">
                    {detailError}
                  </p>
                ) : null}

                <div className="farm-privacy-box">
                  <div className="farm-privacy-box__row">
                    <span className="farm-badge farm-badge--mint">
                      <Lock size={14} aria-hidden="true" focusable="false" />
                      <span>Tài liệu riêng tư</span>
                    </span>
                  </div>
                  <p className="farm-muted">
                    Mọi lượt tải tài liệu xác minh được ghi nhận vào nhật ký kiểm toán hệ thống.
                  </p>
                </div>

                <div className="farm-stack">
                  <p>
                    <strong>Người đại diện:</strong> {selectedDetail.farm?.representative_name || '—'}
                  </p>
                  <p>
                    <strong>Khu vực:</strong> {selectedDetail.farm?.area?.name || '—'}
                  </p>
                  <p>
                    <strong>Thời điểm gửi:</strong> {formatAdminDateTime(selectedDetail.submitted_at)}
                  </p>
                  {selectedDetail.review_note ? (
                    <p>
                      <strong>Ghi chú duyệt trước:</strong> {selectedDetail.review_note}
                    </p>
                  ) : null}
                </div>

                <div className="farm-stack">
                  <h3 className="farm-field__label">Tài liệu đính kèm</h3>
                  {(selectedDetail.documents || []).map((doc) => (
                    <div key={doc.id} className="farm-doc-row">
                      <div>
                        <strong>{doc.original_name}</strong>
                        <div className="farm-muted">
                          {VERIFICATION_DOC_TYPE_LABELS[doc.doc_type] || doc.doc_type} ·{' '}
                          {formatFileSize(doc.size_bytes)}
                        </div>
                        {docDownloadError[doc.id] ? (
                          <p className="farm-error-text" role="alert">
                            {docDownloadError[doc.id]}
                          </p>
                        ) : null}
                      </div>
                      <button
                        type="button"
                        className="farm-btn farm-btn--secondary farm-btn--compact"
                        disabled={downloadingDocId === doc.id}
                        onClick={() => handleDownloadDocument(doc)}
                      >
                        <Download size={16} aria-hidden="true" focusable="false" />
                        <span>{downloadingDocId === doc.id ? 'Đang tải...' : 'Tải tài liệu'}</span>
                      </button>
                    </div>
                  ))}
                </div>

                {selectedDetail.status === 'pending' ? (
                  <div className="farm-stack">
                    <div className="farm-field">
                      <label htmlFor="admin-verif-note" className="farm-field__label">
                        Ghi chú xét duyệt (bắt buộc 5–500 ký tự nếu từ chối)
                      </label>
                      <textarea
                        ref={noteInputRef}
                        id="admin-verif-note"
                        className="farm-input"
                        rows={3}
                        maxLength={500}
                        value={reviewNote}
                        onChange={(event) => {
                          setReviewNote(event.target.value)
                          if (noteError) {
                            setNoteError('')
                          }
                        }}
                        aria-invalid={Boolean(noteError)}
                      />
                      {noteError ? (
                        <p className="farm-error-text" role="alert">
                          {noteError}
                        </p>
                      ) : null}
                    </div>

                    <div className="farm-modal__actions">
                      <button
                        type="button"
                        className="farm-btn farm-btn--danger"
                        disabled={Boolean(submittingAction)}
                        onClick={handleReject}
                      >
                        {submittingAction === 'reject' ? 'Đang xử lý...' : 'Từ chối hồ sơ'}
                      </button>
                      <button
                        type="button"
                        className="farm-btn farm-btn--primary"
                        disabled={Boolean(submittingAction)}
                        onClick={handleApprove}
                      >
                        {submittingAction === 'approve' ? 'Đang xử lý...' : 'Phê duyệt hộ nuôi'}
                      </button>
                    </div>
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      ) : null}
    </AdminWorkspaceLayout>
  )
}
