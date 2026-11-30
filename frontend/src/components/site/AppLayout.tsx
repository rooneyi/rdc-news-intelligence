import { Link } from '@tanstack/react-router'
import { useEffect, useState, type ReactNode } from 'react'
import { LogoMark } from './Logo'
import { ThemeSwitcher } from './ThemeSwitcher'

export type AppNavItem = {
  label: string
  icon: ReactNode
  to?: string
  search?: Record<string, unknown>
  active?: boolean
  onClick?: () => void
}

export type Crumb = string | { label: string; to: string; search?: Record<string, unknown> }

const COLLAPSE_KEY = 'rdc_sidebar_collapsed'

/**
 * Mise en page « application », reprise de Basango (shadcn/ui) : barre latérale repliable,
 * en-tête de 56 px avec bouton de repli, fil d’Ariane et choix du thème, contenu centré.
 */
export function AppLayout({
  product,
  sections,
  breadcrumb,
  actions,
  children,
  bare = false,
}: {
  product: string
  sections: Array<{ title: string; items: AppNavItem[] }>
  breadcrumb: Crumb[]
  actions?: ReactNode
  children: ReactNode
  bare?: boolean
}) {
  const [open, setOpen] = useState(false)
  const [collapsed, setCollapsed] = useState(false)
  useEffect(() => {
    try {
      setCollapsed(localStorage.getItem(COLLAPSE_KEY) === '1')
    } catch {
      /* stockage indisponible */
    }
  }, [])
  function toggle() {
    if (typeof window !== 'undefined' && window.matchMedia('(min-width: 1024px)').matches) {
      setCollapsed((c) => {
        try {
          localStorage.setItem(COLLAPSE_KEY, c ? '0' : '1')
        } catch {
          /* rien */
        }
        return !c
      })
    } else {
      setOpen(true)
    }
  }

  const nav = (
    <nav className="flex flex-col gap-4 px-2 py-2" aria-label={product}>
      {sections.map((section) => (
        <div key={section.title}>
          <p className="flex h-8 items-center px-2 text-xs font-medium text-[var(--ink-soft)]">{section.title}</p>
          <ul className="flex flex-col gap-1">
            {section.items.map((item) => {
              const cls = `flex h-8 w-full items-center gap-2 rounded-md px-2 text-left text-sm no-underline outline-none transition-colors focus-visible:ring-2 focus-visible:ring-[var(--ring)] ${
                item.active
                  ? 'bg-[var(--sidebar-accent)] font-medium text-[var(--ink)]'
                  : 'text-[var(--ink)] hover:bg-[var(--sidebar-accent)]'
              }`
              return (
                <li key={`${item.label}-${String(item.search?.vue ?? '')}`}>
                  {item.to ? (
                    <Link to={item.to} search={(item.search ?? {}) as never} className={cls} onClick={() => setOpen(false)} aria-current={item.active ? 'page' : undefined}>
                      {item.icon}
                      <span className="truncate">{item.label}</span>
                    </Link>
                  ) : (
                    <button type="button" className={cls} onClick={() => { item.onClick?.(); setOpen(false) }} aria-current={item.active ? 'page' : undefined}>
                      {item.icon}
                      <span className="truncate">{item.label}</span>
                    </button>
                  )}
                </li>
              )
            })}
          </ul>
        </div>
      ))}
    </nav>
  )

  const brand = (
    <Link to="/" className="flex items-center gap-2 rounded-md p-2 no-underline hover:bg-[var(--sidebar-accent)]">
      <LogoMark size={28} />
      <span className="flex min-w-0 flex-col leading-tight">
        <span className="truncate text-sm font-semibold">RDC News Intelligence</span>
        <span className="truncate text-xs text-[var(--ink-soft)]">{product}</span>
      </span>
    </Link>
  )

  return (
    <div className="flex min-h-dvh bg-[var(--background)] text-[var(--ink)]">
      <aside
        className={`sticky top-0 hidden h-dvh shrink-0 flex-col border-r border-[var(--sidebar-border)] bg-[var(--sidebar)] transition-[width] duration-200 lg:flex ${collapsed ? 'w-0 overflow-hidden border-r-0' : 'w-64'}`}
        aria-hidden={collapsed || undefined}
      >
        <div className="p-2">{brand}</div>
        <div className="min-h-0 flex-1 overflow-y-auto">{nav}</div>
        <div className="border-t border-[var(--sidebar-border)] p-3 text-xs leading-5 text-[var(--ink-soft)]">
          Synthèses sourcées et datées, pas de verdict automatique.
        </div>
      </aside>

      {open ? (
        <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="Navigation">
          <button type="button" className="absolute inset-0 bg-black/40" aria-label="Fermer le menu" onClick={() => setOpen(false)} />
          <aside className="relative flex h-full w-72 flex-col bg-[var(--sidebar)] shadow-xl">
            <div className="p-2">{brand}</div>
            <div className="min-h-0 flex-1 overflow-y-auto">{nav}</div>
          </aside>
        </div>
      ) : null}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-2 border-b border-[var(--line)] bg-[var(--header-bg)] px-4 backdrop-blur">
          <button
            type="button"
            onClick={toggle}
            className="-ml-1 inline-flex h-7 w-7 items-center justify-center rounded-md hover:bg-[var(--muted)]"
            aria-label="Afficher ou masquer la navigation"
            aria-expanded={open || !collapsed}
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden>
              <rect x="3" y="4" width="18" height="16" rx="2" />
              <path d="M9 4v16" />
            </svg>
          </button>
          <span aria-hidden className="mr-2 h-4 w-px bg-[var(--line)]" />
          <ol className="flex min-w-0 items-center gap-1.5 text-sm text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
            {breadcrumb.map((b, i) => {
              const last = i === breadcrumb.length - 1
              const label = typeof b === 'string' ? b : b.label
              return (
                <li key={`${label}-${i}`} className={`flex min-w-0 items-center gap-1.5 ${i === 0 && breadcrumb.length > 1 ? 'hidden md:flex' : ''}`}>
                  {i > 0 ? <span aria-hidden className={i === 1 ? 'hidden md:inline' : ''}>›</span> : null}
                  {typeof b !== 'string' && !last ? (
                    <Link to={b.to} search={b.search as never} className="truncate no-underline hover:text-[var(--ink)]">{label}</Link>
                  ) : (
                    <span className={`truncate ${last ? 'text-[var(--ink)]' : ''}`} aria-current={last ? 'page' : undefined}>{label}</span>
                  )}
                </li>
              )
            })}
          </ol>
          <div className="ml-auto flex items-center gap-2">
            {actions}
            <ThemeSwitcher />
          </div>
        </header>
        <main className={bare ? 'flex-1' : 'mx-auto w-full max-w-7xl flex-1 px-4 pb-10 pt-6 lg:px-6'}>{children}</main>
      </div>
    </div>
  )
}

