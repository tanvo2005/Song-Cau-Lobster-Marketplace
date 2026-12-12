import { useCallback, useEffect, useRef, useState } from 'react'
import { ChevronLeft, ChevronRight, Image as ImageIcon } from 'lucide-react'

/**
 * Thư viện ảnh cho trang chi tiết nguồn cung (S3-05).
 * Hỗ trợ chọn thumbnail, nút Trước/Sau >= 44px và điều hướng bàn phím ArrowLeft / ArrowRight
 * khi focus nằm trong vùng điều khiển thư viện ảnh.
 * @param {{ images: Array<{ id: number, url: string }>, title: string }} props
 */
export function SupplyImageGallery({ images, title }) {
  const safeImages = Array.isArray(images) ? images : []
  const [activeIndex, setActiveIndex] = useState(0)
  const galleryRef = useRef(null)

  const currentIndex = activeIndex < safeImages.length ? activeIndex : 0
  const currentImage = safeImages[currentIndex] || null
  const hasMultiple = safeImages.length > 1

  const showPrevious = useCallback(() => {
    if (safeImages.length <= 1) return
    setActiveIndex((prev) => (prev - 1 + safeImages.length) % safeImages.length)
  }, [safeImages.length])

  const showNext = useCallback(() => {
    if (safeImages.length <= 1) return
    setActiveIndex((prev) => (prev + 1) % safeImages.length)
  }, [safeImages.length])

  useEffect(() => {
    if (!hasMultiple) {
      return undefined
    }

    const handleKeyDown = (event) => {
      const container = galleryRef.current
      if (!container || !container.contains(document.activeElement)) {
        return
      }

      if (event.key === 'ArrowRight') {
        event.preventDefault()
        showNext()
      } else if (event.key === 'ArrowLeft') {
        event.preventDefault()
        showPrevious()
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    return () => document.removeEventListener('keydown', handleKeyDown)
  }, [hasMultiple, showNext, showPrevious])

  if (!currentImage) {
    return (
      <section className="detail-gallery" aria-label="Thư viện ảnh nguồn cung">
        <div className="detail-gallery__stage detail-gallery__stage--empty">
          <ImageIcon size={36} aria-hidden="true" focusable="false" />
          <p className="detail-gallery__empty-text">Tin đăng chưa có hình ảnh minh họa</p>
        </div>
      </section>
    )
  }

  return (
    <section ref={galleryRef} className="detail-gallery" aria-label="Thư viện ảnh nguồn cung">
      <div className="detail-gallery__stage">
        <img
          className="detail-gallery__main-image"
          src={currentImage.url}
          alt={`${title} — Ảnh ${currentIndex + 1} / ${safeImages.length}`}
          width="800"
          height="600"
          loading="eager"
          decoding="async"
        />

        {hasMultiple ? (
          <>
            <button
              className="detail-gallery__nav detail-gallery__nav--prev"
              type="button"
              aria-label="Ảnh trước"
              onClick={showPrevious}
            >
              <ChevronLeft size={20} aria-hidden="true" focusable="false" />
            </button>
            <button
              className="detail-gallery__nav detail-gallery__nav--next"
              type="button"
              aria-label="Ảnh tiếp theo"
              onClick={showNext}
            >
              <ChevronRight size={20} aria-hidden="true" focusable="false" />
            </button>
            <span className="detail-gallery__counter" aria-live="polite">
              {currentIndex + 1} / {safeImages.length}
            </span>
          </>
        ) : null}
      </div>

      {hasMultiple ? (
        <ul className="detail-gallery__thumbs" aria-label="Chọn ảnh nguồn cung">
          {safeImages.map((image, index) => (
            <li key={image.id}>
              <button
                className={`detail-gallery__thumb${index === currentIndex ? ' detail-gallery__thumb--active' : ''}`}
                type="button"
                aria-label={`Xem ảnh ${index + 1} / ${safeImages.length}`}
                aria-pressed={index === currentIndex}
                onClick={() => setActiveIndex(index)}
              >
                <img
                  src={image.url}
                  alt=""
                  width="120"
                  height="90"
                  loading="lazy"
                  decoding="async"
                />
              </button>
            </li>
          ))}
        </ul>
      ) : null}
    </section>
  )
}
