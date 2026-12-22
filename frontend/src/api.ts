export type Language = 'darija_latin' | 'darija_arabic' | 'fr'

export interface CatalogProduct {
  name: string
  price: number
  aliases: string[]
}

export interface Shop {
  name: string
  deliveryFee: number
}

export interface Analysis {
  order: {
    customerName: string | null
    phone: string | null
    phoneIsMobile: boolean | null
    governorate: string | null
    address: string | null
    items: { name: string; quantity: number; size: string | null; color: string | null; unitPrice: number | null; total: number | null }[]
    itemsTotal: number | null
    missingFields: string[]
  }
  history: { delivered: number; refused: number; shopsSeen: number; refusalRate: number | null }
  risk: { score: number; level: 'low' | 'medium' | 'high'; reasons: { code: string; points: number; label: string }[] }
  confirmation: { text: string; language: Language; whatsappUrl: string | null }
  parser: string
}

export type ReplyIntent = 'confirmed' | 'cancelled' | 'change_requested' | 'unclear'

async function post<T>(path: string, body: unknown): Promise<T> {
  const response = await fetch(path, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  })
  const data = await response.json()
  if (!response.ok) {
    throw new Error(data.error ?? `Erreur ${response.status}`)
  }
  return data as T
}

export const api = {
  analyze: (message: string, shop: Shop, catalog: CatalogProduct[], language: Language) =>
    post<Analysis>('/api/orders/analyze', { message, shop, catalog, language }),
  classifyReply: (reply: string) => post<{ intent: ReplyIntent }>('/api/replies/classify', { reply }),
  recordOutcome: (phone: string, outcome: 'delivered' | 'refused', shopId: string) =>
    post<{ recorded: boolean }>('/api/outcomes', { phone, outcome, shopId }),
}

/** Opens WhatsApp with the (possibly edited) message, from the seller's own phone. */
export function whatsAppLink(phoneDisplay: string, text: string): string {
  const digits = phoneDisplay.replace(/\D/g, '')
  return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`
}
