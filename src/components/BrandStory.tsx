import { Reveal, Picture, Star } from './ui'
import { getCollection } from '../data/collections'

export default function BrandStory() {
  const silver = getCollection('silver')
  return (
    <section id="about" className="silk relative overflow-hidden py-24 sm:py-32" aria-labelledby="about-title">
      <div className="container-lux grid items-center gap-14 lg:grid-cols-[1.05fr_1fr] lg:gap-20">
        <Reveal className="relative order-2 lg:order-1">
          <div className="relative aspect-[4/3.4] overflow-hidden bg-forest">
            <Picture img={silver.scene!} className="h-full w-full object-cover object-[60%_60%]" sizes="(max-width: 1024px) 100vw, 50vw" />
            <div className="absolute inset-0 ring-1 ring-inset ring-gold/30" />
          </div>
          <div className="absolute -bottom-6 -right-3 hidden bg-forest px-7 py-6 text-cream sm:block lg:-right-8">
            <p className="eyebrow text-gold-soft">By Mani Productions</p>
            <p className="mt-2 font-serif text-2xl">Premium gifting, curated.</p>
          </div>
        </Reveal>

        <div className="order-1 lg:order-2">
          <Reveal>
            <p className="eyebrow text-claret">About Trillion Joy</p>
            <h2 id="about-title" className="display mt-5 text-[clamp(2.4rem,5vw,4rem)] text-forest">
              More than a gift.
              <br />
              <em className="font-normal italic">A lasting impression.</em>
            </h2>
          </Reveal>
          <Reveal delay={0.1} className="mt-8 space-y-5 text-[17px] leading-relaxed text-stone">
            <p>
              Trillion Joy is a premium gifting brand dedicated to creating great experiences. We curate beautifully presented hampers that combine
              essential household products, indulgent treats and elegant lifestyle gifts.
            </p>
            <p className="border-l-2 border-gold pl-5 font-serif text-[1.55rem] leading-snug text-forest">
              Our mission is simple: to make every gift a meaningful expression of appreciation.
            </p>
            <p>
              Designed for individuals, executives and corporate organisations, our tiered hamper collection offers thoughtfully curated gifting options for
              different needs and budgets.
            </p>
            <p>
              At Trillion Joy, we believe that the right gift does more than bring happiness in the moment; it leaves a memory that lasts well beyond the
              occasion.
            </p>
          </Reveal>
          <Reveal delay={0.2} className="mt-10 flex items-center gap-4 text-gold">
            <Star className="size-4" />
            <span className="h-px w-16 bg-gold/60" />
            <span className="eyebrow text-forest">Three collections · Silver · Gold · Diamond</span>
          </Reveal>
        </div>
      </div>
    </section>
  )
}
