import { Link } from '@tanstack/react-router'
import { useState } from 'react'
import { Logo } from './Logo'

const NAV = [
  { to: '/articles', label: 'Articles' },
  { to: '/notes', label: 'Notes du jour' },
  { to: '/signaux', label: 'Signaux' },
  { to: '/rumeurs', label: 'Rumeurs' },
  { to: '/acteurs', label: 'Acteurs' },
  { to: '/provinces', label: 'Provinces' },
  { to: '/medias', label: 'Médias' },
  { to: '/', hash: 'formules', label: 'Formules' },
] as const

export function SiteHeader() {
  const [open, setOpen] = useState(false)
  return (
    <header className="sticky top-0 z-30 border-b border-[var(--line)] bg-[var(--header-bg)] backdrop-blur">
      <nav className="mx-auto flex h-[72px] max-w-6xl items-center justify-between gap-6 px-5" aria-label="Navigation principale">
        <Link to="/" className="no-underline" aria-label="Accueil RDC News Intelligence">
          <Logo />
        </Link>
        <ul className="hidden items-center gap-8 text-[15px] text-[var(--ink-soft)] md:flex">
          {NAV.map((item) => (
            <li key={item.label}>
              <Link
                to={item.to}
                hash={'hash' in item ? item.hash : undefined}
                className="no-underline transition-colors hover:text-[var(--ink)]"
                activeProps={item.to !== '/' ? { className: 'text-[var(--ink)]' } : undefined}
              >
                {item.label}
              </Link>
            </li>
          ))}
        </ul>
        <div className="hidden items-center gap-5 text-[15px] md:flex">
          <Link to="/veille" className="font-medium text-[var(--ink)] no-underline">
            Espace veille
          </Link>
        </div>
        <button
          type="button"
          className="rounded-md p-2 md:hidden"
          aria-expanded={open}
          aria-controls="menu-mobile"
          aria-label="Menu"
          onClick={() => setOpen((v) => !v)}
        >
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8">
            <path d={open ? 'M6 6l12 12M18 6L6 18' : 'M4 7h16M4 12h16M4 17h16'} />
          </svg>
        </button>
      </nav>
      {open ? (
        <ul id="menu-mobile" className="flex flex-col gap-1 border-t border-[var(--line)] px-5 py-3 text-[15px] md:hidden">
          {NAV.map((item) => (
            <li key={item.label}>
              <Link to={item.to} hash={'hash' in item ? item.hash : undefined} className="block py-2 no-underline" onClick={() => setOpen(false)}>
                {item.label}
              </Link>
            </li>
          ))}
          <li>
            <Link to="/veille" className="block py-2 font-medium no-underline" onClick={() => setOpen(false)}>
              Espace veille
            </Link>
          </li>
        </ul>
      ) : null}
    </header>
  )
}
