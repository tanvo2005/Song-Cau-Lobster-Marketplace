import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { ROLE_CODES } from '../../../constants/auth'
import { useAuth } from '../../auth'
import { fetchOwnedFarm } from '../../farm/api/farmApi'
import { CreateRfqModal } from '../../rfq/components/CreateRfqModal'
import { getSupplyDetailPath } from '../constants/discoveryConstants'

/**
 * Hộp CTA thích ứng đúng vai trò người dùng trên trang chi tiết nguồn cung (S3-05, S4-07).
 * Luôn chỉ có tối đa 1 CTA chính; tuyệt đối không có nút thanh toán trực tuyến / giỏ hàng.
 * @param {{ listing: Record<string, any> }} props
 */
export function SupplyRoleActionBox({ listing }) {
  const { isAuthenticated, isLoading, user } = useAuth()
  const [ownedFarmId, setOwnedFarmId] = useState(null)
  const [isCheckingOwner, setIsCheckingOwner] = useState(false)
  const [actionNotice, setActionNotice] = useState('')
  const [isRfqModalOpen, setIsRfqModalOpen] = useState(false)

  const roleCode = isAuthenticated ? user?.role?.code : null

  useEffect(() => {
    setActionNotice('')
    setIsRfqModalOpen(false)
  }, [listing?.id, roleCode])

  useEffect(() => {
    if (roleCode !== ROLE_CODES.FARMER) {
      setOwnedFarmId(null)
      setIsCheckingOwner(false)
      return undefined
    }

    const controller = new AbortController()
    let active = true
    setIsCheckingOwner(true)

    fetchOwnedFarm({ signal: controller.signal })
      .then((farm) => {
        if (active) {
          setOwnedFarmId(farm?.id ?? null)
        }
      })
      .catch(() => {
        if (active) {
          setOwnedFarmId(null)
        }
      })
      .finally(() => {
        if (active) {
          setIsCheckingOwner(false)
        }
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [roleCode, listing?.id])

  if (isLoading || isCheckingOwner) {
    return (
      <div className="detail-action-box" role="status" aria-live="polite">
        <p className="detail-action-box__note">Đang xác định hành động theo tài khoản...</p>
      </div>
    )
  }

  if (!isAuthenticated) {
    return (
      <div className="detail-action-box">
        <Link
          className="detail-primary-cta"
          to="/dang-nhap"
          state={{ from: getSupplyDetailPath(listing.id) }}
        >
          Đăng nhập để gửi yêu cầu
        </Link>
        <p className="detail-action-box__sub">
          Chưa có tài khoản?{' '}
          <Link className="detail-inline-link" to="/dang-ky">
            Đăng ký tài khoản
          </Link>
        </p>
      </div>
    )
  }

  if (roleCode === ROLE_CODES.TRADER) {
    return (
      <div className="detail-action-box">
        <button
          className="detail-primary-cta"
          type="button"
          onClick={() => setIsRfqModalOpen(true)}
        >
          Gửi yêu cầu báo giá (RFQ)
        </button>
        <CreateRfqModal
          isOpen={isRfqModalOpen}
          listing={listing}
          onClose={() => setIsRfqModalOpen(false)}
        />
      </div>
    )
  }

  if (roleCode === ROLE_CODES.CUSTOMER) {
    return (
      <div className="detail-action-box">
        <button
          className="detail-primary-cta"
          type="button"
          onClick={() =>
            setActionNotice(
              'Luồng gửi yêu cầu mua hàng cho khách hàng cá nhân sẽ mở ở giai đoạn tiếp theo (Sprint 6).',
            )
          }
        >
          Gửi yêu cầu mua hàng
        </button>
        {actionNotice ? (
          <p className="detail-action-notice" role="status" aria-live="polite">
            {actionNotice}
          </p>
        ) : null}
      </div>
    )
  }

  if (roleCode === ROLE_CODES.FARMER && ownedFarmId !== null && ownedFarmId === listing?.farm?.id) {
    return (
      <div className="detail-action-box">
        <Link
          className="detail-owner-cta"
          to={`/ho-nuoi/nguon-cung/${encodeURIComponent(String(listing.id))}/chinh-sua`}
        >
          Chỉnh sửa tin đăng này
        </Link>
      </div>
    )
  }

  return (
    <div className="detail-action-box">
      <p className="detail-action-box__note">
        Vai trò hiện tại của bạn chỉ xem thông tin công khai trên trang này.
      </p>
    </div>
  )
}
