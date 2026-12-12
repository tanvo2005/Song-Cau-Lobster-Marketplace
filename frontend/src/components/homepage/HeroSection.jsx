import { MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'
import heroImage from '../../assets/homepage/optimized/banner_home.webp'
import { homepageContent } from '../../content/homepageContent'

function HeroSection() {
  const { hero } = homepageContent

  return (
    <section className="hero-section" aria-labelledby="hero-heading">
      <img
        className="hero-section__image"
        src={heroImage}
        alt={hero.imageAlt}
        width="4000"
        height="3000"
        loading="eager"
        fetchpriority="high"
        decoding="async"
      />
      <div className="hero-section__overlay" aria-hidden="true" />
      <div className="hero-section__inner page-container">
        <div className="hero-section__eyebrow">
          <span className="hero-section__badge">{hero.badge}</span>
          <span className="hero-section__origin">{hero.origin}</span>
        </div>
        <h1 className="hero-section__heading" id="hero-heading">
          <span className="sr-only">{hero.accessiblePrefix}</span>
          {hero.headlineStart}{' '}
          <span className="hero-section__highlight">{hero.headlineHighlight}</span>
        </h1>
        <p className="hero-section__description">{hero.description}</p>
        <div className="hero-section__actions">
          <Link className="button hero-section__primary-action" to="/nguon-cung">
            {hero.primaryAction}
          </Link>
          <a className="button hero-section__secondary-action" href="#cau-chuyen">
            {hero.secondaryAction}
          </a>
        </div>
        <p className="hero-section__location">
          <MapPin aria-hidden="true" focusable="false" />
          <span>{hero.location}</span>
        </p>
      </div>
    </section>
  )
}

export default HeroSection
