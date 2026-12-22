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

export type OrderStatus = 'pending' | 'confirmed' | 'change_requested' | 'cancelled' | 'delivered' | 'refused'

export interface SavedOrder extends Analysis {
  id: string
  status: OrderStatus
  lastReply: string | null
  createdAt: string
  updatedAt: string
  message: string
}

async function request<T>(path: string, body?: unknown): Promise<T> {
  const response = await fetch(path, body === undefined ? {} : {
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
  receiveOrder: (shopId: string, message: string, shop: Shop, catalog: CatalogProduct[], language: Language) =>
    request<SavedOrder>(`/api/shops/${shopId}/orders`, { message, shop, catalog, language }),
  listOrders: (shopId: string) => request<SavedOrder[]>(`/api/shops/${shopId}/orders`),
  replyToOrder: (shopId: string, orderId: string, reply: string) =>
    request<SavedOrder>(`/api/shops/${shopId}/orders/${orderId}/reply`, { reply }),
  markDelivery: (shopId: string, orderId: string, outcome: 'delivered' | 'refused') =>
    request<SavedOrder>(`/api/shops/${shopId}/orders/${orderId}/delivery`, { outcome }),
  analyze: (message: string, shop: Shop, catalog: CatalogProduct[], language: Language) =>
    request<Analysis>('/api/orders/analyze', { message, shop, catalog, language }),
  classifyReply: (reply: string) => request<{ intent: ReplyIntent }>('/api/replies/classify', { reply }),
  recordOutcome: (phone: string, outcome: 'delivered' | 'refused', shopId: string) =>
    request<{ recorded: boolean }>('/api/outcomes', { phone, outcome, shopId }),
}

/** Opens WhatsApp with the (possibly edited) message, from the seller's own phone. */
export function whatsAppLink(phoneDisplay: string, text: string): string {
  const digits = phoneDisplay.replace(/\D/g, '')
  return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`
}
