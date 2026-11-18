import { createFileRoute, useNavigate } from '@tanstack/react-router'
import { useState } from 'react'
import { LogoMark } from '#/components/site/Logo'
import { setAdminToken } from '#/lib/api'

export const Route = createFileRoute('/admin/login')({
  head: () => ({ meta: [{ title: 'Connexion administration — RDC News Intelligence' }] }),
  component: AdminLoginPage,
})

function AdminLoginPage() {
  const navigate = useNavigate()
  const [token, setToken] = useState('')

  return (
    <div className="flex min-h-dvh items-center justify-center bg-[var(--paper)] px-5">
      <form
        className="w-full max-w-sm rounded-xl border border-[var(--line)] bg-[var(--surface)] p-8"
        onSubmit={(e) => {
          e.preventDefault()
          if (!token.trim()) return
          setAdminToken(token.trim())
          void navigate({ to: '/admin' })
        }}
      >
        <LogoMark size={32} />
        <h1 className="mt-6 text-xl font-semibold tracking-tight">Administration</h1>
        <p className="mt-2 text-sm leading-6 text-[var(--ink-soft)]">Crawler, sources, corpus et alertes.</p>
        <label htmlFor="token" className="mt-6 block text-sm font-medium">Jeton administrateur</label>
        <input
          id="token"
          type="password"
          autoComplete="current-password"
          value={token}
          onChange={(e) => setToken(e.target.value)}
          className="mt-2 h-11 w-full rounded-md border border-[var(--line)] px-3 text-sm outline-none focus:border-[var(--brand)]"
        />
        <button type="submit" className="mt-5 h-11 w-full rounded-md bg-[var(--brand)] text-sm font-medium text-[var(--on-brand)] hover:bg-[var(--brand-hover)]">
          Se connecter
        </button>
        <a href="/" className="mt-4 block text-center text-sm text-[var(--ink-soft)] no-underline hover:text-[var(--ink)]">Retour au site</a>
      </form>
    </div>
  )
}
