import { useEffect, useRef, useState } from 'react'
import { AnimatePresence, motion } from 'motion/react'
import { ArrowLeft, Check, Minus, Plus, X } from 'lucide-react'
import { COLLECTIONS, formatNaira, getCollection, type CollectionSlug } from '../data/collections'
import { buildOrderMessage, whatsappLink, type OrderDetails } from '../hooks/useWhatsAppOrder'
import { useOrder } from '../lib/order'
import { Picture, WhatsAppIcon } from './ui'
import { TIER_STYLE } from './CollectionCard'

type Errors = Partial<Record<'fullName' | 'phone' | 'email' | 'location' | 'quantity', string>>

const EMPTY: OrderDetails = { fullName: '', phone: '', email: '', quantity: 1, location: '', date: '', notes: '' }
const MAX_QTY = 99

const todayISO = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function validate(o: OrderDetails): Errors {
  const e: Errors = {}
  if (o.fullName.trim().length < 2) e.fullName = 'Please enter your full name.'
  const digits = o.phone.replace(/[^\d]/g, '')
  if (!digits) e.phone = 'Please enter a phone number we can reach you on.'
  else if (digits.length < 10 || digits.length > 15) e.phone = 'Please enter a valid phone number, e.g. 0803 123 4567.'
  if (o.email.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(o.email.trim())) e.email = 'Please check the email address.'
  if (o.location.trim().length < 3) e.location = 'Please enter a delivery location.'
  if (!Number.isInteger(o.quantity) || o.quantity < 1 || o.quantity > MAX_QTY) e.quantity = `Quantity must be between 1 and ${MAX_QTY}.`
  return e
}

declare global {
  interface Window {
    claude?: { hot?: { snapshot: (fn: () => unknown) => void; ready?: (fn: (d: unknown) => void) => void; data?: unknown } }
  }
}

