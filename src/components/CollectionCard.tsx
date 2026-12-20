import { ArrowRight } from 'lucide-react'
import { formatNaira, type Collection } from '../data/collections'
import { hrefFor, useRouter } from '../lib/router'
import { useOrder } from '../lib/order'
import { Picture } from './ui'

/** Visual identity per tier — restrained metallic accents */
export const TIER_STYLE: Record<Collection['slug'], { rule: string; chip: string; glow: string; metal: string }> = {
  silver: { rule: 'bg-[#A9ADB1]', chip: 'border-[#A9ADB1] text-[#5f6366]', glow: 'rgba(169,173,177,0.35)', metal: 'text-[#8b9094]' },
  gold: { rule: 'bg-gold', chip: 'border-gold text-[#8a6d22]', glow: 'rgba(199,163,75,0.35)', metal: 'text-gold' },
  diamond: { rule: 'bg-gradient-to-r from-[#c9ced3] via-[#f1f3f5] to-[#aeb4ba]', chip: 'border-[#b9c0c7] text-[#4c5560]', glow: 'rgba(214,220,226,0.55)', metal: 'text-[#9aa3ad]' },
}

export default function CollectionCard({ c, index }: { c: Collection; index: number }) {
  const { navigate } = useRouter()
  const { openOrder } = useOrder()
  const style = TIER_STYLE[c.slug]
  const href = hrefFor({ view: 'collection', slug: c.slug })
  const open = (e: React.MouseEvent) => {
    e.preventDefault()
    navigate({ view: 'collection', slug: c.slug })
  }

  return (
    <article className="group relative flex h-full flex-col bg-ivory shadow-[0_30px_60px_-45px_rgba(16,41,30,0.5)] ring-1 ring-line/70 transition-shadow duration-500 hover:shadow-[0_40px_80px_-40px_rgba(16,41,30,0.55)]">
      <span className={`absolute inset-x-0 top-0 h-[3px] ${style.rule}`} aria-hidden="true" />
      <a href={href} onClick={open} className="relative block overflow-hidden bg-cream-deep" aria-label={`View the ${c.name} Collection`} tabIndex={-1}>
        <div
          className="absolute inset-0"
          style={{ background: `radial-gradient(ellipse at 50% 70%, ${style.glow}, transparent 70%)` }}
          aria-hidden="true"
        />
        <div className="relative flex aspect-[4/3] items-center justify-center p-6 sm:p-8">
          <Picture
            img={c.hamper}
            sizes="(max-width: 768px) 92vw, (max-width: 1280px) 33vw, 420px"
            className="max-h-full w-auto object-contain drop-shadow-[0_24px_24px_rgba(0,0,0,0.25)] transition-transform duration-[1.2s] ease-lux group-hover:scale-[1.04]"
          />
        </div>
        <span className="absolute left-5 top-5 eyebrow text-[10px] text-forest/70">
          {c.tier} · 0{index + 1}
        </span>
      </a>

      <div className="flex flex-1 flex-col p-7 sm:p-8">
        <div className="flex items-baseline justify-between gap-4">
          <h3 className="font-serif text-[2.6rem] font-medium leading-none text-forest">{c.name}</h3>
          <p className="text-right text-[19px] font-semibold tracking-tight text-ink tabular-nums">{formatNaira(c.price)}</p>
        </div>
        <p className={`mt-3 font-serif text-[1.25rem] italic ${style.metal === 'text-gold' ? 'text-[#8a6d22]' : 'text-stone'}`}>{c.tagline}</p>
        <p className="mt-4 text-[15px] leading-relaxed text-stone">{c.summary}</p>

        <dl className="mt-6 grid grid-cols-2 border-y border-line text-[13px]">
          <div className="py-3.5 pr-3">
            <dt className="text-stone">Packaging</dt>
            <dd className="mt-0.5 font-semibold text-forest">{c.trunkLabel}</dd>
          </div>
          <div className="border-l border-line py-3.5 pl-4">
            <dt className="text-stone">Listed items</dt>
            <dd className="mt-0.5 font-semibold text-forest">{c.products.length}</dd>
          </div>
        </dl>

        <div className="mt-auto grid grid-cols-[1fr_auto] gap-3 pt-7">
          <a href={href} onClick={open} className="btn-primary px-5 tracking-[0.16em]">
            View Collection <ArrowRight className="size-4 transition-transform group-hover:translate-x-1" strokeWidth={1.5} />
          </a>
          <button type="button" onClick={() => openOrder(c.slug)} className="btn-outline text-forest sm:px-5">
            Order
          </button>
        </div>
      </div>
    </article>
  )
}
