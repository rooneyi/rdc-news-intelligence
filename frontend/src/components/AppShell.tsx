import type { ReactNode } from 'react'
import { AppLayout, type Crumb } from './site/AppLayout'
import { useAppNavigation } from './site/navigation'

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
  const sections = useAppNavigation()

  return (
    <AppLayout product="Veille médiatique RDC" sections={sections} breadcrumb={breadcrumb ?? ['RDC News Intelligence']} actions={actions} bare={bare}>
      {children}
    </AppLayout>
  )
}
