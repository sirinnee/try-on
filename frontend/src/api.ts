export type Language = 'darija_latin' | 'darija_arabic' | 'fr'

export interface CatalogProduct {
  name: string
  price: number
  aliases: string[]
}

export interface Shop {
  id: string
  email: string
  name: string
  deliveryFee: number
  catalog: CatalogProduct[]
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

export type OrderStatus = 'pending' | 'confirmed' | 'change_requested' | 'cancelled' | 'delivered' | 'refused'

export interface SavedOrder extends Analysis {
  id: string
  status: OrderStatus
  lastReply: string | null
  createdAt: string
  updatedAt: string
  message: string
}

export interface Session {
  token: string
  shop: Shop
}

const TOKEN_KEY = 'confirmi.token'

export class SignedOut extends Error {}

export function savedToken(): string | null {
  return localStorage.getItem(TOKEN_KEY)
}

export function forgetToken(): void {
  localStorage.removeItem(TOKEN_KEY)
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const token = savedToken()
  const headers: Record<string, string> = { 'Content-Type': 'application/json' }
  if (token) headers.Authorization = `Bearer ${token}`

  const response = await fetch(path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) })
  const data = await response.json().catch(() => ({}))
  if (response.status === 401 && token) {
    forgetToken()
    throw new SignedOut(data.error ?? 'Session expirée, reconnectez-vous.')
  }
  if (!response.ok) {
    throw new Error(data.error ?? `Erreur ${response.status}`)
  }
  return data as T
}

async function startSession(promise: Promise<Session>): Promise<Session> {
  const session = await promise
  localStorage.setItem(TOKEN_KEY, session.token)
  return session
}

export const api = {
  register: (email: string, password: string, shopName: string) =>
    startSession(request<Session>('POST', '/api/auth/register', { email, password, shopName })),
  login: (email: string, password: string) => startSession(request<Session>('POST', '/api/auth/login', { email, password })),
  logout: async () => {
    await request('POST', '/api/auth/logout').catch(() => undefined)
    forgetToken()
  },
  shop: () => request<Shop>('GET', '/api/shop'),
  saveShop: (name: string, deliveryFee: number, catalog: CatalogProduct[]) =>
    request<Shop>('PUT', '/api/shop', { name, deliveryFee, catalog }),
  listOrders: () => request<SavedOrder[]>('GET', '/api/orders'),
  receiveOrder: (message: string, language: Language) => request<SavedOrder>('POST', '/api/orders', { message, language }),
  replyToOrder: (orderId: string, reply: string) => request<SavedOrder>('POST', `/api/orders/${orderId}/reply`, { reply }),
  markDelivery: (orderId: string, outcome: 'delivered' | 'refused') =>
    request<SavedOrder>('POST', `/api/orders/${orderId}/delivery`, { outcome }),
}

/** Opens WhatsApp with the (possibly edited) message, from the seller's own phone. */
export function whatsAppLink(phoneDisplay: string, text: string): string {
  const digits = phoneDisplay.replace(/\D/g, '')
  return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`
}
