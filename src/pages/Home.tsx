import Hero from '../components/Hero'
import BrandStory from '../components/BrandStory'
import CollectionShowcase from '../components/CollectionShowcase'
import CollectionComparison from '../components/CollectionComparison'
import PackagingGallery from '../components/PackagingGallery'
import CorporateGifting from '../components/CorporateGifting'
import ContactSection from '../components/ContactSection'
import { useSeo } from '../lib/seo'

export default function Home() {
  useSeo({
    title: 'Trillion Joy | Premium Luxury Hampers & Corporate Gifting Nigeria',
    description:
      'Discover the Trillion Joy Silver, Gold and Diamond luxury hamper collections. Exquisite gifts, premium experiences and unforgettable corporate gifting in Nigeria.',
    path: '/',
  })
  return (
    <>
      <Hero />
      <BrandStory />
      <CollectionShowcase />
      <CollectionComparison />
      <PackagingGallery />
      <CorporateGifting />
      <ContactSection />
    </>
  )
}
