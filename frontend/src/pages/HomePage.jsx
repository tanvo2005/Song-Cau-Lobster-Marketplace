import HeroSection from '../components/homepage/HeroSection'
import CuisineSection from '../components/homepage/CuisineSection'
import ClosingCtaSection from '../components/homepage/ClosingCtaSection'
import ExploreSection from '../components/homepage/ExploreSection'
import PeopleSection from '../components/homepage/PeopleSection'
import ProcessSection from '../components/homepage/ProcessSection'
import SpeciesSection from '../components/homepage/SpeciesSection'
import StorySection from '../components/homepage/StorySection'
import SupplySection from '../components/homepage/SupplySection'

function HomePage() {
  return (
    <>
      <HeroSection />
      <StorySection />
      <SpeciesSection />
      <SupplySection />
      <ExploreSection />
      <PeopleSection />
      <CuisineSection />
      <ProcessSection />
      <ClosingCtaSection />
    </>
  )
}

export default HomePage
