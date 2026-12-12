import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { ChevronLeft, ChevronRight, Lock, MapPin } from 'lucide-react'
import { Link, useSearchParams } from 'react-router-dom'
import { ErrorState } from '../../../components/feedback'
import '../../farm/farm.css'
import '../styles/discovery.css'
import { fetchDiscoveryCatalogs, fetchPublicSupplyListings } from '../api/discoveryApi'
import { PublicSupplyCard } from '../components/PublicSupplyCard'
import { SupplyFilterBar } from '../components/SupplyFilterBar'
import {
  DISCOVERY_DEFAULTS,
  buildSearchParamsFromFilters,
  countActiveFilters,
  parseFiltersFromSearchParams,
} from '../constants/discoveryConstants'

const SKELETON_KEYS = ['s1', 's2', 's3', 's4', 's5', 's6']

function PublicSupplyListPage() {
  const [searchParams, setSearchParams] = useSearchParams()
  const filters = useMemo(() => parseFiltersFromSearchParams(searchParams), [searchParams])
  const activeFilterCount = countActiveFilters(filters)

  const [catalogs, setCatalogs] = useState({ areas: [], species: [], sizeGrades: [] })
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({
    current_page: DISCOVERY_DEFAULTS.PAGE,
    last_page: 1,
    per_page: DISCOVERY_DEFAULTS.PER_PAGE,
    total: 0,
  })
  const [status, setStatus] = useState('loading')
  const [errorMessage, setErrorMessage] = useState('')
  const [reloadTick, setReloadTick] = useState(0)

  const requestSeqRef = useRef(0)

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    fetchDiscoveryCatalogs({ signal: controller.signal })
      .then((data) => {
        if (active) {
          setCatalogs(data)
        }
      })
      .catch(() => {
        // Danh mục lỗi tạm thời không chặn luồng tải tin nguồn cung.
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    const seq = requestSeqRef.current + 1
    requestSeqRef.current = seq

    setStatus('loading')
    setErrorMessage('')

    fetchPublicSupplyListings(
      {
        ...filters,
        per_page: DISCOVERY_DEFAULTS.PER_PAGE,
      },
      { signal: controller.signal },
    )
      .then((result) => {
        if (requestSeqRef.current !== seq) {
          return
        }
        setItems(result.items)
        setMeta(result.meta)
        setStatus(result.items.length > 0 ? 'data' : 'empty')
      })
      .catch((error) => {
        if (error?.name === 'AbortError' || requestSeqRef.current !== seq) {
          return
        }
        setErrorMessage(error?.message || 'Không thể tải danh sách nguồn cung. Vui lòng thử lại.')
        setStatus('error')
      })

    return () => {
      controller.abort()
    }
  }, [filters, reloadTick])

  const handleApplyFilters = useCallback(
    (patch) => {
      const nextFilters = {
        ...filters,
        ...patch,
        page: DISCOVERY_DEFAULTS.PAGE,
      }
      setSearchParams(buildSearchParamsFromFilters(nextFilters))
    },
    [filters, setSearchParams],
  )

  const handleClearAll = useCallback(() => {
    setSearchParams(new URLSearchParams())
  }, [setSearchParams])

  const handlePageChange = useCallback(
    (nextPage) => {
      if (nextPage < 1 || nextPage > meta.last_page || nextPage === filters.page) {
        return
      }
      const nextFilters = {
        ...filters,
        page: nextPage,
      }
      setSearchParams(buildSearchParamsFromFilters(nextFilters))
    },
    [filters, meta.last_page, setSearchParams],
  )

  return (
    <div className="discovery-page">
      <div className="page-container">
        <nav className="discovery-breadcrumb" aria-label="Đường dẫn">
          <ol className="discovery-breadcrumb__list">
            <li>
              <Link className="discovery-breadcrumb__link" to="/">
                Trang chủ
              </Link>
            </li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Nguồn cung</li>
          </ol>
        </nav>

        <header className="discovery-header">
          <div className="discovery-header__row">
            <div>
              <h1 className="discovery-header__title">
                Khám phá <em>nguồn cung</em> tôm hùm Sông Cầu
              </h1>
              <p className="discovery-header__lead">
                Tra cứu các tin nguồn cung đang mở bán theo loại tôm, phân hạng kích cỡ, số lượng còn lại và 5 phường/xã tại Sông Cầu. Giá hiển thị là giá tham khảo để hai bên thương lượng trực tiếp.
              </p>
            </div>
            <Link className="button button--small button--outline discovery-header__map-link" to="/ban-do">
              <MapPin size={16} aria-hidden="true" focusable="false" />
              <span>Xem bản đồ khu vực</span>
            </Link>
          </div>
        </header>

        <SupplyFilterBar
          filters={filters}
          catalogs={catalogs}
          onApplyFilters={handleApplyFilters}
          onClearAll={handleClearAll}
        />

        <div className="discovery-meta-bar">
          <p className="discovery-meta-bar__count" aria-live="polite">
            {status === 'loading' ? (
              'Đang cập nhật nguồn cung...'
            ) : (
              <>
                Tìm thấy <strong>{meta.total}</strong> nguồn cung đang mở
              </>
            )}
          </p>
          <p className="discovery-privacy-note">
            <Lock size={14} aria-hidden="true" focusable="false" />
            <span>Chỉ hiển thị cấp phường/xã để bảo vệ vị trí bè nuôi</span>
          </p>
        </div>

        {status === 'loading' ? (
          <div
            className="discovery-grid"
            role="status"
            aria-label="Đang tải nguồn cung"
            aria-live="polite"
          >
            {SKELETON_KEYS.map((key) => (
              <div className="discovery-skeleton" key={key} aria-hidden="true">
                <div className="discovery-skeleton__media" />
                <div className="discovery-skeleton__body">
                  <div className="discovery-skeleton__line" />
                  <div className="discovery-skeleton__line discovery-skeleton__line--short" />
                  <div className="discovery-skeleton__line" />
                </div>
              </div>
            ))}
          </div>
        ) : null}

        {status === 'error' ? (
          <ErrorState
            title="Không thể tải nguồn cung"
            message={errorMessage}
            onRetry={() => setReloadTick((tick) => tick + 1)}
            retryLabel="Thử lại"
          />
        ) : null}

        {status === 'empty' ? (
          <section className="discovery-empty" role="status" aria-live="polite">
            <h2 className="discovery-empty__title">
              {activeFilterCount > 0
                ? 'Chưa tìm thấy nguồn cung phù hợp'
                : 'Hiện chưa có nguồn cung đang mở bán'}
            </h2>
            <p className="discovery-empty__message">
              {activeFilterCount > 0
                ? 'Hãy thử điều chỉnh từ khóa, khoảng số lượng hoặc xóa bớt bộ lọc để xem thêm tin đang mở.'
                : 'Khi hộ nuôi đăng tin và được duyệt, danh sách nguồn cung thật sẽ xuất hiện tại đây.'}
            </p>
            {activeFilterCount > 0 ? (
              <button
                className="button button--small button--outline discovery-empty__action"
                type="button"
                onClick={handleClearAll}
              >
                Xóa bộ lọc
              </button>
            ) : null}
          </section>
        ) : null}

        {status === 'data' ? (
          <>
            <ul className="discovery-grid" aria-label="Danh sách nguồn cung đang mở">
              {items.map((listing) => (
                <li key={listing.id}>
                  <PublicSupplyCard listing={listing} />
                </li>
              ))}
            </ul>

            {meta.last_page > 1 ? (
              <nav className="discovery-pagination" aria-label="Phân trang nguồn cung">
                <button
                  className="button button--small button--outline"
                  type="button"
                  disabled={meta.current_page <= 1}
                  onClick={() => handlePageChange(meta.current_page - 1)}
                >
                  <ChevronLeft size={16} aria-hidden="true" focusable="false" />
                  <span>Trang trước</span>
                </button>

                <p className="discovery-pagination__info">
                  Trang {meta.current_page} / {meta.last_page}
                </p>

                <button
                  className="button button--small button--outline"
                  type="button"
                  disabled={meta.current_page >= meta.last_page}
                  onClick={() => handlePageChange(meta.current_page + 1)}
                >
                  <span>Trang sau</span>
                  <ChevronRight size={16} aria-hidden="true" focusable="false" />
                </button>
              </nav>
            ) : null}
          </>
        ) : null}
      </div>
    </div>
  )
}

export default PublicSupplyListPage
