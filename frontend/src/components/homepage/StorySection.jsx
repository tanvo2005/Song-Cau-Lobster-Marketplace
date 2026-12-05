import { Anchor, Handshake, Heart, ArrowRight } from 'lucide-react'
import { homepageContent } from '../../content/homepageContent'

const participantIcons = {
  anchor: Anchor,
  handshake: Handshake,
  heart: Heart,
}

function StorySection() {
  const { story } = homepageContent

  return (
    <section className="story-section" id={story.id} aria-labelledby="story-heading">
      <div className="page-container story-section__layout">
        <div className="story-section__copy">
          <h2 className="section-title" id="story-heading">
            {story.headingStart}{' '}
            <em>{story.headingHighlight}</em>{' '}
            {story.headingEnd}
          </h2>
          <p className="story-section__description">{story.description}</p>
          <a className="button button--pill story-section__action" href={story.actionHref}>
            {story.action}
            <ArrowRight aria-hidden="true" focusable="false" />
          </a>
        </div>

        <ul className="story-participants">
          {story.participants.map((participant) => {
            const Icon = participantIcons[participant.icon]

            return (
              <li className="story-participant" key={participant.title}>
                <div className="story-participant__heading">
                  <span className="story-participant__icon">
                    <Icon aria-hidden="true" focusable="false" />
                  </span>
                  <h3>{participant.title}</h3>
                </div>
                <p>{participant.description}</p>
              </li>
            )
          })}
        </ul>
      </div>
    </section>
  )
}

export default StorySection
