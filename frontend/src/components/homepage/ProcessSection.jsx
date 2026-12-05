import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { homepageContent } from '../../content/homepageContent'

function ProcessSection() {
  const { process } = homepageContent

  return (
    <section className="process-section" id={process.id} aria-labelledby="process-heading">
      <div className="page-container">
        <div className="process-section__intro">
          <p className="section-eyebrow">{process.eyebrow}</p>
          <h2 className="section-title" id="process-heading">{process.heading}</h2>
          <p>{process.introduction}</p>
        </div>

        <ol className="process-steps">
          {process.steps.map((step) => (
            <li className="process-step" key={step.number}>
              <span className="process-step__number" aria-hidden="true">{step.number}</span>
              <h3>{step.title}</h3>
              <p>{step.description}</p>
            </li>
          ))}
        </ol>

        <div className="process-section__actions">
          <Link className="button" to="/dang-ky">
            {process.supplyAction}
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
          <Link className="button button--outline" to="/dang-ky">
            {process.quoteAction}
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
        </div>
      </div>
    </section>
  )
}

export default ProcessSection