export default function OrderModal() {
  const { open, slug: initialSlug, closeOrder } = useOrder()
  const [slug, setSlug] = useState<CollectionSlug>(initialSlug)
  const [form, setForm] = useState<OrderDetails>(EMPTY)
  const [errors, setErrors] = useState<Errors>({})
  const [step, setStep] = useState<'details' | 'summary' | 'sent'>('details')
  const panelRef = useRef<HTMLDivElement>(null)
  const firstFieldRef = useRef<HTMLInputElement>(null)

  // keep the selected collection in sync with whichever "Order" button was pressed
  useEffect(() => {
    if (open) {
      setSlug(initialSlug)
      setStep('details')
      setErrors({})
    }
  }, [open, initialSlug])

  // Preserve an unsent draft across live preview reloads (where supported)
  useEffect(() => {
    const hot = window.claude?.hot
    if (!hot) return
    hot.ready?.((d) => {
      const saved = d as { form?: OrderDetails; slug?: CollectionSlug } | undefined
      if (saved?.form) setForm({ ...EMPTY, ...saved.form })
      if (saved?.slug) setSlug(saved.slug)
    })
  }, [])
  useEffect(() => {
    window.claude?.hot?.snapshot(() => ({ form, slug }))
  }, [form, slug])

  useEffect(() => {
    if (!open) return
    const prev = document.activeElement as HTMLElement | null
    document.body.style.overflow = 'hidden'
    const t = setTimeout(() => firstFieldRef.current?.focus(), 350)
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') closeOrder()
      if (e.key === 'Tab' && panelRef.current) {
        const f = panelRef.current.querySelectorAll<HTMLElement>('button, a[href], input, select, textarea, [tabindex]:not([tabindex="-1"])')
        if (!f.length) return
        const first = f[0]
        const last = f[f.length - 1]
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault()
          last.focus()
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault()
          first.focus()
        }
      }
    }
    window.addEventListener('keydown', onKey)
    return () => {
      clearTimeout(t)
      window.removeEventListener('keydown', onKey)
      document.body.style.overflow = ''
      prev?.focus()
    }
  }, [open, closeOrder])

  const c = getCollection(slug)
  const set = <K extends keyof OrderDetails>(k: K, v: OrderDetails[K]) => {
    setForm((f) => ({ ...f, [k]: v }))
    if (errors[k as keyof Errors]) setErrors((e) => ({ ...e, [k]: undefined }))
  }

  const submitDetails = (e: React.FormEvent) => {
    e.preventDefault()
    const errs = validate(form)
    setErrors(errs)
    if (Object.keys(errs).length) {
      const firstKey = Object.keys(errs)[0]
      document.getElementById(`order-${firstKey}`)?.focus()
      return
    }
    setStep('summary')
    panelRef.current?.scrollTo({ top: 0 })
  }

  const message = buildOrderMessage(c, form)
  const link = whatsappLink(message)

  return (
    <AnimatePresence>
      {open && (
        <motion.div className="fixed inset-0 z-[70] flex justify-end" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} transition={{ duration: 0.3 }}>
          <button type="button" className="absolute inset-0 bg-forest-deep/60 backdrop-blur-[2px]" onClick={closeOrder} aria-label="Close order form" tabIndex={-1} />
          <motion.div
            ref={panelRef}
            role="dialog"
            aria-modal="true"
            aria-labelledby="order-title"
            className="relative flex h-full w-full max-w-[560px] flex-col overflow-y-auto bg-cream shadow-2xl"
            initial={{ x: '100%' }}
            animate={{ x: 0 }}
            exit={{ x: '100%' }}
            transition={{ duration: 0.5, ease: [0.22, 1, 0.36, 1] }}
          >
            <div className="sticky top-0 z-10 flex items-center justify-between border-b border-line bg-cream/95 px-6 py-4 backdrop-blur sm:px-8">
              <div className="flex items-center gap-3">
                {step === 'summary' && (
                  <button type="button" onClick={() => setStep('details')} className="grid size-10 place-items-center text-forest" aria-label="Back to your details">
                    <ArrowLeft className="size-5" strokeWidth={1.5} />
                  </button>
                )}
                <div>
                  <p className="eyebrow text-[10px] text-claret">{step === 'details' ? 'Step 1 of 2 · Your details' : step === 'summary' ? 'Step 2 of 2 · Review' : 'Enquiry sent to WhatsApp'}</p>
                  <h2 id="order-title" className="font-serif text-[1.7rem] leading-tight text-forest">
                    {step === 'sent' ? 'Continue on WhatsApp' : 'Order a collection'}
                  </h2>
                </div>
              </div>
              <button type="button" onClick={closeOrder} className="grid size-11 place-items-center text-forest" aria-label="Close order form">
                <X className="size-6" strokeWidth={1.5} />
              </button>
            </div>

            {step === 'details' && (
              <form onSubmit={submitDetails} noValidate className="flex flex-1 flex-col px-6 py-7 sm:px-8">
                <fieldset>
                  <legend className="label">Collection</legend>
                  <div className="grid grid-cols-3 gap-2">
                    {COLLECTIONS.map((o) => (
                      <label
                        key={o.slug}
                        className={`relative flex cursor-pointer flex-col border p-3 transition-colors has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-gold ${
                          slug === o.slug ? 'border-forest bg-forest text-cream' : 'border-line bg-ivory hover:border-forest'
                        }`}
                      >
                        <input type="radio" name="collection" value={o.slug} checked={slug === o.slug} onChange={() => setSlug(o.slug)} className="sr-only" />
                        <span className={`mb-2 block h-[2px] w-6 ${TIER_STYLE[o.slug].rule}`} />
                        <span className="font-serif text-[1.35rem] leading-none">{o.name}</span>
                        <span className={`mt-1.5 text-[11px] font-semibold tabular-nums sm:text-[12px] ${slug === o.slug ? 'text-gold-soft' : 'text-stone'}`}>{formatNaira(o.price)}</span>
                      </label>
                    ))}
                  </div>
                </fieldset>

                <div className="mt-5 flex items-center gap-4 bg-cream-deep p-4">
                  <div className="flex h-16 w-24 shrink-0 items-center justify-center">
                    <Picture img={c.hamper} sizes="120px" className="max-h-full w-auto object-contain" />
                  </div>
                  <div className="text-[13px] leading-snug text-stone">
                    <p className="font-semibold text-forest">{c.name} Collection</p>
                    <p>
                      {c.products.length} listed items · {c.trunkLabel}
                    </p>
                  </div>
                </div>

                <div className="mt-6 grid gap-5">
                  <Field id="fullName" label="Full name" error={errors.fullName} required>
                    <input ref={firstFieldRef} id="order-fullName" name="name" autoComplete="name" className="field" value={form.fullName} onChange={(e) => set('fullName', e.target.value)} aria-invalid={!!errors.fullName} aria-describedby={errors.fullName ? 'err-fullName' : undefined} />
                  </Field>
                  <div className="grid gap-5 sm:grid-cols-2">
                    <Field id="phone" label="Phone number" error={errors.phone} required>
                      <input id="order-phone" type="tel" name="tel" inputMode="tel" autoComplete="tel" placeholder="0803 123 4567" className="field" value={form.phone} onChange={(e) => set('phone', e.target.value)} aria-invalid={!!errors.phone} aria-describedby={errors.phone ? 'err-phone' : undefined} />
                    </Field>
                    <Field id="email" label="Email" optional error={errors.email}>
                      <input id="order-email" type="email" name="email" autoComplete="email" className="field" value={form.email} onChange={(e) => set('email', e.target.value)} aria-invalid={!!errors.email} aria-describedby={errors.email ? 'err-email' : undefined} />
                    </Field>
                  </div>
                  <Field id="quantity" label="Quantity" error={errors.quantity} required>
                    <div className="flex w-fit items-stretch border border-line bg-ivory">
                      <button type="button" onClick={() => set('quantity', Math.max(1, form.quantity - 1))} className="grid size-12 place-items-center text-forest disabled:opacity-30" disabled={form.quantity <= 1} aria-label="Decrease quantity">
                        <Minus className="size-4" />
                      </button>
                      <input
                        id="order-quantity"
                        type="number"
                        inputMode="numeric"
                        min={1}
                        max={MAX_QTY}
                        className="w-16 border-x border-line bg-transparent text-center text-[16px] font-semibold tabular-nums focus:outline-none [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
                        value={Number.isNaN(form.quantity) ? '' : form.quantity}
                        onChange={(e) => set('quantity', parseInt(e.target.value, 10))}
                        aria-invalid={!!errors.quantity}
                      />
                      <button type="button" onClick={() => set('quantity', Math.min(MAX_QTY, (form.quantity || 0) + 1))} className="grid size-12 place-items-center text-forest disabled:opacity-30" disabled={form.quantity >= MAX_QTY} aria-label="Increase quantity">
                        <Plus className="size-4" />
                      </button>
                    </div>
                  </Field>
                  <Field id="location" label="Delivery location" error={errors.location} required>
                    <input id="order-location" name="address" autoComplete="street-address" placeholder="Area, city / state" className="field" value={form.location} onChange={(e) => set('location', e.target.value)} aria-invalid={!!errors.location} aria-describedby={errors.location ? 'err-location' : undefined} />
                  </Field>
                  <Field id="date" label="Preferred delivery date" optional>
                    <input id="order-date" type="date" min={todayISO()} className="field" value={form.date} onChange={(e) => set('date', e.target.value)} />
                  </Field>
                  <Field id="notes" label="Additional instructions" optional>
                    <textarea id="order-notes" rows={3} className="field resize-y" placeholder="Gift message, recipient name, timing…" value={form.notes} onChange={(e) => set('notes', e.target.value)} />
                  </Field>
                </div>

                <div className="mt-8 border-t border-line pt-6">
                  <div className="flex items-baseline justify-between">
                    <span className="text-[13px] text-stone">
                      {c.name} · {formatNaira(c.price)} × {Number.isInteger(form.quantity) && form.quantity > 0 ? form.quantity : '—'}
                    </span>
                    <span className="text-[22px] font-semibold tabular-nums text-ink">
                      {Number.isInteger(form.quantity) && form.quantity > 0 ? formatNaira(c.price * form.quantity) : '—'}
                    </span>
                  </div>
                  <button type="submit" className="btn-primary mt-5 w-full">
                    Review order
                  </button>
                </div>
              </form>
            )}

            {step === 'summary' && (
              <div className="flex flex-1 flex-col px-6 py-7 sm:px-8">
                <div className="bg-forest p-6 text-cream">
                  <p className="eyebrow text-[10px] text-gold-soft">Your selection</p>
                  <div className="mt-3 flex items-end justify-between gap-4">
                    <p className="font-serif text-[2.2rem] leading-none">{c.name} Collection</p>
                    <p className="text-[13px] text-cream/70">× {form.quantity}</p>
                  </div>
                  <p className="mt-4 border-t border-cream/15 pt-4 text-[24px] font-semibold tabular-nums">{formatNaira(c.price * form.quantity)}</p>
                  <p className="text-[12px] text-cream/60">{formatNaira(c.price)} per collection · {c.trunkLabel.toLowerCase()}</p>
                </div>

                <dl className="mt-6 divide-y divide-line border-y border-line text-[14px]">
                  {[
                    ['Name', form.fullName],
                    ['Phone', form.phone],
                    ['Email', form.email],
                    ['Delivery location', form.location],
                    ['Preferred date', form.date ? new Date(form.date + 'T00:00').toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' }) : ''],
                    ['Instructions', form.notes],
                  ]
                    .filter(([, v]) => v.trim())
                    .map(([k, v]) => (
                      <div key={k} className="grid grid-cols-[130px_1fr] gap-4 py-3">
                        <dt className="text-stone">{k}</dt>
                        <dd className="break-words text-ink">{v}</dd>
                      </div>
                    ))}
                </dl>

                <details className="mt-6 text-[13px]">
                  <summary className="cursor-pointer font-semibold text-forest">Preview the WhatsApp message</summary>
                  <pre className="mt-3 whitespace-pre-wrap bg-ivory p-4 font-sans text-[13px] leading-relaxed text-ink ring-1 ring-line">{message}</pre>
                </details>

                <p className="mt-6 text-[13px] leading-relaxed text-stone">
                  Continuing opens WhatsApp with this message ready to send to Trillion Joy ({'08140880218'}). Your order is confirmed only once the Trillion Joy
                  team replies with next steps — no payment is taken on this website.
                </p>

                <div className="mt-auto space-y-3 pt-8">
                  <a href={link} target="_blank" rel="noopener noreferrer" onClick={() => setStep('sent')} className="btn w-full bg-[#1f7a4d] text-white hover:bg-[#186640]">
                    <WhatsAppIcon className="size-5" /> Continue to WhatsApp
                  </a>
                  <button type="button" onClick={() => setStep('details')} className="btn-outline w-full text-forest">
                    Edit details
                  </button>
                </div>
              </div>
            )}

            {step === 'sent' && (
              <div className="flex flex-1 flex-col px-6 py-10 sm:px-8">
                <span className="grid size-14 place-items-center bg-forest text-gold-soft">
                  <Check className="size-6" />
                </span>
                <h3 className="mt-6 font-serif text-[2rem] leading-tight text-forest">Your enquiry is ready in WhatsApp.</h3>
                <p className="mt-4 text-[15px] leading-relaxed text-stone">
                  Please press <strong className="text-ink">send</strong> in WhatsApp if you haven’t already. The Trillion Joy team will reply to confirm availability, delivery and
                  payment for your {c.name} Collection order.
                </p>
                <p className="mt-4 text-[14px] text-stone">
                  WhatsApp didn’t open?{' '}
                  <a href={link} target="_blank" rel="noopener noreferrer" className="font-semibold text-forest underline underline-offset-4">
                    Try again
                  </a>{' '}
                  or call <a href="tel:08140880218" className="font-semibold text-forest underline underline-offset-4">08140880218</a>.
                </p>
                <div className="mt-auto space-y-3 pt-10">
                  <button
                    type="button"
                    onClick={() => {
                      setForm(EMPTY)
                      closeOrder()
                    }}
                    className="btn-primary w-full"
                  >
                    Done
                  </button>
                  <button type="button" onClick={() => setStep('summary')} className="btn-outline w-full text-forest">
                    Back to summary
                  </button>
                </div>
              </div>
            )}
          </motion.div>
        </motion.div>
      )}
    </AnimatePresence>
  )
}

function Field({ id, label, error, required, optional, children }: { id: string; label: string; error?: string; required?: boolean; optional?: boolean; children: React.ReactNode }) {
  return (
    <div>
      <label htmlFor={`order-${id}`} className="label">
        {label}
        {required && <span className="text-claret"> *</span>}
        {optional && <span className="ml-1 font-normal normal-case tracking-normal text-stone/70">(optional)</span>}
      </label>
      {children}
      {error && (
        <p id={`err-${id}`} className="mt-1.5 text-[13px] text-claret" role="alert">
          {error}
        </p>
      )}
    </div>
  )
}
