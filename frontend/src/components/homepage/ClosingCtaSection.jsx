import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'

function ClosingCtaSection() {
  const { closingCta } = homepageContent

  return (
    <section className="closing-cta" aria-labelledby="closing-cta-heading">
      <div className="page-container">
        <Reveal className="closing-cta__panel">
          <div>
            <p className="closing-cta__eyebrow">{closingCta.eyebrow}</p>
            <h2 id="closing-cta-heading">{closingCta.heading}</h2>
            <p>{closingCta.description}</p>
          </div>
          <Link className="button closing-cta__action" to="/dang-ky">
            {closingCta.action}
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
        </Reveal>
      </div>
    </section>
  )
}

export default ClosingCtaSection
