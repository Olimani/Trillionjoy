import { Globe, Mail, Phone } from 'lucide-react'
import { BUSINESS } from '../data/collections'
import { GENERAL_MESSAGE, whatsappLink } from '../hooks/useWhatsAppOrder'
import { useOrder } from '../lib/order'
import { Reveal, Star, WhatsAppIcon } from './ui'
import sceneImg from '../assets/images/silver-hamper-grand-hall.webp'

const ITEMS = [
  { icon: Phone, label: 'Telephone', value: BUSINESS.phone, href: `tel:${BUSINESS.phone}` },
  { icon: null, label: 'WhatsApp', value: BUSINESS.phone, href: whatsappLink(GENERAL_MESSAGE), external: true },
  { icon: Mail, label: 'Email', value: BUSINESS.email, href: `mailto:${BUSINESS.email}` },
  { icon: Globe, label: 'Website', value: BUSINESS.website, href: BUSINESS.mainSiteUrl, external: true },
]

export default function ContactSection() {
  const { openOrder } = useOrder()
  return (
    <section id="contact" className="relative isolate overflow-hidden bg-forest-deep py-24 text-cream sm:py-32" aria-label="Contact Trillion Joy">
      <img src={sceneImg} alt="" aria-hidden="true" loading="lazy" className="absolute inset-0 -z-20 h-full w-full object-cover opacity-25" />
      <div className="absolute inset-0 -z-10 bg-gradient-to-r from-forest-deep via-forest-deep/95 to-forest-deep/70" />
      <div className="container-lux grid gap-14 lg:grid-cols-[1.1fr_1fr] lg:items-center">
        <Reveal>
          <Star className="size-6 text-gold" />
          <p className="eyebrow mt-6 text-gold-soft">Order now</p>
          <h2 className="display mt-5 text-[clamp(2.4rem,5.4vw,4.6rem)]">Let us make your next gift extraordinary.</h2>
          <p className="mt-6 max-w-lg text-[17px] leading-relaxed text-cream/75">
            Speak with the Trillion Joy team about any collection, or begin an order and continue the conversation on WhatsApp.
          </p>
          <div className="mt-10 flex flex-col gap-3 sm:flex-row">
            <button type="button" onClick={() => openOrder()} className="btn-gold">
              Start an order
            </button>
            <a href={whatsappLink(GENERAL_MESSAGE)} target="_blank" rel="noopener noreferrer" className="btn-ghost-light">
              <WhatsAppIcon className="size-4" /> Chat on WhatsApp
            </a>
          </div>
        </Reveal>

        <Reveal delay={0.15}>
          <ul className="divide-y divide-cream/15 border-y border-cream/15">
            {ITEMS.map(({ icon: Icon, label, value, href, external }) => (
              <li key={label}>
                <a
                  href={href}
                  {...(external ? { target: '_blank', rel: 'noopener noreferrer' } : {})}
                  className="group flex items-center gap-5 py-6 transition-colors hover:text-gold-soft"
                >
                  <span className="grid size-12 shrink-0 place-items-center border border-gold/50 text-gold transition-colors group-hover:bg-gold group-hover:text-forest-deep">
                    {Icon ? <Icon className="size-5" strokeWidth={1.5} /> : <WhatsAppIcon className="size-5" />}
                  </span>
                  <span>
                    <span className="eyebrow block text-[10px] text-cream/55">{label}</span>
                    <span className="mt-1 block text-[18px] sm:text-[20px]">{value}</span>
                  </span>
                </a>
              </li>
            ))}
          </ul>
        </Reveal>
      </div>
    </section>
  )
}
