import { Link } from '@tanstack/react-router'
import { useState, type ReactNode } from 'react'
import { LogoMark } from './Logo'

export type AppNavItem = {
  label: string
  icon: ReactNode
  to?: string
  active?: boolean
  onClick?: () => void
}

/**
 * Mise en page « application » (espace veille, administration) :
 * barre latérale à gauche, barre supérieure avec fil d’Ariane, contenu.
 */
export function AppLayout({
  product,
  sections,
  breadcrumb,
  actions,
  children,
}: {
  product: string
  sections: Array<{ title: string; items: AppNavItem[] }>
  breadcrumb: string[]
  actions?: ReactNode
  children: ReactNode
}) {
  const [open, setOpen] = useState(false)
  const nav = (
    <nav className="flex flex-col gap-6 px-3 py-4" aria-label={product}>
      {sections.map((section) => (
        <div key={section.title}>
          <p className="mb-2 px-3 text-xs font-medium text-[var(--ink-soft)]">{section.title}</p>
          <ul className="flex flex-col gap-0.5">
            {section.items.map((item) => {
              const cls = `flex w-full items-center gap-2.5 rounded-md px-3 py-2 text-left text-sm no-underline transition-colors ${
                item.active ? 'bg-[var(--brand)] text-[var(--on-brand)]' : 'text-[var(--ink)] hover:bg-[var(--paper-deep)]'
              }`
              return (
                <li key={item.label}>
                  {item.to ? (
                    <Link to={item.to} className={cls} onClick={() => setOpen(false)} aria-current={item.active ? 'page' : undefined}>
                      {item.icon}
                      {item.label}
                    </Link>
                  ) : (
                    <button type="button" className={cls} onClick={() => { item.onClick?.(); setOpen(false) }} aria-current={item.active ? 'page' : undefined}>
                      {item.icon}
                      {item.label}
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

  return (
    <div className="flex min-h-dvh bg-[var(--paper)] text-[var(--ink)]">
      <aside className="hidden w-60 shrink-0 border-r border-[var(--line)] bg-[var(--paper)] lg:block">
        <Link to="/" className="flex items-center gap-2.5 px-6 pb-2 pt-5 no-underline">
          <LogoMark size={26} />
          <span className="flex flex-col leading-tight">
            <span className="text-sm font-semibold">RDC News Intelligence</span>
            <span className="text-xs text-[var(--ink-soft)]">{product}</span>
          </span>
        </Link>
        {nav}
      </aside>

      {open ? (
        <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true">
          <button type="button" className="absolute inset-0 bg-black/30" aria-label="Fermer le menu" onClick={() => setOpen(false)} />
          <aside className="relative h-full w-64 bg-[var(--surface)] shadow-xl">{nav}</aside>
        </div>
      ) : null}

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex h-16 items-center gap-3 border-b border-[var(--line)] bg-[var(--surface)] px-4 lg:px-6">
          <button type="button" className="rounded-md p-1.5 lg:hidden" aria-label="Menu" onClick={() => setOpen(true)}>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
          </button>
          <ol className="flex min-w-0 items-center gap-2 text-sm text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
            {breadcrumb.map((b, i) => (
              <li key={b} className={`flex items-center gap-2 truncate ${i === breadcrumb.length - 1 ? 'text-[var(--ink)]' : ''}`}>
                {i > 0 ? <span aria-hidden>›</span> : null}
                {b}
              </li>
            ))}
          </ol>
          <div className="ml-auto flex items-center gap-2">{actions}</div>
        </header>
        <main className="flex-1 px-4 py-6 lg:px-8 lg:py-8">{children}</main>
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
  shield: I('M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6z M9 12l2 2 4-4'),
  pulse: I('M3 12h4l3-8 4 16 3-8h4'),
  bookmark: I('M6 3h12v18l-6-4-6 4z'),
  history: I('M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2'),
  globe: I('M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm-9 9h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9c-2.5-2.5-3.5-5.5-3.5-9s1-6.5 3.5-9Z'),
}
