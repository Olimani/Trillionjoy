import { COLLECTIONS } from '../data/collections'
import CollectionCard from './CollectionCard'
import { Reveal, SectionHeading } from './ui'

export default function CollectionShowcase() {
  return (
    <section id="collections" className="relative bg-cream py-24 sm:py-32" aria-label="The hamper collections">
      <div className="container-lux">
        <div className="flex flex-col justify-between gap-8 lg:flex-row lg:items-end">
          <SectionHeading eyebrow="The Hamper Collection" title="Three tiers of extraordinary." />
          <Reveal delay={0.1} className="max-w-md text-[16px] leading-relaxed text-stone lg:pb-2">
            Each collection is curated and presented in signature forest-green trunks. Choose a tier, see exactly what is inside, and order in minutes
            via WhatsApp.
          </Reveal>
        </div>

        <div className="mt-14 grid gap-8 md:grid-cols-2 xl:grid-cols-3 xl:gap-7">
          {COLLECTIONS.map((c, i) => (
            <Reveal key={c.slug} delay={i * 0.12} className={i === 2 ? 'md:col-span-2 xl:col-span-1' : ''}>
              <CollectionCard c={c} index={i} />
            </Reveal>
          ))}
        </div>
      </div>
    </section>
  )
}
