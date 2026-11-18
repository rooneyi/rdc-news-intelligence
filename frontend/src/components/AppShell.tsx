import type { ReactNode } from 'react'
import { SiteFooter } from './site/SiteFooter'
import { SiteHeader } from './site/SiteHeader'

/** Mise en page des pages publiques : en-tête, contenu, pied de page. */
export function AppShell({ children, bare = false }: { children: ReactNode; bare?: boolean; variant?: string; breadcrumb?: string[] }) {
  return (
    <div className="flex min-h-dvh flex-col bg-[var(--surface)] text-[var(--ink)]">
      <SiteHeader />
      <main className={bare ? 'flex-1' : 'mx-auto w-full max-w-6xl flex-1 px-5 py-10'}>{children}</main>
      <SiteFooter />
    </div>
  )
}
