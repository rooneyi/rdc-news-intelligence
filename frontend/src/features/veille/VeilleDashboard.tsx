import { useEffect, useMemo, useState } from 'react'
import { AppLayout, Icons } from '#/components/site/AppLayout'
import { LogoMark } from '#/components/site/Logo'
import { ArticleCard } from '#/features/articles/ArticleCard'
import { FacetGroup } from '#/features/articles/FacetPanel'
import {
  clearVeilleToken,
  getApiBase,
  getMeta,
  getVeilleToken,
  setVeilleToken,
  veilleGet,
  type Meta,
  type ProvinceStat,
  type VeilleArticle,
} from '#/lib/api'
import { Link } from '@tanstack/react-router'
import { clearHistory, folders, moveToFolder, toggleSaved, useLibrary } from '#/lib/library'
import { formatDateFr } from '#/features/articles/ArticleCard'
import { ProvinceTileMap } from './ProvinceTileMap'

type View = 'fil' | 'carte' | 'note' | 'enregistres' | 'historique'

const PERIODS = [
  { code: '1', label: 'Dernières 24 heures' },
  { code: '7', label: '7 derniers jours' },
  { code: '30', label: '30 derniers jours' },
]

export function VeilleDashboard() {
  const [token, setToken] = useState<string | null>(null)
  const [ready, setReady] = useState(false)
  const [view, setView] = useState<View>('fil')
  const [meta, setMeta] = useState<Meta | null>(null)
  const [days, setDays] = useState(7)
  const [province, setProvince] = useState<string | null>(null)
  const [theme, setTheme] = useState<string | null>(null)
  const [lang, setLang] = useState<string | null>(null)
  const [q, setQ] = useState('')
  const [qApplied, setQApplied] = useState('')
  const [stats, setStats] = useState<ProvinceStat[]>([])
  const [feed, setFeed] = useState<{ total: number; items: VeilleArticle[] } | null>(null)
  const [page, setPage] = useState(1)
  const [digest, setDigest] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [loading, setLoading] = useState(false)
  const library = useLibrary()
  const [folder, setFolder] = useState<string | null>(null)

  useEffect(() => {
    setToken(getVeilleToken())
    setReady(true)
    getMeta().then(setMeta).catch(() => setMeta(null))
  }, [])

  const provinceNames = useMemo(() => Object.fromEntries((meta?.provinces ?? []).map((p) => [p.code, p.name])), [meta])
  const themeLabels = useMemo(() => Object.fromEntries((meta?.themes ?? []).map((t) => [t.code, t.label])), [meta])
  const langNames = useMemo(() => Object.fromEntries((meta?.langs ?? []).map((l) => [l.code, l.name])), [meta])
  const sources = useMemo(() => Object.fromEntries((meta?.sources ?? []).map((s) => [s.id, s])), [meta])

  useEffect(() => {
    if (!token) return
    veilleGet<{ provinces: ProvinceStat[] }>('/api/v1/veille/provinces', { days })
      .then((r) => setStats(r.provinces))
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [token, days])

  useEffect(() => {
    if (!token) return
    setLoading(true)
    setError(null)
    veilleGet<{ total: number; items: VeilleArticle[] }>('/api/v1/veille/feed', {
      days,
      province: province ?? undefined,
      theme: theme ?? undefined,
      lang: lang ?? undefined,
      q: qApplied || undefined,
      page,
      limit: 20,
    })
      .then(setFeed)
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
      .finally(() => setLoading(false))
  }, [token, days, province, theme, lang, qApplied, page])

  useEffect(() => setPage(1), [days, province, theme, lang, qApplied])
  useEffect(() => setDigest(null), [days, province, theme])

  useEffect(() => {
    if (view !== 'note' || !token || digest) return
    setDigest('Préparation de la note…')
    fetch(
      `${getApiBase()}/api/v1/veille/digest?` +
        new URLSearchParams({ days: String(days), format: 'text', ...(province ? { province } : {}), ...(theme ? { theme } : {}) }),
      { headers: { Authorization: `Bearer ${token}` } },
    )
      .then(async (r) => setDigest(r.ok ? await r.text() : `Erreur ${r.status}`))
      .catch(() => setDigest('Note indisponible (réseau).'))
  }, [view, token, days, province, theme, digest])

  if (!ready) return null
  if (!token) return <TokenGate onToken={(t) => { setVeilleToken(t); setToken(t) }} />

  const totalMentions = stats.reduce((n, s) => n + s.total, 0)
  const highMentions = stats.reduce((n, s) => n + s.high, 0)
  const pages = feed ? Math.max(1, Math.ceil(feed.total / 20)) : 1
  const titles: Record<View, string> = { fil: 'Fil d’actualité', carte: 'Carte des provinces', note: 'Note de veille', enregistres: 'Enregistrés', historique: 'Historique' }

  const filters = (
    <div className="rounded-lg border border-[var(--line)] bg-[var(--surface)] px-3 py-1">
      <FacetGroup title="Période" options={PERIODS} selected={String(days)} onSelect={(c) => setDays(c ? Number(c) : 7)} />
      <FacetGroup
        title="Provinces"
        options={(meta?.provinces ?? [])
          .map((p) => ({ code: p.code, label: p.name, count: stats.find((s) => s.code === p.code)?.total }))
          .sort((a, b) => (b.count ?? 0) - (a.count ?? 0))}
        selected={province}
        onSelect={setProvince}
        allLabel="Toute la RDC"
      />
      <FacetGroup title="Thèmes" options={(meta?.themes ?? []).map((t) => ({ code: t.code, label: t.label }))} selected={theme} onSelect={setTheme} allLabel="Tous les thèmes" />
      <FacetGroup title="Langues" options={(meta?.langs ?? []).map((l) => ({ code: l.code, label: l.name }))} selected={lang} onSelect={setLang} allLabel="Toutes" defaultOpen={false} />
    </div>
  )

  return (
    <AppLayout
      product="Espace veille"
      breadcrumb={['Veille', titles[view]]}
      sections={[
        {
          title: 'Vos contenus',
          items: [
            { label: 'Fil d’actualité', icon: Icons.feed, active: view === 'fil', onClick: () => setView('fil') },
            { label: 'Carte des provinces', icon: Icons.map, active: view === 'carte', onClick: () => setView('carte') },
            { label: 'Note de veille', icon: Icons.note, active: view === 'note', onClick: () => setView('note') },
            { label: `Enregistrés${library.saved.length ? ` · ${library.saved.length}` : ''}`, icon: Icons.bookmark, active: view === 'enregistres', onClick: () => setView('enregistres') },
            { label: 'Historique', icon: Icons.history, active: view === 'historique', onClick: () => setView('historique') },
          ],
        },
        {
          title: 'Liens',
          items: [
            { label: 'Signaux et angles morts', icon: Icons.pulse, to: '/signaux' },
            { label: 'Acteurs', icon: Icons.feed, to: '/acteurs' },
            { label: 'Articles publics', icon: Icons.globe, to: '/articles' },
            { label: 'Changer de jeton', icon: Icons.out, onClick: () => { clearVeilleToken(); setToken(null) } },
          ],
        },
      ]}
    >
      {error ? <p className="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-[var(--danger-ink)]">{error}</p> : null}

      <div className={view === 'enregistres' || view === 'historique' ? '' : 'grid gap-8 xl:grid-cols-[230px_minmax(0,1fr)]'}>
        {view === 'enregistres' || view === 'historique' ? null : <aside>{filters}</aside>}

        <section className="min-w-0">
          {view === 'fil' ? (
            <div className="max-w-[720px]">
              <h1 className="text-2xl font-semibold tracking-tight">
                Fil d’actualité{province ? ` — ${provinceNames[province] ?? province}` : ''}
              </h1>
              <form
                role="search"
                className="mt-5 flex items-center rounded-lg border border-[var(--line)] bg-[var(--surface)] pr-2 focus-within:border-[var(--brand)]"
                onSubmit={(e) => {
                  e.preventDefault()
                  setQApplied(q.trim())
                }}
              >
                <label htmlFor="vq" className="sr-only">Mot-clé</label>
                <input id="vq" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Mot-clé (ex. Kamituga, cobalt, CENI)" className="h-12 flex-1 bg-transparent px-4 text-[15px] outline-none" />
                <button type="submit" className="rounded-md px-3 py-1.5 text-sm text-[var(--brand)]">Rechercher</button>
              </form>
              <p className="mt-5 text-sm text-[var(--ink-soft)]" aria-live="polite">
                {loading ? 'Chargement…' : feed ? `${feed.total} article(s)` : ''}
              </p>
              {(feed?.items ?? []).map((a) => (
                <ArticleCard
                  key={a.id}
                  article={a}
                  sourceName={a.sourceId ? sources[a.sourceId]?.name : undefined}
                  sourceKind={a.sourceId ? sources[a.sourceId]?.kind : undefined}
                  provinceNames={provinceNames}
                  themeLabels={themeLabels}
                  langNames={langNames}
                  highlight={qApplied}
                  onProvince={setProvince}
                  onTheme={setTheme}
                />
              ))}
              {feed && feed.items.length === 0 ? <p className="py-8 text-[15px] text-[var(--ink-soft)]">Aucun article pour ces filtres.</p> : null}
              {pages > 1 ? (
                <div className="mt-6 flex items-center justify-between text-sm">
                  <button type="button" disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="rounded-md border border-[var(--line)] px-3 py-2 disabled:opacity-40">← Précédent</button>
                  <span className="text-[var(--ink-soft)]">Page {page} sur {pages}</span>
                  <button type="button" disabled={page >= pages} onClick={() => setPage((p) => p + 1)} className="rounded-md border border-[var(--line)] px-3 py-2 disabled:opacity-40">Suivant →</button>
                </div>
              ) : null}
            </div>
          ) : null}

          {view === 'carte' ? (
            <div className="max-w-[760px]">
              <h1 className="text-2xl font-semibold tracking-tight">Carte des provinces</h1>
              <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
                {totalMentions} mentions de province sur la période, dont {highMentions} sur des sujets sensibles. Un article peut
                concerner plusieurs provinces ; le volume reflète la couverture médiatique, pas l’intensité des événements.
              </p>
              <div className="mt-6 rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
                <ProvinceTileMap stats={stats} selected={province} onSelect={(c) => { setProvince(c); if (c) setView('fil') }} themeLabels={themeLabels} />
              </div>
              <table className="mt-6 w-full border-collapse text-sm">
                <caption className="sr-only">Articles par province</caption>
                <thead>
                  <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                    <th className="py-2 font-medium">Province</th>
                    <th className="py-2 text-right font-medium">Articles</th>
                    <th className="py-2 text-right font-medium">Sensibles</th>
                    <th className="py-2 text-right font-medium">Évolution</th>
                    <th className="py-2 pl-4 font-medium">Thème dominant</th>
                  </tr>
                </thead>
                <tbody>
                  {stats.filter((s) => s.total > 0).sort((a, b) => b.total - a.total).map((s) => (
                    <tr key={s.code} className="border-b border-[var(--line)]">
                      <td className="py-2">{s.name}</td>
                      <td className="py-2 text-right tabular-nums">{s.total}</td>
                      <td className="py-2 text-right tabular-nums">{s.high}</td>
                      <td className="py-2 text-right tabular-nums">{s.delta > 0 ? `+${s.delta}` : s.delta}</td>
                      <td className="py-2 pl-4 text-[var(--ink-soft)]">{s.topTheme ? themeLabels[s.topTheme] : '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : null}

          {view === 'enregistres' ? (
            <div className="max-w-[760px]">
              <h1 className="text-2xl font-semibold tracking-tight">Enregistrés</h1>
              <p className="mt-2 text-[15px] text-[var(--ink-soft)]">
                Les articles marqués avec le bouton Enregistrer, rangés par dossier (par client, projet ou province). Ils sont
                conservés dans ce navigateur.
              </p>
              <div className="mt-6 flex flex-wrap gap-2">
                {[null, ...folders(library.saved)].map((f) => (
                  <button
                    key={f ?? '__all'}
                    type="button"
                    aria-pressed={folder === f}
                    onClick={() => setFolder(f)}
                    className={`rounded-full border px-3 py-1 text-sm ${folder === f ? 'border-[var(--ink)] bg-[var(--ink)] text-[var(--surface)]' : 'border-[var(--line)]'}`}
                  >
                    {f ?? 'Tous'} · {library.saved.filter((x) => f === null || x.folder === f).length}
                  </button>
                ))}
              </div>
              <ul className="mt-4">
                {library.saved
                  .filter((x) => folder === null || x.folder === folder)
                  .map((x) => (
                    <li key={x.id} className="flex items-start justify-between gap-4 border-b border-[var(--line)] py-4">
                      <div className="min-w-0">
                        <Link to="/articles/$id" params={{ id: String(x.id) }} className="text-[15px] text-[var(--brand)] no-underline hover:underline">{x.title}</Link>
                        <p className="mt-1 text-[13px] text-[var(--ink-soft)]">
                          {formatDateFr(x.publishedAt)} · {x.sourceId ? sources[x.sourceId]?.name ?? x.sourceId : 'Source'}
                          {x.provinces.length ? ` · ${x.provinces.map((p) => provinceNames[p] ?? p).join(', ')}` : ''}
                        </p>
                      </div>
                      <div className="flex shrink-0 items-center gap-2">
                        <label className="sr-only" htmlFor={`f-${x.id}`}>Dossier</label>
                        <input
                          id={`f-${x.id}`}
                          list="dossiers"
                          defaultValue={x.folder}
                          onBlur={(e) => moveToFolder(x.id, e.target.value)}
                          className="h-8 w-36 rounded-md border border-[var(--line)] bg-[var(--surface)] px-2 text-xs"
                        />
                        <button type="button" onClick={() => toggleSaved({ ...x })} className="rounded-md px-2 py-1 text-xs text-[var(--ink-soft)] hover:text-[var(--danger-ink)]">Retirer</button>
                      </div>
                    </li>
                  ))}
              </ul>
              <datalist id="dossiers">{folders(library.saved).map((f) => <option key={f} value={f} />)}</datalist>
              {library.saved.length === 0 ? <p className="py-8 text-[15px] text-[var(--ink-soft)]">Aucun article enregistré. Utilisez l’icône signet sur un article.</p> : null}
            </div>
          ) : null}

          {view === 'historique' ? (
            <div className="max-w-[760px]">
              <div className="flex items-center justify-between">
                <h1 className="text-2xl font-semibold tracking-tight">Historique</h1>
                {library.history.length ? <button type="button" onClick={clearHistory} className="text-sm text-[var(--ink-soft)] hover:text-[var(--ink)]">Effacer l’historique</button> : null}
              </div>
              <p className="mt-2 text-[15px] text-[var(--ink-soft)]">Les derniers articles ouverts depuis ce navigateur.</p>
              <ul className="mt-4">
                {library.history.map((h) => (
                  <li key={h.id} className="border-b border-[var(--line)] py-4">
                    <Link to="/articles/$id" params={{ id: String(h.id) }} className="text-[15px] text-[var(--brand)] no-underline hover:underline">{h.title}</Link>
                    <p className="mt-1 text-[13px] text-[var(--ink-soft)]">
                      Consulté le {new Date(h.viewedAt).toLocaleString('fr-FR', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}
                      {h.sourceId ? ` · ${sources[h.sourceId]?.name ?? h.sourceId}` : ''}
                    </p>
                  </li>
                ))}
              </ul>
              {library.history.length === 0 ? <p className="py-8 text-[15px] text-[var(--ink-soft)]">Aucun article consulté pour l’instant.</p> : null}
            </div>
          ) : null}

          {view === 'note' ? (
            <div className="max-w-[720px]">
              <h1 className="text-2xl font-semibold tracking-tight">Note de veille</h1>
              <p className="mt-2 text-[15px] text-[var(--ink-soft)]">
                {province ? provinceNames[province] : 'RDC'} · {PERIODS.find((p) => p.code === String(days))?.label.toLowerCase()}
                {theme ? ` · ${themeLabels[theme]}` : ''}
              </p>
              <pre className="mt-6 whitespace-pre-wrap rounded-lg border border-[var(--line)] bg-[var(--surface)] p-6 font-sans text-[15px] leading-7">{digest ?? ''}</pre>
              <button type="button" className="mt-4 text-sm text-[var(--brand)] hover:underline" onClick={() => digest && navigator.clipboard?.writeText(digest)}>
                Copier la note
              </button>
            </div>
          ) : null}
        </section>
      </div>
    </AppLayout>
  )
}

function TokenGate({ onToken }: { onToken: (t: string) => void }) {
  const [value, setValue] = useState('')
  return (
    <div className="flex min-h-dvh items-center justify-center bg-[var(--paper)] px-5">
      <form
        className="w-full max-w-sm rounded-xl border border-[var(--line)] bg-[var(--surface)] p-8"
        onSubmit={(e) => {
          e.preventDefault()
          if (value.trim()) onToken(value.trim())
        }}
      >
        <LogoMark size={32} />
        <h1 className="mt-6 text-xl font-semibold tracking-tight">Espace veille</h1>
        <p className="mt-2 text-sm leading-6 text-[var(--ink-soft)]">Saisissez le jeton d’accès fourni à votre organisation.</p>
        <label htmlFor="token" className="mt-6 block text-sm font-medium">Jeton d’accès</label>
        <input id="token" type="password" autoComplete="off" value={value} onChange={(e) => setValue(e.target.value)} className="mt-2 h-11 w-full rounded-md border border-[var(--line)] px-3 text-sm outline-none focus:border-[var(--brand)]" />
        <button type="submit" className="mt-5 h-11 w-full rounded-md bg-[var(--brand)] text-sm font-medium text-[var(--on-brand)] hover:bg-[var(--brand-hover)]">Ouvrir</button>
        <a href="/" className="mt-4 block text-center text-sm text-[var(--ink-soft)] no-underline hover:text-[var(--ink)]">Retour au site</a>
      </form>
    </div>
  )
}
