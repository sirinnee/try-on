import { useState, type FormEvent } from 'react'
import { api, type Session } from './api'

export default function SignIn({ onSignedIn }: { onSignedIn: (session: Session) => void }) {
  const [mode, setMode] = useState<'login' | 'register'>('login')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [shopName, setShopName] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function submit(event: FormEvent) {
    event.preventDefault()
    setBusy(true)
    setError(null)
    try {
      onSignedIn(mode === 'login' ? await api.login(email, password) : await api.register(email, password, shopName))
    } catch (e) {
      setError(e instanceof Error ? e.message : String(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <main>
      <header>
        <h1>Confirmi</h1>
        <p>Confirmez vos commandes payées à la livraison avant d'envoyer le colis.</p>
      </header>
      <form className="card" onSubmit={submit}>
        <h2>{mode === 'login' ? 'Connexion' : 'Créer le compte de ma boutique'}</h2>
        {mode === 'register' && (
          <label>
            Nom de la boutique
            <input value={shopName} onChange={(e) => setShopName(e.target.value)} required maxLength={80} />
          </label>
        )}
        <label>
          E-mail
          <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required autoComplete="email" />
        </label>
        <label>
          Mot de passe {mode === 'register' && '(8 caractères au moins)'}
          <input
            type="password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            required
            minLength={mode === 'register' ? 8 : undefined}
            autoComplete={mode === 'login' ? 'current-password' : 'new-password'}
          />
        </label>
        {error && <p className="error">{error}</p>}
        <div className="row spread">
          <button type="button" className="link" onClick={() => setMode(mode === 'login' ? 'register' : 'login')}>
            {mode === 'login' ? 'Pas encore de compte ? Créer un compte' : "J'ai déjà un compte"}
          </button>
          <button type="submit" disabled={busy}>{mode === 'login' ? 'Se connecter' : 'Créer le compte'}</button>
        </div>
      </form>
    </main>
  )
}
