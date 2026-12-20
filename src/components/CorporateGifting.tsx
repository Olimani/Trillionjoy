import { getCollection } from '../data/collections'
import { CORPORATE_MESSAGE, whatsappLink } from '../hooks/useWhatsAppOrder'
import { Picture, Reveal, WhatsAppIcon } from './ui'

const USE_CASES = [
  { t: 'Executive gifting', d: 'A considered gesture for leaders, board members and senior partners.' },
  { t: 'Client appreciation', d: 'Thank the clients who make your year, with a gift that is remembered.' },
  { t: 'Employee recognition', d: 'Celebrate the people behind your milestones.' },
  { t: 'Corporate celebrations', d: 'Mark anniversaries, launches and season’s greetings in style.' },
  { t: 'Business partnerships', d: 'Honour the relationships that move your business forward.' },
  { t: 'Special occasions', d: 'For every moment that deserves more than an ordinary gift.' },
]

export default function CorporateGifting() {
  const diamond = getCollection('diamond')
  return (
    <section id="corporate" className="bg-cream py-24 sm:py-32" aria-label="Corporate gifting">
      <div className="container-lux">
        <div className="grid gap-14 lg:grid-cols-[1fr_1.1fr] lg:gap-20">
          <div>
            <Reveal>
              <p className="eyebrow text-claret">Corporate Gifting</p>
              <h2 className="display mt-5 text-[clamp(2.4rem,5vw,4.2rem)] text-forest">Make every relationship more meaningful.</h2>
              <p className="mt-6 max-w-xl text-[17px] leading-relaxed text-stone">
                From executive appreciation to client recognition and special corporate celebrations, Trillion Joy creates memorable gifting experiences
                designed to communicate appreciation and leave lasting impressions.
              </p>
              <a href={whatsappLink(CORPORATE_MESSAGE)} target="_blank" rel="noopener noreferrer" className="btn-primary mt-10">
                <WhatsAppIcon className="size-4" />
                Enquire about corporate gifting
              </a>
              <p className="mt-3 text-[13px] text-stone">Opens a WhatsApp conversation with the Trillion Joy team.</p>
            </Reveal>
            <Reveal delay={0.15} className="relative mt-14 hidden overflow-hidden bg-cream-deep lg:block">
              <div className="aspect-[16/10] p-6">
                <Picture img={diamond.hamperAlt} sizes="45vw" className="h-full w-full object-contain drop-shadow-[0_20px_20px_rgba(0,0,0,0.25)]" />
              </div>
            </Reveal>
          </div>

          <div className="grid content-start gap-px self-start bg-line sm:grid-cols-2">
            {USE_CASES.map((u, i) => (
              <Reveal key={u.t} delay={i * 0.06} className="h-full">
                <div className="group h-full bg-cream p-7 transition-colors duration-500 hover:bg-forest sm:p-8">
                  <span className="font-serif text-[15px] italic text-gold">{String(i + 1).padStart(2, '0')}</span>
                  <h3 className="mt-6 font-serif text-[1.75rem] leading-tight text-forest transition-colors group-hover:text-cream">{u.t}</h3>
                  <p className="mt-3 text-[15px] leading-relaxed text-stone transition-colors group-hover:text-cream/75">{u.d}</p>
                </div>
              </Reveal>
            ))}
          </div>
        </div>
      </div>
    </section>
  )
}
