import HeroSection from '../components/homepage/HeroSection'
import CuisineSection from '../components/homepage/CuisineSection'
import ClosingCtaSection from '../components/homepage/ClosingCtaSection'
import ExploreSection from '../components/homepage/ExploreSection'
import FarmingMapSection from '../components/homepage/FarmingMapSection'
import PeopleSection from '../components/homepage/PeopleSection'
import ProcessSection from '../components/homepage/ProcessSection'
import PublicStatsSection from '../components/homepage/PublicStatsSection'
import SpeciesSection from '../components/homepage/SpeciesSection'
import StorySection from '../components/homepage/StorySection'
import SupplySection from '../components/homepage/SupplySection'
import '../lib/motion/motion.css'

function HomePage() {
  return (
    <>
      <HeroSection />
      <StorySection />
      <PublicStatsSection />
      <SpeciesSection />
      <SupplySection />
      <ExploreSection />
      <PeopleSection />
      <CuisineSection />
      <ProcessSection />
      <FarmingMapSection />
      <ClosingCtaSection />
    </>
  )
}

export default HomePage