/* Icônes au trait, 16 px */
const I = (d: string) => (
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
    <path d={d} />
  </svg>
)
export const Icons = {
  feed: I('M4 5h16M4 10h16M4 15h10M4 20h7'),
  map: I('M9 4 3 6v14l6-2 6 2 6-2V4l-6 2-6-2Zm0 0v14m6-12v14'),
  note: I('M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6'),
  bell: I('M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2Zm4 4a2 2 0 0 0 4 0'),
  home: I('M3 11 12 4l9 7v9h-6v-6H9v6H3z'),
  spider: I('M12 8a3 3 0 1 0 0 6 3 3 0 0 0 0-6Zm-9 3h4m10 0h4M4 5l4 4m8 0 4-4M4 19l4-4m8 0 4 4'),
  db: I('M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3Zm0 0v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3'),
  out: I('M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10'),
  chat: I('M4 5h16v11H8l-4 4zM8 9h8M8 12h5'),
  users: I('M16 20v-1a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v1M9.5 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM21 20v-1a4 4 0 0 0-3-3.9M16 4.1a3.5 3.5 0 0 1 0 6.8'),
  shield: I('M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6z M9 12l2 2 4-4'),
  pulse: I('M3 12h4l3-8 4 16 3-8h4'),
  bookmark: I('M6 3h12v18l-6-4-6 4z'),
  history: I('M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2'),
  globe: I('M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-9 9h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9s1-6.5 3.5-9Z'),
}
