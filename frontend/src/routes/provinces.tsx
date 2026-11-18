import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { getFacets, getMeta, type Facets, type Meta } from '#/lib/api'

export const Route = createFileRoute('/provinces')({
  head: () => ({ meta: [{ title: 'Provinces — RDC News Intelligence' }] }),
  component: ProvincesPage,
})

const REGIONS = ['Ouest', 'Centre', 'Est', 'Nord-Est', 'Nord-Ouest', 'Sud-Est']

/** Répertoire : les 26 provinces regroupées par grande région, avec le volume d'articles sur 30 jours. */
function ProvincesPage() {
  const [meta, setMeta] = useState<Meta | null>(null)
  const [facets, setFacets] = useState<Facets | null>(null)
  useEffect(() => {
    getMeta().then(setMeta).catch(() => undefined)
    getFacets(30).then(setFacets).catch(() => undefined)
  }, [])
  const counts = useMemo(() => Object.fromEntries((facets?.provinces ?? []).map((p) => [p.code, p.count])), [facets])

  return (
    <AppShell bare>
      <div className="border-b border-[var(--line)]">
        <ol className="mx-auto flex max-w-6xl items-center gap-2 px-5 py-4 text-[15px] text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
          <li><Link to="/" className="no-underline hover:text-[var(--ink)]">RDC News Intelligence</Link></li>
          <li aria-hidden>›</li>
          <li className="text-[var(--ink)]">Provinces</li>
        </ol>
      </div>
      <div className="mx-auto max-w-6xl px-5 py-10">
        <h1 className="text-2xl font-semibold tracking-tight">Provinces</h1>
        <p className="mt-2 max-w-2xl text-[15px] leading-6 text-[var(--ink-soft)]">
          Les 26 provinces de la RDC et leur chef-lieu. Le chiffre indique le nombre d’articles qui les mentionnent sur les
          30 derniers jours ; il reflète la couverture médiatique, pas l’intensité des événements.
        </p>
        <div className="mt-10 grid gap-x-10 gap-y-10 md:grid-cols-2 lg:grid-cols-3">
          {REGIONS.map((region) => (
            <section key={region}>
              <h2 className="border-b border-[var(--line)] pb-2 text-sm font-semibold">{region}</h2>
              <ul className="mt-2">
                {(meta?.provinces ?? [])
                  .filter((p) => p.region === region)
                  .map((p) => (
                    <li key={p.code}>
                      <Link
                        to="/articles"
                        search={{ province: p.code }}
                        className="flex items-baseline justify-between gap-3 rounded-md px-2 py-2 no-underline hover:bg-[var(--paper-deep)]"
                      >
                        <span>
                          <span className="text-[15px] text-[var(--brand)]">{p.name}</span>
                          <span className="ml-2 text-[13px] text-[var(--ink-soft)]">{p.capital}</span>
                        </span>
                        <span className="text-[13px] tabular-nums text-[var(--ink-soft)]">{counts[p.code] ?? 0}</span>
                      </Link>
                    </li>
                  ))}
              </ul>
            </section>
          ))}
        </div>
      </div>
    </AppShell>
  )
}
