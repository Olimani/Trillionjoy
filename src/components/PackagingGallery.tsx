import { useState } from 'react'
import { Maximize2 } from 'lucide-react'
import { COLLECTIONS } from '../data/collections'
import { Picture, Reveal, SectionHeading } from './ui'
import Lightbox from './Lightbox'
import { TIER_STYLE } from './CollectionCard'

export default function PackagingGallery() {
  const [idx, setIdx] = useState<number | null>(null)
  const images = COLLECTIONS.map((c) => c.packaging)

  return (
    <section id="experience" className="relative overflow-hidden bg-forest py-24 text-cream sm:py-32 grain" aria-label="The presentation experience">
      <div className="container-lux relative">
        <SectionHeading
          tone="light"
          eyebrow="The Experience"
          title="Beautifully presented. Unforgettable by design."
          intro="Luxury gifting is not only about what is inside. Every Trillion Joy hamper arrives in signature forest-green presentation trunks with gold hardware — one, two or three, according to the collection."
        />

        <div className="mt-16 grid gap-6 md:grid-cols-3 md:gap-5 lg:gap-8">
          {COLLECTIONS.map((c, i) => (
            <Reveal key={c.slug} delay={i * 0.12}>
              <button
                type="button"
                onClick={() => setIdx(i)}
                className="group block w-full text-left"
                aria-label={`Enlarge ${c.name} packaging photograph`}
              >
                <div className="relative flex aspect-[4/4.4] items-end justify-center overflow-hidden bg-[radial-gradient(ellipse_at_50%_35%,#fbf9f4,#e6dece)] px-8 pb-8 pt-10">
                  <Picture
                    img={c.packaging}
                    sizes="(max-width: 768px) 90vw, 33vw"
                    className={`w-auto object-contain drop-shadow-[0_26px_22px_rgba(0,0,0,0.3)] transition-transform duration-[1.2s] ease-lux group-hover:scale-[1.04] ${
                      c.trunks === 1 ? 'max-h-[52%]' : c.trunks === 2 ? 'max-h-[82%]' : 'max-h-[96%]'
                    }`}
                  />
                  <span className="absolute right-4 top-4 grid size-10 place-items-center bg-forest/85 text-cream opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">
                    <Maximize2 className="size-4" strokeWidth={1.5} />
                  </span>
                </div>
                <div className="mt-6 flex items-start gap-4">
                  <span className={`mt-2 h-[3px] w-8 shrink-0 ${TIER_STYLE[c.slug].rule}`} />
                  <div>
                    <p className="font-serif text-[1.9rem] leading-none">{c.name}</p>
                    <p className="mt-2 text-[15px] text-cream/75">
                      {c.trunks === 1 ? 'One' : c.trunks === 2 ? 'Two' : 'Three'} forest-green luxury trunk{c.trunks > 1 ? 's' : ''} with gold hardware
                    </p>
                  </div>
                </div>
              </button>
            </Reveal>
          ))}
        </div>
        <p className="mt-10 text-[13px] text-cream/55">Packaging photographs from the Trillion Joy brochure. Tap any image to enlarge.</p>
      </div>
      <Lightbox images={images} index={idx} onClose={() => setIdx(null)} onIndex={setIdx} />
    </section>
  )
}
