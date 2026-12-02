import { Fragment, useEffect, useMemo, useState } from 'react'
import { apiGet, apiPostJson, type AdminSource, type SourceTest } from '#/lib/api'

type Status = {
  running?: boolean
  status?: string
  sourcesEnabled?: number
  message?: string
  pending?: number
  mode?: 'sync' | 'worker'
  lastScheduledAt?: string | null
  vectors?: number
  articles?: number
  latest?: null | {
    status?: string
    saved?: number
    skipped?: number
    note?: string | null
    startedAt?: string
    endedAt?: string | null
  }
}

type RunResult = { status?: string; saved?: number; skipped?: number; bySource?: Array<{ sourceId: string; mode: string; found: number; saved: number }> ; error?: string }

const KIND: Record<string, string> = {
  media: 'Presse',
  media_eco: 'Économie',
  factcheck: 'Vérification',
  officiel: 'Officiel',
  onu: 'ONU',
  sante_autorite: 'Santé',
  international: 'International',
}

const STATUS: Record<string, string> = { completed: 'terminée', failed: 'en échec', running: 'en cours', queued: 'en attente', busy: 'occupée' }

const FILTERS = [
  { code: 'all', label: 'Toutes' },
  { code: 'enabled', label: 'Actives' },
  { code: 'silent', label: 'Muettes 7 j' },
  { code: 'disabled', label: 'Désactivées' },
] as const

function ago(iso: string | null): string {
  if (!iso) return 'jamais'
  const diff = Date.now() - new Date(iso).getTime()
  if (Number.isNaN(diff)) return '—'
  const h = Math.round(diff / 3_600_000)
  if (h < 1) return 'il y a moins d’1 h'
  if (h < 48) return `il y a ${h} h`
  return `il y a ${Math.round(h / 24)} j`
}

