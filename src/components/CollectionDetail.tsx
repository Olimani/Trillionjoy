import { useState } from 'react'
import { motion } from 'motion/react'
import { ArrowLeft, ArrowRight, Maximize2 } from 'lucide-react'
import { COLLECTIONS, formatNaira, getCollection, type CollectionSlug, type Img } from '../data/collections'
import { hrefFor, useRouter } from '../lib/router'
import { useOrder } from '../lib/order'
import { useSeo } from '../lib/seo'
import { Picture, Reveal, Star } from './ui'
import { TIER_STYLE } from './CollectionCard'
import ProductAccordion from './ProductAccordion'
import Lightbox from './Lightbox'
import sceneAll from '../assets/images/hero-grand-hall-collection.webp'
import sceneAll800 from '../assets/images/hero-grand-hall-collection-800.webp'

const COLLECTION_SCENE: Img = {
  src: sceneAll,
  srcSm: sceneAll800,
  w: 1672,
  h: 941,
  alt: 'The Silver, Gold and Diamond hampers presented together in a grand hall',
}

const ease = [0.22, 1, 0.36, 1] as const
const WORDS = ['One', 'Two', 'Three']

export default function CollectionDetail({ slug }: { slug: CollectionSlug }) {
  const c = getCollection(slug)
  const { navigate, goToSection } = useRouter()
  const { openOrder } = useOrder()
  const [lb, setLb] = useState<number | null>(null)
  const style = TIER_STYLE[slug]
  const isDiamond = slug === 'diamond'

  useSeo({
    title: `${c.name} Collection — ${formatNaira(c.price)} | Trillion Joy Luxury Hampers`,
    description: `${c.tagline} The Trillion Joy ${c.name} hamper: ${c.products.length} listed items presented in ${c.trunkLabel.toLowerCase()}. ${formatNaira(c.price)}. Order via WhatsApp.`,
    path: `/collections/${slug}`,
  })

  const gallery: Img[] = [
    { ...c.hamper, caption: `${c.name} Collection — the hamper` },
    ...(c.scene ? [{ ...c.scene, caption: `${c.name} Collection — presented` }] : []),
    { ...COLLECTION_SCENE, caption: 'The full Trillion Joy hamper collection, presented together' },
    { ...c.packaging, caption: `${c.name} packaging — ${c.trunkLabel.toLowerCase()} (presentation trunk${c.trunks > 1 ? 's' : ''}, shown closed)` },
  ]
  const others = COLLECTIONS.filter((o) => o.slug !== slug)

  const switchTo = (e: React.MouseEvent, s: CollectionSlug) => {
    e.preventDefault()
    navigate({ view: 'collection', slug: s })
  }

  return (
    <article aria-labelledby="collection-title">
      {/* ——— Hero ——— */}
      <section className="relative grid min-h-[100svh] bg-forest-deep text-cream lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]">
        <div className="relative z-10 flex flex-col justify-end px-5 pb-12 pt-28 sm:px-8 lg:px-12 lg:pb-16 lg:pt-36 xl:pl-[max(3rem,calc((100vw-1320px)/2+3rem))]">
          <nav aria-label="Collections" className="mb-10 flex flex-wrap items-center gap-2">
            <a
              href={hrefFor({ view: 'home' })}
              onClick={(e) => {
                e.preventDefault()
                goToSection('collections')
              }}
              className="mr-3 flex min-h-10 basis-full items-center gap-2 sm:basis-auto text-[12px] font-semibold uppercase tracking-[0.16em] text-cream/70 hover:text-cream"
            >
              <ArrowLeft className="size-4" strokeWidth={1.5} /> All collections
            </a>
            {COLLECTIONS.map((o) => (
              <a
                key={o.slug}
                href={hrefFor({ view: 'collection', slug: o.slug })}
                onClick={(e) => switchTo(e, o.slug)}
                aria-current={o.slug === slug ? 'page' : undefined}
                className={`min-h-10 border px-4 py-2 text-[12px] font-semibold uppercase tracking-[0.16em] transition-colors ${
                  o.slug === slug ? 'border-gold bg-gold text-forest-deep' : 'border-cream/25 text-cream/80 hover:border-cream'
                }`}
              >
                {o.name}
              </a>
            ))}
          </nav>

          <motion.div key={slug} initial={{ opacity: 0, y: 24 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.9, ease }}>
            <p className="eyebrow text-gold-soft">
              {c.tier} · Trillion Joy
            </p>
            <h1 id="collection-title" className="display mt-4 text-[clamp(3.6rem,10vw,7.5rem)]">
              {c.name}
              <span className="block text-[0.42em] font-normal italic text-cream/90">{c.tagline}</span>
            </h1>
            <span className={`mt-7 block h-[3px] w-16 ${style.rule}`} />
            <p className="mt-7 max-w-lg text-[16px] leading-relaxed text-cream/80 sm:text-[17px]">{c.description}</p>

            <dl className="mt-9 grid max-w-lg grid-cols-3 border-y border-cream/15">
              <div className="py-4 pr-2">
                <dt className="eyebrow text-[9px] text-cream/55">Price</dt>
                <dd className="mt-1 text-[clamp(1rem,3.6vw,1.35rem)] font-semibold tabular-nums">{formatNaira(c.price)}</dd>
              </div>
              <div className="border-l border-cream/15 py-4 pl-4">
                <dt className="eyebrow text-[9px] text-cream/55">Trunks</dt>
                <dd className="mt-1 text-[clamp(1rem,3.6vw,1.35rem)] font-semibold">{c.trunks}</dd>
              </div>
              <div className="border-l border-cream/15 py-4 pl-4">
                <dt className="eyebrow text-[9px] text-cream/55">Listed items</dt>
                <dd className="mt-1 text-[clamp(1rem,3.6vw,1.35rem)] font-semibold">{c.products.length}</dd>
              </div>
            </dl>

            <div className="mt-9 flex flex-col gap-3 sm:flex-row">
              <button type="button" onClick={() => openOrder(slug)} className="btn-gold">
                Order this collection
              </button>
              <a
                href="#inventory"
                onClick={(e) => {
                  e.preventDefault()
                  document.getElementById('inventory')?.scrollIntoView({ behavior: 'smooth' })
                }}
                className="btn-ghost-light"
              >
                See what’s inside
              </a>
            </div>
          </motion.div>
        </div>

        <div className="relative flex min-h-[46vh] items-center justify-center overflow-hidden bg-[radial-gradient(ellipse_at_50%_55%,#fbf9f4_0%,#ece5d6_60%,#d9cfba_100%)] px-5 py-12 lg:min-h-0 lg:px-10">
          {isDiamond && <div className="pointer-events-none absolute inset-0 bg-[linear-gradient(115deg,transparent_30%,rgba(255,255,255,0.55)_48%,transparent_62%)]" aria-hidden="true" />}
          <Star className={`absolute right-8 top-28 size-8 ${style.metal} opacity-70 max-lg:hidden`} />
          <motion.button
            key={slug}
            type="button"
            onClick={() => setLb(0)}
            className="group relative min-w-0 max-w-full"
            aria-label={`Enlarge the ${c.name} hamper photograph`}
            initial={{ opacity: 0, scale: 0.94 }}
            animate={{ opacity: 1, scale: 1 }}
            transition={{ duration: 1.2, ease }}
          >
            <Picture
              img={c.hamper}
              eager
              sizes="(max-width: 1024px) 100vw, 55vw"
              className="max-h-[68vh] w-auto max-w-full object-contain drop-shadow-[0_40px_40px_rgba(0,0,0,0.3)]"
            />
            <span className="absolute bottom-2 right-2 grid size-10 place-items-center bg-forest/85 text-cream opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100">
              <Maximize2 className="size-4" strokeWidth={1.5} />
            </span>
          </motion.button>
        </div>
      </section>

      {/* ——— Inventory ——— */}
      <section id="inventory" className="bg-cream py-20 sm:py-28" aria-labelledby="inventory-title">
        <div className="container-lux grid grid-cols-[minmax(0,1fr)] gap-12 lg:grid-cols-[300px_minmax(0,1fr)] lg:gap-16">
          <Reveal className="lg:sticky lg:top-28 lg:self-start">
            <p className="eyebrow text-claret">The contents</p>
            <h2 id="inventory-title" className="display mt-4 text-[clamp(2.2rem,4.5vw,3.4rem)] text-forest">
              Inside the {c.name} hamper
            </h2>
            <p className="mt-5 text-[15px] leading-relaxed text-stone">
              Every item listed in the {c.name} Collection, grouped for easy browsing. Search by name, filter by category, or view the full list in
              brochure order.
            </p>
            <div className="mt-8 hidden lg:block">
              <button type="button" onClick={() => setLb(0)} className="group block w-full bg-cream-deep p-4" aria-label={`Enlarge another view of the ${c.name} hamper`}>
                <Picture img={c.hamperAlt} sizes="300px" className="w-full object-contain transition-transform duration-700 group-hover:scale-[1.03]" />
              </button>
            </div>
          </Reveal>
          <Reveal delay={0.1}>
            <ProductAccordion key={slug} products={c.products} collectionName={c.name} />
          </Reveal>
        </div>
      </section>

      {/* ——— Gallery ——— */}
      <section className="bg-ivory py-20 sm:py-28" aria-labelledby="gallery-title">
        <div className="container-lux">
          <Reveal className="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
              <p className="eyebrow text-claret">Gallery</p>
              <h2 id="gallery-title" className="display mt-4 text-[clamp(2.2rem,4.5vw,3.4rem)] text-forest">
                The {c.name} Collection, up close
              </h2>
            </div>
            <p className="text-[14px] text-stone">Select any photograph to enlarge.</p>
          </Reveal>
          <div className={`mt-12 grid gap-4 sm:grid-cols-2 ${gallery.length === 4 ? 'lg:grid-cols-4' : 'lg:grid-cols-3'}`}>
            {gallery.map((g, i) => (
              <Reveal key={g.src} delay={i * 0.08}>
                <button
                  type="button"
                  onClick={() => setLb(i)}
                  className="group relative block aspect-square w-full overflow-hidden bg-[radial-gradient(ellipse_at_center,#fbf9f4,#e3dac8)]"
                  aria-label={`Enlarge: ${g.caption}`}
                >
                  <Picture
                    img={g}
                    sizes="(max-width: 640px) 100vw, 33vw"
                    className={`absolute inset-0 h-full w-full transition-transform duration-[1.1s] ease-lux group-hover:scale-[1.05] ${g.cutout ? 'object-contain p-6' : 'object-cover'}`}
                  />
                  <span className="absolute inset-x-0 bottom-0 bg-gradient-to-t from-forest-deep/85 to-transparent px-4 pb-3 pt-10 text-left text-[13px] text-cream opacity-0 transition-opacity duration-300 group-hover:opacity-100 group-focus-visible:opacity-100">
                    {g.caption}
                  </span>
                </button>
              </Reveal>
            ))}
          </div>
        </div>
      </section>

      {/* ——— Packaging ——— */}
      <section className="relative overflow-hidden bg-forest py-20 text-cream sm:py-28 grain" aria-labelledby="packaging-title">
        <div className="container-lux relative grid items-center gap-12 lg:grid-cols-2 lg:gap-20">
          <Reveal>
            <button
              type="button"
              onClick={() => setLb(gallery.length - 1)}
              className="group flex aspect-[5/4] w-full items-center justify-center bg-[radial-gradient(ellipse_at_50%_40%,#fbf9f4,#ddd3bf)] p-10"
              aria-label={`Enlarge the ${c.name} packaging photograph`}
            >
              <Picture
                img={c.packaging}
                sizes="(max-width: 1024px) 90vw, 45vw"
                className={`w-auto object-contain drop-shadow-[0_28px_24px_rgba(0,0,0,0.3)] transition-transform duration-[1.1s] group-hover:scale-[1.04] ${c.trunks === 1 ? 'max-h-[62%]' : 'max-h-full'}`}
              />
            </button>
          </Reveal>
          <Reveal delay={0.1}>
            <p className="eyebrow text-gold-soft">Packaging</p>
            <h2 id="packaging-title" className="display mt-4 text-[clamp(2.2rem,4.5vw,3.6rem)]">
              {WORDS[c.trunks - 1]} luxury trunk{c.trunks > 1 ? 's' : ''}.
            </h2>
            <div className="mt-6 flex gap-2" aria-hidden="true">
              {Array.from({ length: c.trunks }, (_, i) => (
                <span key={i} className="h-5 w-8 border border-gold bg-gold/25" />
              ))}
            </div>
            <p className="mt-6 max-w-md text-[17px] leading-relaxed text-cream/80">{c.packagingNote}</p>
            <p className="mt-3 max-w-md text-[14px] text-cream/55">
              The photograph shows the presentation trunk{c.trunks > 1 ? 's' : ''} closed; the contents are listed above.
            </p>
            <button type="button" onClick={() => openOrder(slug)} className="btn-gold mt-10">
              Order the {c.name} Collection
            </button>
          </Reveal>
        </div>
      </section>

      {/* ——— Other collections ——— */}
      <section className="bg-cream py-20 sm:py-28" aria-labelledby="others-title">
        <div className="container-lux">
          <Reveal>
            <p className="eyebrow text-claret">Continue exploring</p>
            <h2 id="others-title" className="display mt-4 text-[clamp(2.2rem,4.5vw,3.4rem)] text-forest">
              The other collections
            </h2>
          </Reveal>
          <div className="mt-12 grid gap-6 md:grid-cols-2">
            {others.map((o, i) => (
              <Reveal key={o.slug} delay={i * 0.1}>
                <a
                  href={hrefFor({ view: 'collection', slug: o.slug })}
                  onClick={(e) => switchTo(e, o.slug)}
                  className="group grid items-center gap-6 bg-ivory p-6 ring-1 ring-line transition-shadow hover:shadow-[0_30px_60px_-40px_rgba(16,41,30,0.5)] sm:grid-cols-[1.1fr_1fr] sm:p-8"
                >
                  <div className="flex aspect-[4/3] items-center justify-center bg-cream-deep p-4">
                    <Picture img={o.hamper} sizes="(max-width: 768px) 90vw, 25vw" className="max-h-full w-auto object-contain transition-transform duration-700 group-hover:scale-[1.04]" />
                  </div>
                  <div>
                    <span className={`block h-[3px] w-10 ${TIER_STYLE[o.slug].rule}`} />
                    <p className="eyebrow mt-4 text-[10px] text-stone">{o.tier}</p>
                    <p className="mt-1 font-serif text-[2.4rem] leading-none text-forest">{o.name}</p>
                    <p className="mt-2 font-serif text-[1.1rem] italic text-stone">{o.tagline}</p>
                    <p className="mt-4 text-[18px] font-semibold tabular-nums">{formatNaira(o.price)}</p>
                    <span className="link-underline mt-5 text-[12px] font-semibold uppercase tracking-[0.16em] text-forest">
                      View collection <ArrowRight className="size-4" strokeWidth={1.5} />
                    </span>
                  </div>
                </a>
              </Reveal>
            ))}
          </div>
        </div>
      </section>

      {/* Mobile sticky order bar */}
      <div className="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-cream/95 px-5 py-3 backdrop-blur-md lg:hidden" style={{ paddingBottom: 'max(0.75rem, env(safe-area-inset-bottom))' }}>
        <div className="flex items-center justify-between gap-4">
          <div className="min-w-0">
            <p className="truncate font-serif text-[1.3rem] leading-none text-forest">{c.name} Collection</p>
            <p className="mt-1 text-[14px] font-semibold tabular-nums">{formatNaira(c.price)}</p>
          </div>
          <button type="button" onClick={() => openOrder(slug)} className="btn-primary min-h-11 shrink-0 px-5">
            Order now
          </button>
        </div>
      </div>
      <div className="h-[76px] lg:hidden" aria-hidden="true" />

      <Lightbox images={gallery} index={lb} onClose={() => setLb(null)} onIndex={setLb} />
    </article>
  )
}
