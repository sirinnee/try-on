import { useCallback, useEffect, useMemo, useState } from 'react'
import { api, SignedOut, whatsAppLink, type CatalogProduct, type Language, type OrderStatus, type SavedOrder, type Shop } from './api'

const FIELD_LABELS: Record<string, string> = {
  customerName: 'Nom',
  phone: 'Téléphone',
  governorate: 'Gouvernorat',
  address: 'Adresse',
  items: 'Articles',
}

const LEVEL_LABELS = { low: 'Risque faible', medium: 'Risque moyen', high: 'Risque élevé' } as const

const STATUS_LABELS: Record<OrderStatus, string> = {
  pending: 'À confirmer',
  confirmed: 'Confirmée',
  change_requested: 'Changement demandé',
  cancelled: 'Annulée',
  delivered: 'Livrée',
  refused: 'Refusée',
}

const STATUS_HINTS: Record<OrderStatus, string> = {
  pending: "Envoyez le message de confirmation, puis collez la réponse du client.",
  confirmed: 'Commande confirmée : vous pouvez préparer le colis.',
  change_requested: 'Le client veut changer quelque chose : vérifiez avec lui.',
  cancelled: 'Le client a annulé : ne pas envoyer.',
  delivered: 'Colis livré. Merci, le réseau apprend.',
  refused: 'Colis refusé. Les autres boutiques seront prévenues.',
}

const EXAMPLE = "Aslema, nheb zouz robe taille M k7al.\nEsmi Amira Ben Salah\nAdresse: route de Gremda km 4, Sfax\n98 123 456"

function useStored<T>(key: string, initial: T): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(() => {
    const saved = localStorage.getItem(key)
    return saved ? (JSON.parse(saved) as T) : initial
  })
  useEffect(() => localStorage.setItem(key, JSON.stringify(value)), [key, value])
  return [value, setValue]
}

/** One product per line: "Robe longue ; 79 ; robe, rouba" */
function parseCatalog(text: string): CatalogProduct[] {
  return text
    .split('\n')
    .map((line) => line.split(';').map((part) => part.trim()))
    .filter(([name, price]) => name && price && !Number.isNaN(Number(price.replace(',', '.'))))
    .map(([name, price, aliases = '']) => ({
      name,
      price: Number(price.replace(',', '.')),
      aliases: aliases.split(',').map((a) => a.trim()).filter(Boolean),
    }))
}

function catalogToText(catalog: CatalogProduct[]): string {
  return catalog.map((p) => [p.name, String(p.price).replace('.', ','), p.aliases.join(', ')].filter(Boolean).join(' ; ')).join('\n')
}

function formatDate(iso: string): string {
  return new Date(iso).toLocaleString('fr-TN', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })
}

interface Props {
  shop: Shop
  onShopChange: (shop: Shop) => void
  onSignOut: () => void
}

