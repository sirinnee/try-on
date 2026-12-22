import { StrictMode, useEffect, useState } from 'react'
import { createRoot } from 'react-dom/client'
import App from './App'
import SignIn from './SignIn'
import { api, forgetToken, savedToken, type Shop } from './api'
import './styles.css'

function Root() {
  const [shop, setShop] = useState<Shop | null>(null)
  const [checking, setChecking] = useState(() => savedToken() !== null)

  useEffect(() => {
    if (!savedToken()) return
    api.shop()
      .then(setShop)
      .catch(() => forgetToken())
      .finally(() => setChecking(false))
  }, [])

  if (checking) return <main><p className="muted">Chargement…</p></main>
  if (!shop) return <SignIn onSignedIn={(session) => setShop(session.shop)} />

  return <App shop={shop} onShopChange={setShop} onSignOut={() => { void api.logout(); setShop(null) }} />
}

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <Root />
  </StrictMode>,
)
