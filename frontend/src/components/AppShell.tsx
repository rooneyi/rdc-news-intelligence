import { useRouterState } from '@tanstack/react-router'
import type { ReactNode } from 'react'
import { AppLayout, Icons, type Crumb } from './site/AppLayout'

const READER = [
  {
    title: 'Actualité',
    items: [
      { to: '/articles', label: 'Articles', icon: Icons.feed },
      { to: '/signaux', label: 'Signaux et angles morts', icon: Icons.pulse },
      { to: '/acteurs', label: 'Acteurs', icon: Icons.users },
      { to: '/provinces', label: 'Provinces', icon: Icons.map },
      { to: '/medias', label: 'Médias et crédibilité', icon: Icons.shield },
    ],
  },
  {
    title: 'Veille',
    items: [
      { to: '/veille', label: 'Espace veille', icon: Icons.note },
      { to: '/', label: 'Accueil et formules', icon: Icons.home },
    ],
  },
  {
    title: 'Plateforme',
    items: [{ to: '/admin', label: 'Administration', icon: Icons.spider }],
  },
] as const

/**
 * Mise en page des pages de lecture : même barre latérale et même en-tête que l’espace veille
 * et l’administration (design Basango). La page d’accueil garde son en-tête public.
 */
export function AppShell({
  children,
  bare = false,
  breadcrumb,
  actions,
}: {
  children: ReactNode
  bare?: boolean
  variant?: string
  breadcrumb?: Crumb[]
  actions?: ReactNode
}) {
  const pathname = useRouterState({ select: (s) => s.location.pathname }).replace(/\/$/, '') || '/'
  const sections = READER.map((section) => ({
    title: section.title,
    items: section.items.map((item) => ({
      ...item,
      active: item.to === '/' ? pathname === '/' : pathname === item.to || pathname.startsWith(`${item.to}/`),
    })),
  }))

  return (
    <AppLayout product="Lecture" sections={sections} breadcrumb={breadcrumb ?? ['RDC News Intelligence']} actions={actions} bare={bare}>
      {children}
    </AppLayout>
  )
}
