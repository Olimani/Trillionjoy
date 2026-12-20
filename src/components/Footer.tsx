import { BUSINESS, COLLECTIONS, formatNaira } from '../data/collections'
import { hrefFor, useRouter } from '../lib/router'
import { Logo } from './ui'
import { NAV_ITEMS } from './Navbar'

export default function Footer() {
  const { navigate, goToSection } = useRouter()
  return (
    <footer className="bg-ink text-cream/70">
      <div className="container-lux grid gap-12 py-16 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1.2fr] lg:py-20">
        <div>
          <Logo tone="light" className="w-[110px]" />
          <p className="mt-6 max-w-xs text-[14px] leading-relaxed">
            Trillion Joy is a premium gifting brand by Mani Productions, curating beautifully presented luxury hampers for individuals, executives and
            corporate organisations.
          </p>
        </div>

        <nav aria-label="Footer">
          <p className="eyebrow text-[10px] text-gold-soft">Explore</p>
          <ul className="mt-5 space-y-3 text-[14px]">
            {NAV_ITEMS.map((n) => (
              <li key={n.id}>
                <a
                  href={`#${n.id}`}
                  onClick={(e) => {
                    e.preventDefault()
                    goToSection(n.id)
                  }}
                  className="hover:text-cream"
                >
                  {n.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>

        <div>
          <p className="eyebrow text-[10px] text-gold-soft">Collections</p>
          <ul className="mt-5 space-y-3 text-[14px]">
            {COLLECTIONS.map((c) => (
              <li key={c.slug}>
                <a
                  href={hrefFor({ view: 'collection', slug: c.slug })}
                  onClick={(e) => {
                    e.preventDefault()
                    navigate({ view: 'collection', slug: c.slug })
                  }}
                  className="flex justify-between gap-3 hover:text-cream"
                >
                  <span>{c.name}</span>
                  <span className="tabular-nums text-cream/45">{formatNaira(c.price)}</span>
                </a>
              </li>
            ))}
            <li>
              <a
                href="#corporate"
                onClick={(e) => {
                  e.preventDefault()
                  goToSection('corporate')
                }}
                className="hover:text-cream"
              >
                Corporate gifting
              </a>
            </li>
          </ul>
        </div>

        <div>
          <p className="eyebrow text-[10px] text-gold-soft">Contact</p>
          <ul className="mt-5 space-y-3 text-[14px]">
            <li>
              <a href={`tel:${BUSINESS.phone}`} className="hover:text-cream">
                {BUSINESS.phone}
              </a>
            </li>
            <li>
              <a href={`mailto:${BUSINESS.email}`} className="hover:text-cream">
                {BUSINESS.email}
              </a>
            </li>
            <li>
              <a href={BUSINESS.mainSiteUrl} target="_blank" rel="noopener noreferrer" className="hover:text-cream">
                {BUSINESS.website}
              </a>
            </li>
            {/* Instagram: add the official profile URL here once confirmed — intentionally not invented. */}
          </ul>
        </div>
      </div>
      <div className="border-t border-cream/10">
        <div className="container-lux flex flex-col justify-between gap-2 py-6 text-[12px] text-cream/45 sm:flex-row">
          <p>© 2026 Trillion Joy. All Rights Reserved.</p>
          <p>A Mani Productions brand</p>
        </div>
      </div>
    </footer>
  )
}
