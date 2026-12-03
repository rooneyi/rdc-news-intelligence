import { Link } from '@tanstack/react-router'
import { Logo } from './Logo'
import { ThemeSwitcher } from './ThemeSwitcher'

export function SiteFooter() {
  return (
    <footer className="border-t border-[var(--line)] bg-[var(--surface)]">
      <div className="mx-auto grid max-w-6xl gap-10 px-5 py-14 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
        <div className="flex flex-col gap-4">
          <Logo />
          <p className="max-w-xs text-sm leading-6 text-[var(--ink-soft)]">
            L’actualité de la RDC collectée, classée par province et par thème, avec des alertes et une note de veille.
          </p>
        </div>
        <FooterCol
          title="Produit"
          links={[
            { to: '/articles', label: 'Articles' },
            { to: '/notes', label: 'Notes du jour' },
            { to: '/signaux', label: 'Signaux et angles morts' },
            { to: '/rumeurs', label: 'Rumeurs vérifiées' },
            { to: '/acteurs', label: 'Acteurs' },
            { to: '/provinces', label: 'Provinces' },
            { to: '/medias', label: 'Médias et crédibilité' },
            { to: '/veille', label: 'Espace veille' },
            { to: '/', hash: 'whatsapp', label: 'WhatsApp' },
            { to: '/', hash: 'formules', label: 'Formules' },
          ]}
        />
        <FooterCol
          title="Pour qui"
          links={[
            { to: '/', hash: 'publics', label: 'ONG et humanitaires' },
            { to: '/', hash: 'publics', label: 'Rédactions' },
            { to: '/', hash: 'publics', label: 'Entreprises' },
            { to: '/', hash: 'publics', label: 'Chercheurs' },
          ]}
        />
        <FooterCol
          title="Plateforme"
          links={[
            { to: '/', hash: 'methode', label: 'Méthode et limites' },
            { to: '/admin', label: 'Administration' },
          ]}
        />
      </div>
      <div className="border-t border-[var(--line)]">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-5 py-5 text-sm text-[var(--ink-soft)]">
          <span>© {new Date().getFullYear()} RDC News Intelligence</span>
          <span className="flex items-center gap-4">
            <span className="hidden sm:inline">Synthèses de presse sourcées et datées — pas de verdict automatique.</span>
            <ThemeSwitcher />
          </span>
        </div>
      </div>
    </footer>
  )
}

function FooterCol({ title, links }: { title: string; links: Array<{ to: string; hash?: string; label: string }> }) {
  return (
    <div>
      <p className="mb-3 text-sm font-semibold">{title}</p>
      <ul className="flex flex-col gap-2.5 text-sm text-[var(--ink-soft)]">
        {links.map((l) => (
          <li key={l.label}>
            <Link to={l.to} hash={l.hash} className="no-underline hover:text-[var(--ink)]">
              {l.label}
            </Link>
          </li>
        ))}
      </ul>
    </div>
  )
}
