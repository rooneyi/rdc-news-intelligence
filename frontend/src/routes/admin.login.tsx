import { createFileRoute, useNavigate } from '@tanstack/react-router'
import { useState } from 'react'
import { LogoMark } from '#/components/site/Logo'
import { login } from '#/lib/api'

type Search = { expired?: boolean; next?: string }

export const Route = createFileRoute('/admin/login')({
  validateSearch: (s: Record<string, unknown>): Search => ({
    expired: s.expired === 1 || s.expired === '1' || s.expired === true ? true : undefined,
    // Retour uniquement vers une page de l'administration (pas de redirection ouverte).
    next: typeof s.next === 'string' && /^\/admin(\/[\w-]*)*$/.test(s.next) ? s.next : undefined,
  }),
  head: () => ({ meta: [{ title: 'Connexion administration — RDC News Intelligence' }] }),
  component: AdminLoginPage,
})

function AdminLoginPage() {
  const navigate = useNavigate()
  const { expired, next } = Route.useSearch()
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    if (!email.trim() || !password) {
      setError('Saisissez votre adresse e-mail et votre mot de passe.')
      return
    }
    setBusy(true)
    setError(null)
    try {
      await login(email.trim(), password)
      setPassword('')
      void navigate({ to: next ?? '/admin' })
    } catch (err) {
      setError(err instanceof Error && err.message !== 'Failed to fetch' ? err.message : 'Serveur injoignable : l’API est-elle démarrée ?')
    } finally {
      setBusy(false)
    }
  }

  const field = 'mt-2 h-11 w-full rounded-md border border-[var(--input)] bg-transparent px-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-[var(--ring)]'

  return (
    <div className="flex min-h-dvh items-center justify-center bg-[var(--paper)] px-5">
      <form className="w-full max-w-sm rounded-xl border border-[var(--line)] bg-[var(--surface)] p-8" onSubmit={submit} noValidate>
        <LogoMark size={32} />
        <h1 className="mt-6 text-xl font-semibold tracking-tight">Administration</h1>
        <p className="mt-2 text-sm leading-6 text-[var(--ink-soft)]">Connectez-vous avec le compte créé par l’équipe.</p>

        {expired && !error ? (
          <p role="status" className="mt-4 rounded-md bg-[var(--warn-bg)] px-3 py-2 text-sm text-[var(--warn-ink)]">Votre session a expiré. Reconnectez-vous.</p>
        ) : null}

        <label htmlFor="email" className="mt-6 block text-sm font-medium">Adresse e-mail</label>
        <input
          id="email"
          type="email"
          autoComplete="username"
          inputMode="email"
          autoCapitalize="none"
          spellCheck={false}
          required
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          className={field}
        />

        <label htmlFor="password" className="mt-4 block text-sm font-medium">Mot de passe</label>
        <input
          id="password"
          type="password"
          autoComplete="current-password"
          required
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          className={field}
          aria-describedby={error ? 'login-error' : undefined}
        />

        {error ? (
          <p id="login-error" role="alert" className="mt-4 text-sm text-[var(--danger-ink)]">{error}</p>
        ) : null}

        <button
          type="submit"
          disabled={busy}
          className="mt-5 h-11 w-full rounded-md bg-[var(--brand)] text-sm font-medium text-[var(--on-brand)] hover:bg-[var(--brand-hover)] disabled:opacity-60"
        >
          {busy ? 'Connexion…' : 'Se connecter'}
        </button>
        <p className="mt-4 text-xs leading-5 text-[var(--ink-soft)]">
          Mot de passe oublié : un administrateur le réinitialise avec <code>app:user:create --reset</code>.
        </p>
        <a href="/" className="mt-3 block text-center text-sm text-[var(--ink-soft)] no-underline hover:text-[var(--ink)]">Retour au site</a>
      </form>
    </div>
  )
}
