import { createFileRoute, Link, useNavigate } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { FacetGroup } from '#/features/articles/FacetPanel'
import { getActors, getMeta, type Actor, type Meta } from '#/lib/api'

type Search = { type?: string; days?: number; province?: string }

export const Route = createFileRoute('/acteurs')({
  validateSearch: (s: Record<string, unknown>): Search => ({
    type: typeof s.type === 'string' && s.type ? s.type : undefined,
    days: Number(s.days) > 0 ? Number(s.days) : undefined,
    province: typeof s.province === 'string' && s.province ? s.province : undefined,
  }),
  head: () => ({ meta: [{ title: 'Acteurs — RDC News Intelligence' }] }),
  component: ActeursPage,
})

const TREND: Record<Actor['trend'], { label: string; tone: string }> = {
  hausse: { label: '↑ En hausse', tone: 'text-[var(--warn-ink)]' },
  baisse: { label: '↓ En baisse', tone: 'text-[var(--ink-soft)]' },
  stable: { label: 'Stable', tone: 'text-[var(--ink-soft)]' },
  nouveau: { label: 'Nouveau', tone: 'text-[var(--brand)]' },
}

const PERIODS = [
  { code: '7', label: '7 derniers jours' },
  { code: '30', label: '30 derniers jours' },
  { code: '90', label: '90 derniers jours' },
]

function ActeursPage() {
  const search = Route.useSearch()
  const navigate = useNavigate({ from: '/acteurs' })
  const days = search.days ?? 30
  const [data, setData] = useState<Awaited<ReturnType<typeof getActors>> | null>(null)
  const [meta, setMeta] = useState<Meta | null>(null)

  useEffect(() => {
    getMeta().then(setMeta).catch(() => undefined)
  }, [])
  useEffect(() => {
    setData(null)
    getActors(days, search.province).then(setData).catch(() => undefined)
  }, [days, search.province])

  const set = (patch: Partial<Search>) => navigate({ search: (p) => ({ ...p, ...patch }) })
  const items = (data?.items ?? []).filter((a) => !search.type || a.type === search.type)
  const max = Math.max(1, ...items.map((a) => Math.max(a.count, a.previous)))
  const typeCounts = useMemo(() => {
    const out: Record<string, number> = {}
    for (const a of data?.items ?? []) out[a.type] = (out[a.type] ?? 0) + a.count
    return out
  }, [data])

  return (
    <AppShell bare>
      <div className="border-b border-[var(--line)]">
        <ol className="mx-auto flex max-w-6xl items-center gap-2 px-5 py-4 text-[15px] text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
          <li><Link to="/" className="no-underline hover:text-[var(--ink)]">RDC News Intelligence</Link></li>
          <li aria-hidden>›</li>
          <li className="text-[var(--ink)]">Acteurs</li>
        </ol>
      </div>
      <div className="mx-auto grid max-w-6xl gap-10 px-5 py-10 lg:grid-cols-[230px_minmax(0,1fr)]">
        <aside>
          <nav aria-label="Filtres des acteurs" className="rounded-lg border border-[var(--line)] bg-[var(--surface)] px-3 py-1">
            <FacetGroup title="Période" options={PERIODS} selected={String(days)} onSelect={(c) => set({ days: c ? Number(c) : undefined })} />
            <FacetGroup
              title="Catégories"
              options={Object.entries(data?.types ?? {}).map(([code, label]) => ({ code, label, count: typeCounts[code] ?? 0 }))}
              selected={search.type ?? null}
              onSelect={(c) => set({ type: c ?? undefined })}
              allLabel="Tous les acteurs"
            />
            <FacetGroup
              title="Province"
              options={(meta?.provinces ?? []).map((p) => ({ code: p.code, label: p.name }))}
              selected={search.province ?? null}
              onSelect={(c) => set({ province: c ?? undefined })}
              allLabel="Toute la RDC"
              defaultOpen={false}
            />
          </nav>
        </aside>

        <section className="min-w-0 max-w-[760px]">
          <h1 className="text-2xl font-semibold tracking-tight">Acteurs</h1>
          <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
            Groupes armés, forces de sécurité, institutions, organisations humanitaires, entreprises publiques et pays
            cités dans les articles, comparés à la période précédente de même durée. Seules les organisations sont suivies,
            pas les personnes.
          </p>

          <div className="mt-6 flex items-center gap-4 text-[13px] text-[var(--ink-soft)]" aria-hidden>
            <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-5 rounded-full bg-[var(--brand)]" /> Période choisie</span>
            <span className="flex items-center gap-1.5"><span className="inline-block h-2.5 w-5 rounded-full bg-[var(--line-strong)]" /> Période précédente</span>
          </div>

          <table className="mt-4 w-full border-collapse text-sm">
            <caption className="sr-only">Articles mentionnant chaque acteur</caption>
            <thead>
              <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                <th className="py-2 font-medium">Acteur</th>
                <th className="w-[40%] py-2 font-medium">Articles</th>
                <th className="py-2 text-right font-medium">Tendance</th>
              </tr>
            </thead>
            <tbody>
              {items.map((a) => (
                <tr key={a.code} className={`border-b border-[var(--line)] ${a.count === 0 && a.previous === 0 ? 'opacity-50' : ''}`}>
                  <td className="py-3 pr-3 align-top">
                    <Link
                      to="/articles"
                      search={{ q: a.query, province: search.province, days: days }}
                      className="text-[15px] text-[var(--brand)] no-underline hover:underline"
                    >
                      {a.label}
                    </Link>
                    <p className="text-[13px] text-[var(--ink-soft)]">{a.typeLabel}</p>
                  </td>
                  <td className="py-3 align-top" title={`${a.count} articles, contre ${a.previous} sur la période précédente`}>
                    <div className="flex items-center gap-2">
                      <span className="h-2.5 rounded-full bg-[var(--brand)]" style={{ width: `${Math.max(1, (a.count / max) * 85)}%` }} />
                      <span className="tabular-nums">{a.count}</span>
                    </div>
                    <div className="mt-1 flex items-center gap-2 text-[12px] text-[var(--ink-soft)]">
                      <span className="h-1.5 rounded-full bg-[var(--line-strong)]" style={{ width: `${Math.max(1, (a.previous / max) * 85)}%` }} />
                      <span className="tabular-nums">{a.previous}</span>
                    </div>
                  </td>
                  <td className={`py-3 text-right align-top ${TREND[a.trend].tone}`}>{TREND[a.trend].label}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {!data ? <p className="mt-6 text-sm text-[var(--ink-soft)]">Chargement…</p> : null}
          <p className="mt-6 text-[13px] leading-6 text-[var(--ink-soft)]">
            Comptage : articles dont le titre ou le texte cite l’acteur (sigle ou nom). Être cité ne dit rien du rôle de
            l’acteur dans l’événement ; lisez les articles avant de conclure.
          </p>
        </section>
      </div>
    </AppShell>
  )
}
