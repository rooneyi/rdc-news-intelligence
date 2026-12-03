import { useRouterState } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { getAdminEmail, getAdminToken, logout } from '#/lib/api'
import { useLibrary } from '#/lib/library'
import { Icons, type AppNavItem } from './AppLayout'

export type NavSection = { title: string; items: AppNavItem[] }

/**
 * Navigation unique de l’application : la même barre latérale sur toutes les pages
 * (lecture, veille, administration), seul l’élément actif change. La partie
 * Administration n’apparaît qu’une fois connecté.
 */
export function useAppNavigation(): NavSection[] {
  const location = useRouterState({ select: (s) => s.location })
  const path = location.pathname.replace(/\/$/, '') || '/'
  const vue = (location.search as { vue?: string }).vue ?? 'fil'
  const library = useLibrary()
  const [admin, setAdmin] = useState<{ email: string | null } | null>(null)

  // La session vit dans sessionStorage : lue côté navigateur seulement.
  useEffect(() => {
    setAdmin(getAdminToken() ? { email: getAdminEmail() } : null)
  }, [path])

  const is = (to: string) => path === to || (to !== '/' && to !== '/admin' && path.startsWith(`${to}/`))
  const veille = (v: string) => path === '/veille' && vue === v

  const sections: NavSection[] = [
    {
      title: 'Actualité',
      items: [
        { to: '/articles', label: 'Articles', icon: Icons.feed, active: is('/articles') },
        { to: '/notes', label: 'Notes du jour', icon: Icons.note, active: is('/notes') },
        { to: '/signaux', label: 'Signaux et angles morts', icon: Icons.pulse, active: is('/signaux') },
        { to: '/rumeurs', label: 'Rumeurs vérifiées', icon: Icons.chat, active: is('/rumeurs') },
        { to: '/acteurs', label: 'Acteurs', icon: Icons.users, active: is('/acteurs') },
        { to: '/provinces', label: 'Provinces', icon: Icons.map, active: is('/provinces') },
        { to: '/medias', label: 'Médias et crédibilité', icon: Icons.shield, active: is('/medias') },
      ],
    },
    {
      title: 'Ma veille',
      items: [
        { to: '/veille', label: 'Fil de veille', icon: Icons.note, active: veille('fil') },
        { to: '/veille', search: { vue: 'carte' }, label: 'Carte des provinces', icon: Icons.map, active: veille('carte') },
        { to: '/veille', search: { vue: 'note' }, label: 'Note de veille', icon: Icons.note, active: veille('note') },
        {
          to: '/veille',
          search: { vue: 'enregistres' },
          label: `Enregistrés${library.saved.length ? ` · ${library.saved.length}` : ''}`,
          icon: Icons.bookmark,
          active: veille('enregistres'),
        },
        { to: '/veille', search: { vue: 'historique' }, label: 'Historique', icon: Icons.history, active: veille('historique') },
      ],
    },
  ]

  if (admin) {
    sections.push({
      title: 'Administration',
      items: [
        { to: '/admin', label: 'Tableau de bord', icon: Icons.home, active: path === '/admin' },
        { to: '/admin/crawler', label: 'Crawler et sources', icon: Icons.spider, active: is('/admin/crawler') },
        { to: '/admin/corpus', label: 'Corpus', icon: Icons.db, active: is('/admin/corpus') },
        { to: '/admin/medias', label: 'Crédibilité des médias', icon: Icons.shield, active: is('/admin/medias') },
        { to: '/admin/rumeurs', label: 'Rumeurs', icon: Icons.chat, active: is('/admin/rumeurs') },
        { to: '/admin/alerts', label: 'Alertes', icon: Icons.bell, active: is('/admin/alerts') },
      ],
    })
  }

  sections.push({
    title: 'Compte',
    items: [
      { to: '/', label: 'Accueil du site', icon: Icons.globe, active: path === '/' },
      admin
        ? {
            label: admin.email ? `Se déconnecter (${admin.email})` : 'Se déconnecter',
            icon: Icons.out,
            onClick: () => {
              void logout().then(() => window.location.assign('/admin/login'))
            },
          }
        : { to: '/admin/login', label: 'Connexion administrateur', icon: Icons.out, active: path === '/admin/login' },
    ],
  })

  return sections
}
