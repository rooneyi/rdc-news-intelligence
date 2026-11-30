import { useEffect, useState } from 'react'
import { Outlet, createFileRoute, redirect, useNavigate, useRouterState } from '@tanstack/react-router'
import { AppShell } from '#/components/AppShell'
import { getAdminToken } from '#/lib/api'

export const Route = createFileRoute('/admin')({
  beforeLoad: ({ location }) => {
    // sessionStorage n'existe que dans le navigateur : pas de contrôle pendant le rendu serveur
    if (typeof window === 'undefined') return
    if (location.pathname === '/admin/login') return
    if (!getAdminToken()) {
      throw redirect({ to: '/admin/login', search: { next: location.pathname } })
    }
  },
  component: AdminLayout,
})

const PAGES = [
  { to: '/admin', label: 'Tableau de bord' },
  { to: '/admin/crawler', label: 'Crawler et sources' },
  { to: '/admin/corpus', label: 'Corpus' },
  { to: '/admin/medias', label: 'Crédibilité des médias' },
  { to: '/admin/rumeurs', label: 'Rumeurs' },
  { to: '/admin/alerts', label: 'Alertes' },
] as const

function AdminLayout() {
  const pathname = useRouterState({ select: (s) => s.location.pathname }).replace(/\/$/, '') || '/'
  const navigate = useNavigate()
  const [ready, setReady] = useState(false)
  // Le rendu serveur ne voit pas la session (sessionStorage) : on vérifie une fois dans le navigateur.
  useEffect(() => {
    if (pathname === '/admin/login') return
    if (!getAdminToken()) {
      void navigate({ to: '/admin/login', search: { next: pathname } })
    } else {
      setReady(true)
    }
  }, [pathname, navigate])
  if (pathname === '/admin/login') return <Outlet />
  if (!ready) return null
  const current = PAGES.find((p) => p.to === pathname) ?? PAGES[0]
  return (
    <AppShell breadcrumb={[{ label: 'Administration', to: '/admin' }, current.label]}>
      <Outlet />
    </AppShell>
  )
}