export default function App({ shop, onShopChange, onSignOut }: Props) {
  const [shopName, setShopName] = useState(shop.name)
  const [deliveryFee, setDeliveryFee] = useState(shop.deliveryFee)
  const [catalogText, setCatalogText] = useState(() => catalogToText(shop.catalog))
  const [saved, setSaved] = useState<string | null>(null)
  const [language, setLanguage] = useStored<Language>('confirmi.language', 'darija_latin')
  const [view, setView] = useState<'new' | 'list'>('new')
  const [message, setMessage] = useState('')
  const [orders, setOrders] = useState<SavedOrder[]>([])
  const [selected, setSelected] = useState<SavedOrder | null>(null)
  const [confirmationText, setConfirmationText] = useState('')
  const [reply, setReply] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const catalog = useMemo(() => parseCatalog(catalogText), [catalogText])
  const toConfirm = orders.filter((o) => o.status === 'pending' || o.status === 'change_requested').length

  const refresh = useCallback(async () => {
    try {
      setOrders(await api.listOrders())
    } catch (e) {
      if (e instanceof SignedOut) onSignOut()
      else setError(e instanceof Error ? e.message : String(e))
    }
  }, [onSignOut])

  useEffect(() => {
    void refresh()
  }, [refresh])

  function open(order: SavedOrder) {
    setSelected(order)
    setConfirmationText(order.confirmation.text)
    setReply('')
    setError(null)
  }

  function updated(order: SavedOrder) {
    setSelected(order)
    setOrders((list) => [order, ...list.filter((o) => o.id !== order.id)].sort((a, b) => b.createdAt.localeCompare(a.createdAt)))
  }

  async function run(action: () => Promise<void>) {
    setBusy(true)
    setError(null)
    try {
      await action()
    } catch (e) {
      if (e instanceof SignedOut) onSignOut()
      else setError(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy(false)
    }
  }

  const saveShop = () => run(async () => {
    const updatedShop = await api.saveShop(shopName, deliveryFee, catalog)
    onShopChange(updatedShop)
    setSaved('Enregistré.')
  })

  const receive = () => run(async () => {
    const order = await api.receiveOrder(message, language)
    updated(order)
    open(order)
    setMessage('')
  })

  const sendReply = () => run(async () => {
    if (!selected) return
    updated(await api.replyToOrder(selected.id, reply))
    setReply('')
  })

  const deliver = (outcome: 'delivered' | 'refused') => run(async () => {
    if (!selected) return
    updated(await api.markDelivery(selected.id, outcome))
  })

  const order = selected?.order
  const closed = selected ? ['cancelled', 'delivered', 'refused'].includes(selected.status) : false

  return (
    <main>
      <header className="row spread">
        <div>
          <h1>Confirmi</h1>
          <p>{shop.name} · {shop.email}</p>
        </div>
        <button className="ghost" onClick={onSignOut}>Se déconnecter</button>
      </header>

      <details className="card" open={shop.catalog.length === 0}>
        <summary>Ma boutique et mes produits</summary>
        <label>
          Nom de la boutique
          <input value={shopName} onChange={(e) => { setShopName(e.target.value); setSaved(null) }} maxLength={80} />
        </label>
        <label>
          Frais de livraison (DT)
          <input type="number" min="0" step="0.5" value={deliveryFee} onChange={(e) => { setDeliveryFee(Number(e.target.value)); setSaved(null) }} />
        </label>
        <label>
          Produits, un par ligne : nom ; prix ; autres noms
          <textarea rows={4} placeholder={'Robe longue ; 79 ; robe, rouba, فستان\nSac à main ; 45,5 ; sac'} value={catalogText} onChange={(e) => { setCatalogText(e.target.value); setSaved(null) }} dir="auto" />
        </label>
        <div className="row spread">
          <small>{catalog.length} produit(s) reconnu(s). {saved}</small>
          <button onClick={saveShop} disabled={busy}>Enregistrer</button>
        </div>
      </details>

      <nav className="tabs">
        <button className={view === 'new' ? 'active' : ''} onClick={() => setView('new')}>Nouvelle commande</button>
        <button className={view === 'list' ? 'active' : ''} onClick={() => { setView('list'); void refresh() }}>
          Commandes ({orders.length}){toConfirm > 0 && <span className="count">{toConfirm} à confirmer</span>}
        </button>
      </nav>

      {view === 'new' && (
        <section className="card">
          <h2>Le message du client</h2>
          <textarea rows={6} placeholder="Collez ici le message reçu sur Instagram, Facebook ou WhatsApp" value={message} onChange={(e) => setMessage(e.target.value)} dir="auto" />
          <div className="row">
            <select value={language} onChange={(e) => setLanguage(e.target.value as Language)} aria-label="Langue du message de confirmation">
              <option value="darija_latin">Darija (lettres latines)</option>
              <option value="darija_arabic">Darija (arabe)</option>
              <option value="fr">Français</option>
            </select>
            <button className="ghost" onClick={() => setMessage(EXAMPLE)}>Exemple</button>
            <button onClick={receive} disabled={busy || !message.trim()}>{busy ? 'Analyse…' : 'Analyser et garder'}</button>
          </div>
        </section>
      )}

      {view === 'list' && (
        <section className="card">
          <h2>Mes commandes</h2>
          {orders.length === 0 ? <p className="muted">Aucune commande pour le moment.</p> : (
            <ul className="orders">
              {orders.map((o) => (
                <li key={o.id} className={selected?.id === o.id ? 'selected' : ''}>
                  <button className="order-row" onClick={() => open(o)}>
                    <span className="when">{formatDate(o.createdAt)}</span>
                    <span className="who">{o.order.customerName ?? o.order.phone ?? 'Client inconnu'}</span>
                    <span className="total">{o.order.itemsTotal !== null ? `${o.order.itemsTotal} DT` : ''}</span>
                    <span className={`dot ${o.risk.level}`} title={LEVEL_LABELS[o.risk.level]} />
                    <span className={`status ${o.status}`}>{STATUS_LABELS[o.status]}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>
      )}

      {error && <p className="error">{error}</p>}

      {selected && order && (
        <>
          <section className="card">
            <div className="row spread">
              <h2>La commande</h2>
              <span className={`status ${selected.status}`}>{STATUS_LABELS[selected.status]}</span>
            </div>
            <p className="hint">{STATUS_HINTS[selected.status]}</p>
            <dl>
              <dt>Nom</dt><dd>{order.customerName ?? '—'}</dd>
              <dt>Téléphone</dt><dd>{order.phone ?? '—'}{order.phone && !order.phoneIsMobile ? ' (fixe)' : ''}</dd>
              <dt>Gouvernorat</dt><dd>{order.governorate ?? '—'}</dd>
              <dt>Adresse</dt><dd>{order.address ?? '—'}</dd>
              <dt>Articles</dt>
              <dd>
                {order.items.length === 0 ? '—' : order.items.map((item, i) => (
                  <div key={i}>
                    {item.quantity} × {item.name}
                    {[item.size, item.color].filter(Boolean).length > 0 && ` (${[item.size, item.color].filter(Boolean).join(', ')})`}
                    {item.total !== null && ` · ${item.total} DT`}
                  </div>
                ))}
              </dd>
            </dl>
            {order.missingFields.length > 0 && (
              <p className="warning">À demander au client : {order.missingFields.map((f) => FIELD_LABELS[f] ?? f).join(', ')}.</p>
            )}
            <div className="row spread risk">
              <strong>{LEVEL_LABELS[selected.risk.level]}</strong>
              <span className={`badge ${selected.risk.level}`}>{selected.risk.score}/100</span>
            </div>
            <ul className="reasons">
              {selected.risk.reasons.map((reason) => (
                <li key={reason.code}><span>{reason.points > 0 ? `+${reason.points}` : reason.points}</span>{reason.label}</li>
              ))}
            </ul>
            <details>
              <summary>Message reçu</summary>
              <p className="original" dir="auto">{selected.message}</p>
            </details>
          </section>

          {!closed && (
            <section className="card">
              <h2>Demander la confirmation</h2>
              <textarea rows={6} value={confirmationText} onChange={(e) => setConfirmationText(e.target.value)} dir="auto" />
              {order.phone && order.phoneIsMobile ? (
                <a className="button whatsapp" href={whatsAppLink(order.phone, confirmationText)} target="_blank" rel="noreferrer">Envoyer sur WhatsApp</a>
              ) : (
                <p className="warning">Pas de numéro mobile : appelez le client pour confirmer.</p>
              )}
              <div className="row">
                <input placeholder='Réponse du client, par exemple "ey behi" ou "ma nhebch"' value={reply} onChange={(e) => setReply(e.target.value)} dir="auto" />
                <button onClick={sendReply} disabled={busy || !reply.trim()}>Comprendre</button>
              </div>
              {selected.lastReply && <small>Dernière réponse : « {selected.lastReply} »</small>}
            </section>
          )}

          {!closed && (
            <section className="card">
              <h2>Après la livraison</h2>
              <div className="row">
                <button className="ghost" onClick={() => deliver('delivered')} disabled={busy}>Colis livré</button>
                <button className="danger" onClick={() => deliver('refused')} disabled={busy}>Colis refusé</button>
              </div>
              <small>Le numéro n'est jamais partagé avec les autres boutiques : seul un code chiffré est gardé.</small>
            </section>
          )}
        </>
      )}
    </main>
  )
}
