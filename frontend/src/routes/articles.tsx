import { createFileRoute, Link, useNavigate } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { ArticleCard } from '#/features/articles/ArticleCard'
import { FacetGroup } from '#/features/articles/FacetPanel'
import { getArticles, getFacets, getMeta, rssUrl, type Facets, type Meta, type Tone, type VeilleArticle } from '#/lib/api'
import { TONE } from '#/lib/trust'

type Search = {
  q?: string
  province?: string
  theme?: string
  lang?: string
  source?: string
  days?: number
  page?: number
  sort?: 'date' | 'pertinence'
  tone?: Tone
}

const PERIODS = [
  { code: '1', label: 'Dernières 24 heures' },
  { code: '7', label: '7 derniers jours' },
  { code: '30', label: '30 derniers jours' },
  { code: '365', label: '12 derniers mois' },
]

export const Route = createFileRoute('/articles')({
  validateSearch: (s: Record<string, unknown>): Search => ({
    q: typeof s.q === 'string' && s.q ? s.q : undefined,
    province: typeof s.province === 'string' && s.province ? s.province : undefined,
    theme: typeof s.theme === 'string' && s.theme ? s.theme : undefined,
    lang: typeof s.lang === 'string' && s.lang ? s.lang : undefined,
    source: typeof s.source === 'string' && s.source ? s.source : undefined,
    days: Number(s.days) > 0 ? Number(s.days) : undefined,
    page: Number(s.page) > 1 ? Number(s.page) : undefined,
    sort: s.sort === 'pertinence' ? 'pertinence' : undefined,
    tone: s.tone === 'negative' || s.tone === 'neutral' || s.tone === 'positive' ? s.tone : undefined,
  }),
  head: () => ({ meta: [{ title: 'Articles — RDC News Intelligence' }] }),
  component: ArticlesPage,
})

const PAGE_SIZE = 20

