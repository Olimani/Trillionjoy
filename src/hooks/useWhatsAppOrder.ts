import { BUSINESS, formatNaira, type Collection } from '../data/collections'

export interface OrderDetails {
  fullName: string
  phone: string
  email: string
  quantity: number
  location: string
  date: string
  notes: string
}

const formatDate = (iso: string) => {
  if (!iso) return ''
  const [y, m, d] = iso.split('-').map(Number)
  return new Date(y, m - 1, d).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' })
}

export function buildOrderMessage(c: Collection, o: OrderDetails): string {
  const lines = [
    'Hello Trillion Joy,',
    '',
    `I would like to place an order for the ${c.name} Collection.`,
    '',
    `Collection: ${c.name}`,
    `Price: ${formatNaira(c.price)}`,
    `Quantity: ${o.quantity}`,
  ]
  if (o.quantity > 1) lines.push(`Collection value: ${formatNaira(c.price * o.quantity)}`)
  lines.push(`Customer Name: ${o.fullName.trim()}`, `Phone Number: ${o.phone.trim()}`)
  if (o.email.trim()) lines.push(`Email: ${o.email.trim()}`)
  lines.push(`Delivery Location: ${o.location.trim()}`)
  if (o.date) lines.push(`Preferred Delivery Date: ${formatDate(o.date)}`)
  if (o.notes.trim()) lines.push(`Additional Instructions: ${o.notes.trim()}`)
  lines.push('', 'Please provide the next steps for completing my order.', '', 'Thank you.')
  return lines.join('\n')
}

export const whatsappLink = (message: string) =>
  `https://wa.me/${BUSINESS.phoneIntl}?text=${encodeURIComponent(message)}`

export const CORPORATE_MESSAGE =
  'Hello Trillion Joy,\n\nI would like to enquire about corporate gifting with the Trillion Joy hamper collections.\n\nCompany:\nOccasion:\nApproximate number of gifts:\n\nThank you.'

export const GENERAL_MESSAGE = 'Hello Trillion Joy,\n\nI would like to know more about your hamper collections.\n\nThank you.'

/** Convenience hook so components share one place for order links */
export function useWhatsAppOrder() {
  return { buildOrderMessage, whatsappLink, formatDate }
}
