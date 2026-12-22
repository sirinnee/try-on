import { useEffect, useMemo, useState } from 'react'
import { api, whatsAppLink, type Analysis, type CatalogProduct, type Language, type ReplyIntent, type Shop } from './api'

const FIELD_LABELS: Record<string, string> = {
  customerName: 'Nom',
  phone: 'Téléphone',
  governorate: 'Gouvernorat',
  address: 'Adresse',
  items: 'Articles',
}

const LEVEL_LABELS = { low: 'Risque faible', medium: 'Risque moyen', high: 'Risque élevé' } as const

const INTENT_LABELS: Record<ReplyIntent, string> = {
  confirmed: 'Commande confirmée : vous pouvez préparer le colis.',
  cancelled: 'Le client annule : ne pas envoyer.',
  change_requested: 'Le client veut changer quelque chose : vérifiez avec lui.',
  unclear: "Réponse pas claire : relancez le client ou appelez-le.",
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

export default function App() {
  const [shop, setShop] = useStored<Shop>('akked.shop', { name: 'Ma boutique', deliveryFee: 7 })
  const [catalogText, setCatalogText] = useStored('akked.catalog', 'Robe longue ; 79 ; robe, rouba, فستان\nSac à main ; 45,5 ; sac, sak')
  const [language, setLanguage] = useStored<Language>('akked.language', 'darija_latin')
  const [message, setMessage] = useState('')
  const [analysis, setAnalysis] = useState<Analysis | null>(null)
  const [confirmationText, setConfirmationText] = useState('')
  const [reply, setReply] = useState('')
  const [intent, setIntent] = useState<ReplyIntent | null>(null)
  const [outcome, setOutcome] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  const catalog = useMemo(() => parseCatalog(catalogText), [catalogText])
  const shopId = useMemo(() => shop.name.toLowerCase().replace(/[^a-z0-9]+/g, '-') || 'default', [shop.name])

  async function analyze() {
    setBusy(true)
    setError(null)
    setIntent(null)
    setOutcome(null)
    try {
      const result = await api.analyze(message, shop, catalog, language)
      setAnalysis(result)
      setConfirmationText(result.confirmation.text)
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy(false)
    }
  }

  async function classify() {
    setError(null)
    try {
      setIntent((await api.classifyReply(reply)).intent)
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    }
  }

  async function record(result: 'delivered' | 'refused') {
    if (!analysis?.order.phone) return
    setError(null)
    try {
      await api.recordOutcome(analysis.order.phone, result, shopId)
      setOutcome(result === 'delivered' ? 'Noté : colis livré. Merci, le réseau apprend.' : 'Noté : colis refusé. Les autres boutiques seront prévenues.')
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    }
  }

  const order = analysis?.order

  return (
    <main>
      <header>
        <h1>Akked</h1>
        <p>Confirmez vos commandes payées à la livraison avant d'envoyer le colis.</p>
      </header>

      <details className="card">
        <summary>Ma boutique et mes produits</summary>
        <label>
          Nom de la boutique
          <input value={shop.name} onChange={(e) => setShop({ ...shop, name: e.target.value })} />
        </label>
        <label>
          Frais de livraison (DT)
          <input type="number" min="0" step="0.5" value={shop.deliveryFee} onChange={(e) => setShop({ ...shop, deliveryFee: Number(e.target.value) })} />
        </label>
        <label>
          Produits, un par ligne : nom ; prix ; autres noms
          <textarea rows={4} value={catalogText} onChange={(e) => setCatalogText(e.target.value)} />
        </label>
        <small>{catalog.length} produit(s) reconnu(s).</small>
      </details>

      <section className="card">
        <h2>1. Le message du client</h2>
        <textarea rows={6} placeholder="Collez ici le message reçu sur Instagram, Facebook ou WhatsApp" value={message} onChange={(e) => setMessage(e.target.value)} />
        <div className="row">
          <select value={language} onChange={(e) => setLanguage(e.target.value as Language)} aria-label="Langue du message de confirmation">
            <option value="darija_latin">Darija (lettres latines)</option>
            <option value="darija_arabic">Darija (arabe)</option>
            <option value="fr">Français</option>
          </select>
          <button className="ghost" onClick={() => setMessage(EXAMPLE)}>Exemple</button>
          <button onClick={analyze} disabled={busy || !message.trim()}>{busy ? 'Analyse…' : 'Analyser'}</button>
        </div>
      </section>

      {error && <p className="error">{error}</p>}

      {analysis && order && (
        <>
          <section className="card">
            <div className="row spread">
              <h2>2. La commande</h2>
              <span className={`badge ${analysis.risk.level}`}>{LEVEL_LABELS[analysis.risk.level]} · {analysis.risk.score}/100</span>
            </div>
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
            <ul className="reasons">
              {analysis.risk.reasons.map((reason) => (
                <li key={reason.code}><span>{reason.points > 0 ? `+${reason.points}` : reason.points}</span>{reason.label}</li>
              ))}
            </ul>
            <small>Lu par : {analysis.parser === 'rules' ? 'règles (gratuit)' : 'IA + règles'}</small>
          </section>

          <section className="card">
            <h2>3. Demander la confirmation</h2>
            <textarea rows={6} value={confirmationText} onChange={(e) => setConfirmationText(e.target.value)} dir="auto" />
            {order.phone && order.phoneIsMobile ? (
              <a className="button whatsapp" href={whatsAppLink(order.phone, confirmationText)} target="_blank" rel="noreferrer">Envoyer sur WhatsApp</a>
            ) : (
              <p className="warning">Pas de numéro mobile : appelez le client pour confirmer.</p>
            )}
          </section>

          <section className="card">
            <h2>4. La réponse du client</h2>
            <div className="row">
              <input placeholder='Par exemple : "ey behi" ou "ma nhebch"' value={reply} onChange={(e) => setReply(e.target.value)} dir="auto" />
              <button onClick={classify} disabled={!reply.trim()}>Comprendre</button>
            </div>
            {intent && <p className={`intent ${intent}`}>{INTENT_LABELS[intent]}</p>}
          </section>

          <section className="card">
            <h2>5. Après la livraison</h2>
            <div className="row">
              <button className="ghost" onClick={() => record('delivered')} disabled={!order.phone}>Colis livré</button>
              <button className="danger" onClick={() => record('refused')} disabled={!order.phone}>Colis refusé</button>
            </div>
            {outcome && <p>{outcome}</p>}
            <small>Le numéro n'est jamais partagé : seul un code chiffré est gardé.</small>
          </section>
        </>
      )}
    </main>
  )
}
