import coastalBlue from '../../assets/homepage/sacxanhvungbien.avif'
import seaCages from '../../assets/homepage/longbegiuabien.avif'
import coastalWorkers from '../../assets/homepage/nhipsongnguoilambien.avif'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'

const peopleImages = {
  coastalBlue,
  seaCages,
  coastalWorkers,
}

function PeopleSection() {
  const { people } = homepageContent

  return (
    <section className="people-section" id={people.id} aria-labelledby="people-heading">
      <div className="page-container">
        <Reveal className="section-intro people-section__intro">
          <div>
            <h2 className="section-title" id="people-heading">
              {people.headingStart}{' '}
              <em>{people.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{people.introduction}</p>
        </Reveal>

        <Reveal as="ul" variant="stagger" className="people-grid">
          {people.photos.map((photo, index) => (
            <li
              className="people-card"
              key={photo.caption}
              style={{ '--stagger-index': index }}
            >
              <img
                src={peopleImages[photo.image]}
                alt={photo.imageAlt}
                width={photo.imageDimensions.width}
                height={photo.imageDimensions.height}
                loading="lazy"
                decoding="async"
              />
              <p>{photo.caption}</p>
            </li>
          ))}
        </Reveal>
      </div>
    </section>
  )
}

export default PeopleSection
