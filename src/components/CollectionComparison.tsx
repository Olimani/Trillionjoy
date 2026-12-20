import { useRef } from 'react'
import { ArrowRight, ChevronLeft, ChevronRight } from 'lucide-react'
import { COLLECTIONS, formatNaira, type Collection } from '../data/collections'
import { hrefFor, useRouter } from '../lib/router'
import { useOrder } from '../lib/order'
import { Picture, Reveal, SectionHeading } from './ui'
import { TIER_STYLE } from './CollectionCard'

const ROWS: { label: string; value: (c: Collection) => string }[] = [
  { label: 'Price', value: (c) => formatNaira(c.price) },
  { label: 'Presentation trunks', value: (c) => String(c.trunks) },
  { label: 'Listed inventory items', value: (c) => String(c.products.length) },
  { label: 'Collection identity', value: (c) => c.identity },
]

export default function CollectionComparison() {
  const { navigate } = useRouter()
  const { openOrder } = useOrder()
  const scroller = useRef<HTMLDivElement>(null)

  const view = (e: React.MouseEvent, c: Collection) => {
    e.preventDefault()
    navigate({ view: 'collection', slug: c.slug })
  }

  const step = (dir: 1 | -1) => {
    const el = scroller.current
    if (!el) return
    const card = el.querySelector<HTMLElement>('[data-card]')
    el.scrollBy({ left: dir * ((card?.offsetWidth ?? 300) + 16), behavior: 'smooth' })
  }

  return (
    <section id="compare" className="bg-ivory py-24 sm:py-32" aria-label="Compare the collections">
      <div className="container-lux">
        <SectionHeading
          eyebrow="Compare"
          title="Find your perfect expression of generosity."
          intro="See the three collections side by side. Each tier has its own character, so let the occasion, the recipient and the presentation guide your choice — not item count alone."
        />

        {/* Desktop table */}
        <Reveal className="mt-14 hidden md:block">
          <table className="w-full table-fixed border-collapse text-left">
            <caption className="sr-only">Comparison of the Silver, Gold and Diamond collections</caption>
            <thead>
              <tr>
                <th scope="col" className="w-[22%]" />
                {COLLECTIONS.map((c) => (
                  <th key={c.slug} scope="col" className="px-5 pb-6 align-bottom font-normal lg:px-8">
                    <span className={`mb-5 block h-[3px] w-12 ${TIER_STYLE[c.slug].rule}`} />
                    <div className="mb-5 flex h-28 items-end lg:h-36">
                      <Picture img={c.hamper} sizes="300px" className="max-h-full w-auto object-contain drop-shadow-[0_14px_14px_rgba(0,0,0,0.2)]" />
                    </div>
                    <span className="eyebrow text-[10px] text-stone">{c.tier}</span>
                    <span className="mt-1 block font-serif text-[2.4rem] font-medium leading-none text-forest">{c.name}</span>
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {ROWS.map((row) => (
                <tr key={row.label} className="border-t border-line">
                  <th scope="row" className="py-5 pr-4 text-[12px] font-semibold uppercase tracking-[0.14em] text-stone">
                    {row.label}
                  </th>
                  {COLLECTIONS.map((c) => (
                    <td
                      key={c.slug}
                      className={`px-5 py-5 lg:px-8 ${
                        row.label === 'Price' ? 'text-[22px] font-semibold tabular-nums text-ink' : row.label === 'Collection identity' ? 'font-serif text-[1.35rem] italic text-forest' : 'text-[17px] text-ink'
                      }`}
                    >
                      {row.label === 'Presentation trunks' ? <TrunkDots n={c.trunks} /> : null}
                      {row.value(c)}
                    </td>
                  ))}
                </tr>
              ))}
              <tr className="border-t border-line">
                <th scope="row" className="py-5 pr-4 text-[12px] font-semibold uppercase tracking-[0.14em] text-stone">
                  Packaging
                </th>
                {COLLECTIONS.map((c) => (
                  <td key={c.slug} className="px-5 py-5 text-[15px] text-stone lg:px-8">
                    {c.trunkLabel}, forest green with gold hardware
                  </td>
                ))}
              </tr>
              <tr className="border-t border-line">
                <td />
                {COLLECTIONS.map((c) => (
                  <td key={c.slug} className="space-y-2.5 px-5 pt-7 lg:px-8">
                    <a href={hrefFor({ view: 'collection', slug: c.slug })} onClick={(e) => view(e, c)} className="btn-primary w-full">
                      View Collection
                    </a>
                    <button type="button" onClick={() => openOrder(c.slug)} className="btn-outline w-full text-forest">
                      Order {c.name}
                    </button>
                  </td>
                ))}
              </tr>
            </tbody>
          </table>
        </Reveal>

        {/* Mobile: swipeable cards */}
        <div className="mt-12 md:hidden">
          <div ref={scroller} className="no-scrollbar -mx-5 flex snap-x snap-mandatory gap-4 overflow-x-auto px-5 pb-4" tabIndex={0} aria-label="Collection comparison cards — swipe to compare">
            {COLLECTIONS.map((c) => (
              <article key={c.slug} data-card className="w-[82vw] max-w-[340px] shrink-0 snap-center bg-cream p-6 ring-1 ring-line">
                <span className={`block h-[3px] w-12 ${TIER_STYLE[c.slug].rule}`} />
                <div className="my-5 flex h-36 items-center justify-center">
                  <Picture img={c.hamper} sizes="80vw" className="max-h-full w-auto object-contain" />
                </div>
                <p className="eyebrow text-[10px] text-stone">{c.tier}</p>
                <h3 className="font-serif text-[2.3rem] font-medium leading-none text-forest">{c.name}</h3>
                <dl className="mt-5 divide-y divide-line border-y border-line text-[14px]">
                  {ROWS.map((r) => (
                    <div key={r.label} className="flex items-baseline justify-between gap-4 py-3">
                      <dt className="text-stone">{r.label}</dt>
                      <dd className={`text-right font-semibold ${r.label === 'Collection identity' ? 'font-serif text-[1.1rem] font-medium italic text-forest' : 'text-ink'}`}>
                        {r.value(c)}
                      </dd>
                    </div>
                  ))}
                </dl>
                <div className="mt-5 space-y-2.5">
                  <a href={hrefFor({ view: 'collection', slug: c.slug })} onClick={(e) => view(e, c)} className="btn-primary w-full">
                    View Collection <ArrowRight className="size-4" strokeWidth={1.5} />
                  </a>
                  <button type="button" onClick={() => openOrder(c.slug)} className="btn-outline w-full text-forest">
                    Order {c.name}
                  </button>
                </div>
              </article>
            ))}
          </div>
          <div className="mt-4 flex justify-end gap-2">
            <button type="button" onClick={() => step(-1)} className="grid size-11 place-items-center border border-line text-forest" aria-label="Previous collection">
              <ChevronLeft className="size-5" strokeWidth={1.5} />
            </button>
            <button type="button" onClick={() => step(1)} className="grid size-11 place-items-center border border-line text-forest" aria-label="Next collection">
              <ChevronRight className="size-5" strokeWidth={1.5} />
            </button>
          </div>
        </div>
      </div>
    </section>
  )
}

function TrunkDots({ n }: { n: number }) {
  return (
    <span className="mr-3 inline-flex gap-1 align-middle" aria-hidden="true">
      {Array.from({ length: 3 }, (_, i) => (
        <span key={i} className={`h-3 w-4 ${i < n ? 'bg-forest' : 'bg-line'}`} />
      ))}
    </span>
  )
}
