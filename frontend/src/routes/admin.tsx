import { useEffect, useState } from 'react'
import { Outlet, createFileRoute, redirect, useNavigate, useRouterState } from '@tanstack/react-router'
import { AppLayout, Icons } from '#/components/site/AppLayout'
import { getAdminEmail, getAdminToken, logout } from '#/lib/api'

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
  { to: '/admin', label: 'Tableau de bord', icon: Icons.home },
  { to: '/admin/crawler', label: 'Crawler et sources', icon: Icons.spider },
  { to: '/admin/corpus', label: 'Corpus', icon: Icons.db },
  { to: '/admin/medias', label: 'Crédibilité des médias', icon: Icons.shield },
  { to: '/admin/rumeurs', label: 'Rumeurs', icon: Icons.chat },
  { to: '/admin/alerts', label: 'Alertes', icon: Icons.bell },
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
    <AppLayout
      product="Administration"
      breadcrumb={['Administration', current.label]}
      sections={[
        { title: 'Pilotage', items: PAGES.map((p) => ({ label: p.label, icon: p.icon, to: p.to, active: p.to === pathname })) },
        {
          title: 'Liens',
          items: [
            { label: 'Espace veille', icon: Icons.map, to: '/veille' },
            { label: 'Site public', icon: Icons.globe, to: '/' },
            {
              label: `Se déconnecter${getAdminEmail() ? ` (${getAdminEmail()})` : ''}`,
              icon: Icons.out,
              onClick: () => {
                void logout().then(() => navigate({ to: '/admin/login' }))
              },
            },
          ],
        },
      ]}
    >
      <Outlet />
    </AppLayout>
  )
}
