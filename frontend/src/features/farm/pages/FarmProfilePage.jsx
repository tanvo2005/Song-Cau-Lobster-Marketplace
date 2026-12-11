import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertTriangle, Anchor, Info } from 'lucide-react'
import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { createFarm, fetchAreas, fetchOwnedFarm, updateFarm } from '../api/farmApi'
import { FarmForm } from '../components/FarmForm'
import { FarmerWorkspaceLayout } from '../components/FarmerWorkspaceLayout'
import { StatusBadge } from '../components/StatusBadge'
import { VERIFICATION_STATUS_META, formatVietnameseDate } from '../constants/farmConstants'

/**
 * Trang Hồ sơ Hộ nuôi (/ho-nuoi/ho-so-ho-nuoi).
 */
export function FarmProfilePage() {
  const [farm, setFarm] = useState(null)
  const [areas, setAreas] = useState([])
  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [isCreating, setIsCreating] = useState(false)
  const [successMessage, setSuccessMessage] = useState('')

  const loadData = useCallback(async (signal) => {
    setIsLoading(true)
    setLoadError('')

    try {
      const [areasResult, farmResult] = await Promise.allSettled([
        fetchAreas({ signal }),
        fetchOwnedFarm({ signal }),
      ])

      if (signal?.aborted) {
        return
      }

      if (areasResult.status === 'rejected') {
        const err = areasResult.reason
        if (err?.name === 'AbortError') {
          return
        }
        setLoadError(err instanceof ApiError ? err.message : AUTH_MESSAGES.unknownError)
        return
      }

      setAreas(areasResult.value)

      if (farmResult.status === 'fulfilled') {
        setFarm(farmResult.value)
        setIsCreating(false)
        return
      }

      const farmErr = farmResult.reason
      if (farmErr?.name === 'AbortError') {
        return
      }

      if (farmErr instanceof ApiError && farmErr.status === 404) {
        setFarm(null)
        return
      }

      setLoadError(farmErr instanceof ApiError ? farmErr.message : AUTH_MESSAGES.unknownError)
    } finally {
      if (!signal?.aborted) {
        setIsLoading(false)
      }
    }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    loadData(controller.signal)
    return () => controller.abort()
  }, [loadData])

  const handleFormSubmit = async (payload) => {
    if (!farm) {
      try {
        const result = await createFarm(payload)
        setFarm(result.farm)
        setIsCreating(false)
        setSuccessMessage(result.message)
        return result
      } catch (error) {
        if (error instanceof ApiError && error.status === 409) {
          await loadData()
        }
        throw error
      }
    }

    try {
      const result = await updateFarm(payload)
      setFarm(result.farm)
      setSuccessMessage(result.message)
      return result
    } catch (error) {
      if (error instanceof ApiError && error.status === 404) {
        setFarm(null)
        setIsCreating(false)
      }
      throw error
    }
  }

  const verificationKey = farm?.verification_status || 'unsubmitted'
  const statusMeta = VERIFICATION_STATUS_META[verificationKey] || VERIFICATION_STATUS_META.unsubmitted
  const verifiedDateText =
    verificationKey === 'verified' ? formatVietnameseDate(farm?.verified_at) : ''
  const verificationDescription =
    verificationKey === 'verified' && verifiedDateText
      ? `Đã xác minh ngày ${verifiedDateText}.`
      : statusMeta.description

  return (
    <FarmerWorkspaceLayout
      activeNavId="farm"
      breadcrumbLabel="Hồ sơ hộ nuôi"
      pageTitle="Hồ sơ hộ nuôi"
      pageSubtitle="Khai báo và cập nhật thông tin hộ nuôi tôm hùm tại Sông Cầu để quản lý bè nuôi, xác minh và đăng tin nguồn cung."
    >
      {isLoading ? (
        <div
          className="farm-stack"
          role="status"
          aria-live="polite"
          aria-label="Đang tải hồ sơ hộ nuôi"
        >
          <span className="sr-only">Đang tải hồ sơ hộ nuôi...</span>
          <div className="farm-card farm-stack">
            <div className="farm-skeleton h-5 w-44" />
            <div className="farm-skeleton h-8 w-64" />
          </div>
          <div className="farm-card farm-form-grid farm-form-grid--two">
            <div className="farm-skeleton h-11 farm-form-grid__full" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11" />
            <div className="farm-skeleton h-11 farm-form-grid__full" />
          </div>
        </div>
      ) : loadError ? (
        <div className="farm-card farm-card--centered" role="alert">
          <div className="farm-state-heading">
            <AlertTriangle className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
            <h2 className="farm-card__heading">Không thể tải hồ sơ hộ nuôi</h2>
          </div>
          <p className="farm-copy">{loadError}</p>
          <button
            type="button"
            className="farm-btn farm-btn--navy"
            onClick={() => loadData()}
          >
            Thử lại
          </button>
        </div>
      ) : !farm && !isCreating ? (
        <div className="farm-card farm-card--centered">
          <div className="farm-state-heading">
            <Anchor className="farm-state-heading__icon" size={22} aria-hidden="true" focusable="false" />
            <h2 className="farm-card__heading">Bạn chưa khai báo hồ sơ hộ nuôi</h2>
          </div>
          <p className="farm-copy">
            Khai báo thông tin hộ nuôi một lần để bắt đầu quản lý bè nuôi, gửi hồ sơ xác minh và
            đăng tin nguồn cung tôm hùm Sông Cầu.
          </p>
          <button
            type="button"
            className="farm-btn farm-btn--primary"
            onClick={() => setIsCreating(true)}
          >
            Khai báo hồ sơ hộ nuôi
          </button>
        </div>
      ) : (
        <div className="farm-stack">
          {farm ? (
            <div className="farm-card farm-banner">
              <div>
                <p className="farm-banner__eyebrow">Trạng thái xác minh hộ nuôi</p>
                <div className="farm-banner__meta">
                  <StatusBadge
                    label={statusMeta.label}
                    tone={statusMeta.tone}
                    icon={statusMeta.icon}
                  />
                </div>
                <p className="farm-copy mt-2">{verificationDescription}</p>
              </div>

              <Link to="/ho-nuoi/xac-minh" className="farm-btn farm-btn--secondary shrink-0">
                {statusMeta.ctaLabel}
              </Link>
            </div>
          ) : null}

          {farm && verificationKey === 'verified' ? (
            <div className="farm-notice farm-notice--mint">
              <Info className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
              <span>
                Hồ sơ hộ nuôi đã được xác minh. Bạn vẫn có thể cập nhật thông tin; các thay đổi về
                tên hộ, người đại diện, địa chỉ hoặc khu vực sẽ được hệ thống ghi nhận nhật ký và
                vẫn giữ nguyên trạng thái Đã xác minh.
              </span>
            </div>
          ) : null}

          <FarmForm
            mode={farm ? 'edit' : 'create'}
            initialFarm={farm}
            areas={areas}
            onSubmit={handleFormSubmit}
            onCancel={!farm ? () => setIsCreating(false) : undefined}
            successMessage={successMessage}
            onClearSuccess={() => setSuccessMessage('')}
          />
        </div>
      )}
    </FarmerWorkspaceLayout>
  )
}
