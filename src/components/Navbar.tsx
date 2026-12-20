import { useEffect, useState } from 'react'
import { AnimatePresence, motion } from 'motion/react'
import { Menu, X } from 'lucide-react'
import { Logo, WhatsAppIcon } from './ui'
import { useRouter } from '../lib/router'
import { useOrder } from '../lib/order'
import { BUSINESS } from '../data/collections'
import { whatsappLink, GENERAL_MESSAGE } from '../hooks/useWhatsAppOrder'

export const NAV_ITEMS = [
  { id: 'top', label: 'Home' },
  { id: 'collections', label: 'Collections' },
  { id: 'experience', label: 'The Experience' },
  { id: 'corporate', label: 'Corporate Gifting' },
  { id: 'about', label: 'About Us' },
  { id: 'contact', label: 'Contact' },
]

export default function Navbar() {
  const { route, goToSection } = useRouter()
  const { openOrder } = useOrder()
  const [scrolled, setScrolled] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  const [active, setActive] = useState('top')

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 40)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  // Active-section indicator (home view only)
  useEffect(() => {
    if (route.view !== 'home') {
      setActive('collections')
      return
    }
    const els = NAV_ITEMS.map((n) => document.getElementById(n.id)).filter(Boolean) as HTMLElement[]
    const io = new IntersectionObserver(
      (entries) => {
        const vis = entries.filter((e) => e.isIntersecting).sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0]
        if (vis) setActive(vis.target.id)
      },
      { rootMargin: '-40% 0px -55% 0px', threshold: [0, 0.25, 0.5] },
    )
    els.forEach((el) => io.observe(el))
    return () => io.disconnect()
  }, [route])

  useEffect(() => {
    document.body.style.overflow = menuOpen ? 'hidden' : ''
    if (!menuOpen) return
    const onKey = (e: KeyboardEvent) => e.key === 'Escape' && setMenuOpen(false)
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [menuOpen])

  const go = (id: string) => {
    setMenuOpen(false)
    goToSection(id)
  }

  const solid = scrolled || route.view === 'collection'
  const textTone = solid ? 'text-forest' : 'text-cream'

  return (
    <>
      <header
        className={`fixed inset-x-0 top-0 z-50 transition-all duration-500 ease-lux ${
          solid ? 'border-b border-line/70 bg-cream/95 shadow-[0_8px_30px_-20px_rgba(16,41,30,0.45)] backdrop-blur-md' : 'bg-gradient-to-b from-black/40 to-transparent'
        }`}
      >
        <nav className="container-lux flex h-[72px] items-center justify-between gap-6 lg:h-[84px]" aria-label="Main">
          <a
            href="#top"
            onClick={(e) => {
              e.preventDefault()
              go('top')
            }}
            className="shrink-0"
            aria-label="Trillion Joy — home"
          >
            <Logo tone={solid ? 'dark' : 'light'} className="w-[84px] lg:w-[96px]" />
          </a>

          <ul className="hidden items-center gap-8 xl:gap-10 lg:flex">
            {NAV_ITEMS.map((item) => (
              <li key={item.id}>
                <a
                  href={`#${item.id}`}
                  onClick={(e) => {
                    e.preventDefault()
                    go(item.id)
                  }}
                  aria-current={active === item.id ? 'true' : undefined}
                  className={`relative py-2 text-[12px] font-semibold uppercase tracking-[0.18em] transition-colors ${textTone} ${
                    active === item.id ? 'opacity-100' : 'opacity-75 hover:opacity-100'
                  }`}
                >
                  {item.label}
                  <span
                    className={`absolute -bottom-0.5 left-0 h-px bg-gold transition-all duration-500 ease-lux ${active === item.id ? 'w-full' : 'w-0'}`}
                  />
                </a>
              </li>
            ))}
          </ul>

          <div className="flex items-center gap-3">
            <button
              type="button"
              onClick={() => go('collections')}
              className={`hidden lg:inline-flex ${solid ? 'btn-primary' : 'btn-ghost-light'}`}
            >
              Explore Collections
            </button>
            <button type="button" onClick={() => openOrder()} className={`lg:hidden btn min-h-10 px-4 text-[11px] ${solid ? 'bg-forest text-cream' : 'bg-cream text-forest'}`}>
              Order
            </button>
            <button
              type="button"
              onClick={() => setMenuOpen(true)}
              className={`grid size-11 place-items-center lg:hidden ${textTone}`}
              aria-label="Open menu"
              aria-expanded={menuOpen}
            >
              <Menu className="size-6" strokeWidth={1.5} />
            </button>
          </div>
        </nav>
      </header>

      <AnimatePresence>
        {menuOpen && (
          <motion.div
            role="dialog"
            aria-modal="true"
            aria-label="Menu"
            className="fixed inset-0 z-[60] flex flex-col bg-forest-deep text-cream lg:hidden"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.35 }}
          >
            <div className="container-lux flex h-[72px] items-center justify-between">
              <Logo tone="light" className="w-[84px]" />
              <button type="button" onClick={() => setMenuOpen(false)} className="grid size-11 place-items-center" aria-label="Close menu">
                <X className="size-6" strokeWidth={1.5} />
              </button>
            </div>
            <ul className="container-lux mt-8 flex-1 space-y-1">
              {NAV_ITEMS.map((item, i) => (
                <motion.li key={item.id} initial={{ opacity: 0, x: 24 }} animate={{ opacity: 1, x: 0 }} transition={{ delay: 0.06 * i + 0.1, duration: 0.5 }}>
                  <a
                    href={`#${item.id}`}
                    onClick={(e) => {
                      e.preventDefault()
                      go(item.id)
                    }}
                    className="flex items-baseline justify-between border-b border-cream/10 py-4 font-serif text-[2rem] leading-tight"
                  >
                    {item.label}
                    {active === item.id && <span className="size-1.5 rounded-full bg-gold" />}
                  </a>
                </motion.li>
              ))}
            </ul>
            <div className="container-lux space-y-3 pb-10">
              <button type="button" onClick={() => { setMenuOpen(false); openOrder() }} className="btn-gold w-full">
                Order a Collection
              </button>
              <a href={whatsappLink(GENERAL_MESSAGE)} target="_blank" rel="noopener noreferrer" className="btn-ghost-light w-full">
                <WhatsAppIcon className="size-4" /> WhatsApp {BUSINESS.phone}
              </a>
            </div>
          </motion.div>
        )}
      </AnimatePresence>
    </>
  )
}