function ArticlesPage() {
  const search = Route.useSearch()
  const navigate = useNavigate({ from: '/articles' })
  const [meta, setMeta] = useState<Meta | null>(null)
  const [facets, setFacets] = useState<Facets | null>(null)
  const [data, setData] = useState<{ total: number; items: VeilleArticle[] } | null>(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [q, setQ] = useState(search.q ?? '')
  const [filtersOpen, setFiltersOpen] = useState(false)

  useEffect(() => {
    getMeta().then(setMeta).catch(() => undefined)
  }, [])
  useEffect(() => {
    getFacets(search.days ?? 365).then(setFacets).catch(() => undefined)
  }, [search.days])
  useEffect(() => {
    setLoading(true)
    setError(null)
    getArticles({ ...search, limit: PAGE_SIZE })
      .then(setData)
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
      .finally(() => setLoading(false))
  }, [search.q, search.province, search.theme, search.lang, search.source, search.days, search.page, search.sort, search.tone])
  useEffect(() => setQ(search.q ?? ''), [search.q])

  const set = (patch: Partial<Search>) => navigate({ search: (prev) => ({ ...prev, ...patch, page: undefined }) })

  const provinceNames = useMemo(() => Object.fromEntries((meta?.provinces ?? []).map((p) => [p.code, p.name])), [meta])
  const themeLabels = useMemo(() => Object.fromEntries((meta?.themes ?? []).map((t) => [t.code, t.label])), [meta])
  const langNames = useMemo(() => Object.fromEntries((meta?.langs ?? []).map((l) => [l.code, l.name])), [meta])
  const sources = useMemo(() => Object.fromEntries((meta?.sources ?? []).map((s) => [s.id, s])), [meta])

  const activeFilters = [
    search.province && { key: 'province' as const, label: provinceNames[search.province] ?? search.province },
    search.theme && { key: 'theme' as const, label: themeLabels[search.theme] ?? search.theme },
    search.lang && { key: 'lang' as const, label: langNames[search.lang] ?? search.lang },
    search.source && { key: 'source' as const, label: sources[search.source]?.name ?? search.source },
    search.tone && { key: 'tone' as const, label: TONE[search.tone].label },
    search.days && { key: 'days' as const, label: PERIODS.find((p) => p.code === String(search.days))?.label ?? `${search.days} jours` },
  ].filter(Boolean) as Array<{ key: keyof Search; label: string }>

  const page = search.page ?? 1
  const pages = data ? Math.max(1, Math.ceil(data.total / PAGE_SIZE)) : 1

  const facetPanel = (
    <nav aria-label="Filtres des articles" className="rounded-lg border border-[var(--line)] bg-[var(--surface)] px-3 py-1">
      <FacetGroup
        title="Période"
        options={PERIODS}
        selected={search.days ? String(search.days) : null}
        onSelect={(c) => set({ days: c ? Number(c) : undefined })}
        allLabel="Toutes les dates"
      />
      <FacetGroup
        title="Provinces"
        options={(facets?.provinces ?? meta?.provinces.map((p) => ({ code: p.code, label: p.name, count: undefined })) ?? []).slice().sort((a, b) => (b.count ?? 0) - (a.count ?? 0))}
        selected={search.province ?? null}
        onSelect={(c) => set({ province: c ?? undefined })}
        allLabel="Toute la RDC"
      />
      <FacetGroup
        title="Thèmes"
        options={facets?.themes ?? meta?.themes.map((t) => ({ code: t.code, label: t.label })) ?? []}
        selected={search.theme ?? null}
        onSelect={(c) => set({ theme: c ?? undefined })}
        allLabel="Tous les thèmes"
      />
      <FacetGroup
        title="Langues"
        options={facets?.langs ?? []}
        selected={search.lang ?? null}
        onSelect={(c) => set({ lang: c ?? undefined })}
        defaultOpen={false}
        hideEmpty
      />
      <FacetGroup
        title="Ton"
        options={facets?.tones ?? []}
        selected={search.tone ?? null}
        onSelect={(c) => set({ tone: (c as Tone | null) ?? undefined })}
        allLabel="Tous les tons"
        defaultOpen={false}
        hideEmpty
      />
      <FacetGroup
        title="Sources"
        options={facets?.sources ?? []}
        selected={search.source ?? null}
        onSelect={(c) => set({ source: c ?? undefined })}
        defaultOpen={false}
        maxVisible={6}
      />
    </nav>
  )

  return (
    <AppShell bare>
      <div className="border-b border-[var(--line)]">
        <ol className="mx-auto flex max-w-6xl items-center gap-2 px-5 py-4 text-[15px] text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
          <li>
            <Link to="/" className="no-underline hover:text-[var(--ink)]">
              RDC News Intelligence
            </Link>
          </li>
          <li aria-hidden>›</li>
          <li className="text-[var(--ink)]">Articles</li>
        </ol>
      </div>

      <div className="mx-auto grid max-w-6xl gap-10 px-5 py-8 lg:grid-cols-[230px_minmax(0,1fr)]">
        <aside className="hidden lg:block">{facetPanel}</aside>

        <section className="min-w-0 max-w-[680px]">
          <h1 className="text-2xl font-semibold tracking-tight">Articles</h1>
          <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
            L’actualité congolaise collectée auprès de médias nationaux, provinciaux et internationaux, classée
            automatiquement par province, thème et langue. Le classement est une aide à la lecture : l’article source fait foi.
          </p>

          <form
            role="search"
            className="mt-6 flex items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] pr-2 focus-within:border-[var(--brand)] focus-within:ring-2 focus-within:ring-[var(--brand-soft)]"
            onSubmit={(e) => {
              e.preventDefault()
              set({ q: q.trim() || undefined })
            }}
          >
            <label htmlFor="q" className="sr-only">
              Recherche dans les articles
            </label>
            <input
              id="q"
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder="Lieu, sujet, personnalité…"
              className="h-14 flex-1 bg-transparent px-4 text-[15px] outline-none placeholder:text-[var(--ink-soft)]"
            />
            <button type="submit" className="rounded-md p-2 text-[var(--ink-soft)] hover:text-[var(--ink)]" aria-label="Lancer la recherche">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden>
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" />
              </svg>
            </button>
          </form>

          <div className="mt-4 flex flex-wrap items-center gap-2">
            <button
              type="button"
              className="rounded-md border border-[var(--line)] px-3 py-1.5 text-sm lg:hidden"
              aria-expanded={filtersOpen}
              onClick={() => setFiltersOpen((v) => !v)}
            >
              Filtres{activeFilters.length ? ` (${activeFilters.length})` : ''}
            </button>
            {activeFilters.map((f) => (
              <button
                key={f.key}
                type="button"
                onClick={() => set({ [f.key]: undefined })}
                className="flex items-center gap-1.5 rounded-full border border-[var(--line)] px-3 py-1 text-sm hover:bg-[var(--paper)]"
                aria-label={`Retirer le filtre ${f.label}`}
              >
                {f.label}
                <span aria-hidden className="text-[var(--ink-soft)]">×</span>
              </button>
            ))}
            {activeFilters.length || search.q ? (
              <button type="button" className="text-sm text-[var(--brand)] hover:underline" onClick={() => navigate({ search: {} })}>
                Tout effacer
              </button>
            ) : null}
          </div>
          {filtersOpen ? <div className="mt-4 lg:hidden">{facetPanel}</div> : null}

          <div className="mt-6 flex flex-wrap items-center gap-2 text-[13px]">
            <label className="flex items-center gap-1 rounded-full border border-[var(--line)] px-3 py-1">
              <span className="text-[var(--ink-soft)]">Tri :</span>
              <select
                value={search.sort ?? 'date'}
                onChange={(e) => set({ sort: e.target.value === 'pertinence' ? 'pertinence' : undefined })}
                className="bg-transparent outline-none"
                aria-label="Ordre des résultats"
              >
                <option value="date">Plus récents</option>
                <option value="pertinence" disabled={!search.q}>Pertinence{search.q ? '' : ' (avec une recherche)'}</option>
              </select>
            </label>
            <a
              href={rssUrl({ province: search.province, theme: search.theme, lang: search.lang })}
              className="ml-auto flex items-center gap-1.5 rounded-full border border-[var(--line)] px-3 py-1 text-[var(--ink-soft)] no-underline hover:text-[var(--ink)]"
              title="Flux RSS de cette sélection (pour une radio, un site ou un lecteur RSS)"
            >
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.2" aria-hidden><path d="M4 11a9 9 0 0 1 9 9M4 4a16 16 0 0 1 16 16" /><circle cx="5" cy="19" r="1.5" fill="currentColor" /></svg>
              Flux RSS
            </a>
          </div>
          <p className="mt-4 text-sm text-[var(--ink-soft)]" aria-live="polite">
            {loading
              ? 'Chargement…'
              : data
                ? `${data.total.toLocaleString('fr-FR')} article${data.total > 1 ? 's' : ''}${search.q ? ` pour « ${search.q} »` : ''}`
                : ''}
          </p>
          {error ? <p className="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-[var(--danger-ink)]">{error}</p> : null}

          <div className="mt-2">
            {(data?.items ?? []).map((a) => (
              <ArticleCard
                key={a.id}
                article={a}
                sourceName={a.sourceId ? sources[a.sourceId]?.name : undefined}
                sourceKind={a.sourceId ? sources[a.sourceId]?.kind : undefined}
                provinceNames={provinceNames}
                themeLabels={themeLabels}
                langNames={langNames}
                highlight={search.q}
                onProvince={(c) => set({ province: c })}
                onTheme={(c) => set({ theme: c })}
              />
            ))}
            {data && data.items.length === 0 && !loading ? (
              <p className="py-10 text-[15px] text-[var(--ink-soft)]">Aucun article ne correspond à ces critères.</p>
            ) : null}
          </div>

          {pages > 1 ? (
            <nav className="mt-8 flex items-center justify-between text-sm" aria-label="Pagination">
              <button
                type="button"
                disabled={page <= 1}
                onClick={() => navigate({ search: (p) => ({ ...p, page: page - 1 > 1 ? page - 1 : undefined }) })}
                className="rounded-md border border-[var(--line)] px-3 py-2 disabled:opacity-40"
              >
                ← Précédent
              </button>
              <span className="text-[var(--ink-soft)]">
                Page {page} sur {pages}
              </span>
              <button
                type="button"
                disabled={page >= pages}
                onClick={() => navigate({ search: (p) => ({ ...p, page: page + 1 }) })}
                className="rounded-md border border-[var(--line)] px-3 py-2 disabled:opacity-40"
              >
                Suivant →
              </button>
            </nav>
          ) : null}
        </section>
      </div>
    </AppShell>
  )
}