export function AdminCrawler() {
  const [status, setStatus] = useState<Status | null>(null)
  const [sources, setSources] = useState<AdminSource[]>([])
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState<string | null>(null)
  const [limit, setLimit] = useState(50)
  const [lastRun, setLastRun] = useState<RunResult | null>(null)
  const [tests, setTests] = useState<Record<string, SourceTest>>({})
  const [filter, setFilter] = useState<(typeof FILTERS)[number]['code']>('all')

  async function refresh() {
    try {
      const [s, list] = await Promise.all([
        apiGet<Status>('/api/v1/admin/crawler', { admin: true }),
        apiGet<{ items: AdminSource[] }>('/api/v1/admin/sources', { admin: true }),
      ])
      setStatus(s)
      setSources(list.items)
      setError(null)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erreur')
    }
  }

  useEffect(() => {
    void refresh()
  }, [])

  // Collecte en arrière-plan : on suit son avancement toutes les 5 secondes.
  const active = Boolean(status?.running) || (status?.pending ?? 0) > 0
  useEffect(() => {
    if (!active) return
    const t = setInterval(() => void refresh(), 5000)
    return () => clearInterval(t)
  }, [active])

  async function run(sourceId?: string, history = false) {
    setBusy(history ? '__history__' : (sourceId ?? '__all__'))
    setError(null)
    try {
      const body = history ? { limit: 5000, mode: 'historique' } : sourceId ? { limit: 20, sourceId } : { limit }
      const res = await apiPostJson<RunResult>('/api/v1/admin/crawler/run', body, { admin: true })
      setLastRun(res)
      await refresh()
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erreur')
    } finally {
      setBusy(null)
    }
  }

  async function test(id: string) {
    setBusy(`test:${id}`)
    try {
      const res = await apiPostJson<SourceTest>(`/api/v1/admin/sources/${encodeURIComponent(id)}/test`, {}, { admin: true })
      setTests((t) => ({ ...t, [id]: res }))
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erreur')
    } finally {
      setBusy(null)
    }
  }

  const counts = useMemo(
    () => ({
      enabled: sources.filter((s) => s.enabled).length,
      silent: sources.filter((s) => s.enabled && s.articlesThisWeek === 0).length,
      disabled: sources.filter((s) => !s.enabled).length,
      week: sources.reduce((n, s) => n + s.articlesThisWeek, 0),
    }),
    [sources],
  )
  const shown = sources
    .filter((s) => (filter === 'enabled' ? s.enabled : filter === 'disabled' ? !s.enabled : filter === 'silent' ? s.enabled && s.articlesThisWeek === 0 : true))
    .sort((a, b) => Number(b.enabled) - Number(a.enabled) || b.articlesThisWeek - a.articlesThisWeek)

  return (
    <div className="flex flex-col gap-6">
      {error ? <p className="rounded-md bg-red-50 px-3 py-2 text-sm text-[var(--danger-ink)]">{error}</p> : null}

      <div className="grid gap-px overflow-hidden rounded-lg border border-[var(--line)] bg-[var(--line)] sm:grid-cols-4">
        <Tile label="Sources actives" value={counts.enabled} />
        <Tile label="Articles collectés (7 j)" value={counts.week} />
        <Tile label="Sources muettes (7 j)" value={counts.silent} warn={counts.silent > 0} />
        <Tile label="Désactivées" value={counts.disabled} />
      </div>

      <section className="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div>
            <h2 className="text-base font-semibold">Collecte</h2>
            <p className="mt-1 text-sm text-[var(--ink-soft)]" aria-live="polite">
              {status?.running
                ? 'Une collecte est en cours… (la page se met à jour toute seule)'
                : (status?.pending ?? 0) > 0
                  ? 'Collecte en attente : le worker la démarre dans quelques secondes.'
                : status?.latest
                  ? `Dernière collecte : ${STATUS[status.latest.status ?? ''] ?? status.latest.status ?? '—'} · ${status.latest.saved ?? 0} nouveaux, ${status.latest.skipped ?? 0} déjà connus · ${ago(status.latest.endedAt ?? status.latest.startedAt ?? null)}`
                  : 'Aucune collecte enregistrée.'}
            </p>
            {status?.mode === 'worker' || status?.articles ? (
              <p className="mt-1 text-xs text-[var(--ink-soft)]">
                {status?.mode === 'worker'
                  ? `Collecte automatique toutes les 30 min${status.lastScheduledAt ? ` · dernière ${ago(status.lastScheduledAt)}` : ''}`
                  : 'Collecte manuelle uniquement (pas de worker)'}
                {status?.articles ? ` · ${status.vectors ?? 0} / ${status.articles} articles vectorisés` : ''}
              </p>
            ) : null}
          </div>
          <div className="flex items-center gap-2">
            <label htmlFor="limit" className="text-sm text-[var(--ink-soft)]">Articles max</label>
            <select id="limit" value={limit} onChange={(e) => setLimit(Number(e.target.value))} className="h-10 rounded-md border border-[var(--line)] bg-[var(--surface)] px-2 text-sm">
              {[20, 50, 100, 200].map((n) => <option key={n} value={n}>{n}</option>)}
            </select>
            <button
              type="button"
              onClick={() => void run()}
              disabled={busy !== null || active}
              className="h-10 rounded-md bg-[var(--brand)] px-4 text-sm font-medium text-[var(--on-brand)] hover:bg-[var(--brand-hover)] disabled:opacity-50"
            >
              {busy === '__all__' ? 'Collecte en cours…' : 'Lancer une collecte'}
            </button>
            <button
              type="button"
              onClick={() => void run(undefined, true)}
              disabled={busy !== null || active || status?.mode !== 'worker'}
              title="Remonte les archives de chaque source (pages suivantes des flux, plans du site) : jusqu’à 5 000 nouveaux articles, en arrière-plan."
              className="h-10 rounded-md border border-[var(--line)] px-4 text-sm font-medium hover:bg-[var(--paper-deep)] disabled:opacity-50"
            >
              {busy === '__history__' ? 'Demande envoyée…' : 'Collecte historique'}
            </button>
          </div>
        </div>
        {lastRun?.bySource?.length ? (
          <p className="mt-3 text-sm text-[var(--ink-soft)]">
            Résultat : {lastRun.saved ?? 0} nouveaux articles ·{' '}
            {lastRun.bySource.filter((s) => s.found === 0).length} source(s) sans article lisible.
          </p>
        ) : null}
      </section>

      <section className="rounded-lg border border-[var(--line)] bg-[var(--surface)]">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--line)] px-5 py-3">
          <h2 className="text-base font-semibold">Sources ({sources.length})</h2>
          <div className="flex gap-1" role="group" aria-label="Filtrer les sources">
            {FILTERS.map((f) => (
              <button
                key={f.code}
                type="button"
                aria-pressed={filter === f.code}
                onClick={() => setFilter(f.code)}
                className={`rounded-md px-3 py-1.5 text-sm ${filter === f.code ? 'bg-[var(--paper-deep)] font-medium' : 'text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
              >
                {f.label}
              </button>
            ))}
          </div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[820px] border-collapse text-sm">
            <thead>
              <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                <th className="px-5 py-2.5 font-medium">Source</th>
                <th className="px-3 py-2.5 font-medium">Type</th>
                <th className="px-3 py-2.5 font-medium">Couverture</th>
                <th className="px-3 py-2.5 text-right font-medium">Articles</th>
                <th className="whitespace-nowrap px-3 py-2.5 text-right font-medium">7 jours</th>
                <th className="whitespace-nowrap px-3 py-2.5 font-medium">Dernier article</th>
                <th className="px-5 py-2.5 text-right font-medium">Actions</th>
              </tr>
            </thead>
            <tbody>
              {shown.map((s) => {
                const t = tests[s.id]
                return (
                  <Fragment key={s.id}>
                    <tr className="border-b border-[var(--line)] align-top">
                      <td className="px-5 py-3">
                        <div className="flex items-center gap-2">
                          <span className={`h-2 w-2 shrink-0 rounded-full ${!s.enabled ? 'bg-[var(--line-strong)]' : s.articlesThisWeek > 0 ? 'bg-[var(--ok-ink)]' : 'bg-[#d97706]'}`} aria-hidden />
                          <a href={s.url} target="_blank" rel="noreferrer" className="font-medium no-underline hover:underline">{s.name}</a>
                        </div>
                        <p className="mt-0.5 pl-4 text-xs text-[var(--ink-soft)]">
                          {s.id} · {s.lang}
                          {!s.enabled ? ' · désactivée' : s.articlesThisWeek === 0 ? ' · aucun article cette semaine' : ''}
                        </p>
                      </td>
                      <td className="px-3 py-3"><span className="rounded bg-[var(--paper-deep)] px-2 py-0.5 text-xs">{KIND[s.kind] ?? s.kind}</span></td>
                      <td className="px-3 py-3 text-[var(--ink-soft)]">{Array.isArray(s.coverage) ? s.coverage.join(', ') : 'Nationale'}</td>
                      <td className="px-3 py-3 text-right tabular-nums">{s.articles}</td>
                      <td className="px-3 py-3 text-right tabular-nums">{s.articlesThisWeek}</td>
                      <td className="px-3 py-3 text-[var(--ink-soft)]">{ago(s.lastCollectedAt)}</td>
                      <td className="whitespace-nowrap px-5 py-3 text-right">
                        <button type="button" onClick={() => void test(s.id)} disabled={busy !== null} className="rounded-md border border-[var(--line)] px-2.5 py-1 text-xs hover:bg-[var(--paper)] disabled:opacity-50">
                          {busy === `test:${s.id}` ? 'Test…' : 'Tester'}
                        </button>{' '}
                        <button type="button" onClick={() => void run(s.id)} disabled={busy !== null || !s.enabled} className="rounded-md border border-[var(--line)] px-2.5 py-1 text-xs hover:bg-[var(--paper)] disabled:opacity-50">
                          {busy === s.id ? 'Collecte…' : 'Collecter'}
                        </button>
                      </td>
                    </tr>
                    {t ? (
                      <tr className="border-b border-[var(--line)] bg-[var(--paper)]">
                        <td colSpan={7} className="px-5 py-3 text-sm">
                          <p>
                            <span className={`mr-2 rounded px-2 py-0.5 text-xs ${t.status === 'ok' ? 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' : t.status === 'faible' ? 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' : 'bg-red-50 text-[var(--danger-ink)]'}`}>
                              {t.status === 'ok' ? 'Exploitable' : t.status === 'faible' ? 'Contenu trop court' : 'Échec'}
                            </span>
                            Lecture {t.mode === 'feed' ? 'par flux RSS' : t.mode === 'html' ? 'de la page HTML' : t.mode} · {t.articles} article(s), {t.withDate} daté(s), {t.avgChars} caractères en moyenne · {t.ms} ms
                          </p>
                          {t.error ? <p className="mt-1 text-[var(--danger-ink)]">{t.error}</p> : null}
                          <ul className="mt-2 flex flex-col gap-1 text-[var(--ink-soft)]">
                            {t.samples.map((a) => (
                              <li key={a.url} className="truncate">
                                <a href={a.url} target="_blank" rel="noreferrer" className="text-[var(--brand)] no-underline hover:underline">{a.title}</a>
                                {a.publishedAt ? ` · ${new Date(a.publishedAt).toLocaleDateString('fr-FR')}` : ' · sans date'}
                              </li>
                            ))}
                          </ul>
                        </td>
                      </tr>
                    ) : null}
                  </Fragment>
                )
              })}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  )
}

function Tile({ label, value, warn = false }: { label: string; value: number; warn?: boolean }) {
  return (
    <div className="bg-[var(--surface)] p-5">
      <p className="text-sm text-[var(--ink-soft)]">{label}</p>
      <p className={`mt-2 text-3xl font-semibold tabular-nums tracking-tight ${warn ? 'text-[#b45309]' : ''}`}>{value}</p>
    </div>
  )
}
