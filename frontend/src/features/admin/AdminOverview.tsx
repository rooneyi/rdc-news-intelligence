import { Link } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { BarChart } from '#/components/data/BarChart'
import { MetricCard } from '#/components/data/MetricCard'
import { apiGet } from '#/lib/api'
import { TONE } from '#/lib/trust'

type Activity = {
  days: number
  publications: Array<{ date: string; count: number }>
  sources: Array<{ id: string | null; name: string; count: number }>
  tones: { negative: number; neutral: number; positive: number }
  totals: {
    articles: number
    articlesPeriod: number
    sources: number
    activeSources: number
    ratedSources: number
    provincesCovered: number
    enrichedShare: number
  }
}

const PERIODS = [7, 30, 90]
const Dot = ({ ok }: { ok: boolean }) => (
  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden>
    {ok ? <path d="M20 6 9 17l-5-5" /> : <path d="M12 8v5m0 3h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />}
  </svg>
)

/** Tableau de bord d’administration, sur le modèle de Basango : indicateurs, activité, sources. */
export function AdminOverview() {
  const [days, setDays] = useState(30)
  const [data, setData] = useState<Activity | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    setError(null)
    apiGet<Activity>(`/api/v1/admin/activity?days=${days}`, { admin: true })
      .then(setData)
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [days])

  const fmt = (iso: string) => new Date(`${iso}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' })
  const toneTotal = data ? data.tones.negative + data.tones.neutral + data.tones.positive : 0
  const maxSource = Math.max(1, ...(data?.sources ?? []).map((s) => s.count))

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="flex max-w-[72ch] flex-col gap-1">
          <h1 className="text-2xl font-semibold tracking-tight">Tableau de bord</h1>
          <p className="text-sm text-[var(--ink-soft)]">Activité de collecte, couverture des provinces et qualité de l’enrichissement.</p>
        </div>
        <div className="flex rounded-md border border-[var(--line)] p-0.5" role="group" aria-label="Période">
          {PERIODS.map((d) => (
            <button
              key={d}
              type="button"
              aria-pressed={days === d}
              onClick={() => setDays(d)}
              className={`rounded px-3 py-1 text-sm ${days === d ? 'bg-[var(--muted)] font-medium' : 'text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
            >
              {d} jours
            </button>
          ))}
        </div>
      </div>

      {error ? <p className="text-sm text-[var(--danger-ink)]">{error}</p> : null}

      {data ? (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <MetricCard label="Articles collectés" value={data.totals.articlesPeriod} detail={`${data.totals.articles.toLocaleString('fr-FR')} au total`} />
            <MetricCard
              label="Sources actives"
              value={data.totals.activeSources}
              suffix={` / ${data.totals.sources}`}
              tone={data.totals.activeSources >= data.totals.sources / 2 ? 'healthy' : 'warning'}
              icon={<Dot ok={data.totals.activeSources >= data.totals.sources / 2} />}
              detail="ont publié sur la période"
            />
            <MetricCard
              label="Provinces couvertes"
              value={data.totals.provincesCovered}
              suffix=" / 26"
              tone={data.totals.provincesCovered >= 13 ? 'healthy' : 'warning'}
              icon={<Dot ok={data.totals.provincesCovered >= 13} />}
              detail="au moins un article cette semaine"
            />
            <MetricCard
              label="Articles enrichis"
              value={Math.round(data.totals.enrichedShare * 100)}
              suffix=" %"
              tone={data.totals.enrichedShare >= 0.9 ? 'healthy' : 'warning'}
              icon={<Dot ok={data.totals.enrichedShare >= 0.9} />}
              detail={data.totals.enrichedShare >= 0.9 ? 'langue, provinces, thèmes, ton' : 'lancer make enrich'}
            />
          </div>

          <div className="grid gap-4 lg:grid-cols-3">
            <section className="rounded-xl border border-[var(--line)] p-4 lg:col-span-2" aria-labelledby="pub-title">
              <h2 id="pub-title" className="text-sm font-medium">Publications par jour</h2>
              <p className="mb-6 text-xs text-[var(--ink-soft)]">Date de publication déclarée par la source, à défaut date de collecte.</p>
              <BarChart
                caption={`Articles publiés par jour sur ${data.days} jours`}
                data={data.publications.map((p) => ({ label: fmt(p.date), value: p.count, hint: new Date(`${p.date}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' }) }))}
              />
            </section>

            <section className="rounded-xl border border-[var(--line)] p-4" aria-labelledby="src-title">
              <h2 id="src-title" className="text-sm font-medium">Répartition par source</h2>
              <p className="mb-4 text-xs text-[var(--ink-soft)]">{data.days} derniers jours</p>
              <ul className="flex flex-col gap-3 text-sm">
                {data.sources.map((s) => (
                  <li key={s.name}>
                    <div className="flex justify-between gap-2">
                      {s.id ? <Link to="/articles" search={{ source: s.id }} className="truncate no-underline hover:underline">{s.name}</Link> : <span className="truncate text-[var(--ink-soft)]">{s.name}</span>}
                      <span className="tabular-nums text-[var(--ink-soft)]">{s.count}</span>
                    </div>
                    <div className="mt-1 h-1.5 rounded-full bg-[var(--muted)]" aria-hidden>
                      <div className="h-full rounded-full bg-[var(--primary)]" style={{ width: `${(s.count / maxSource) * 100}%` }} />
                    </div>
                  </li>
                ))}
                {data.sources.length === 0 ? <li className="text-[var(--ink-soft)]">Aucun article sur la période.</li> : null}
              </ul>
            </section>
          </div>

          <section className="rounded-xl border border-[var(--line)] p-4" aria-labelledby="tone-title">
            <h2 id="tone-title" className="text-sm font-medium">Ton des articles</h2>
            <p className="mb-4 text-xs text-[var(--ink-soft)]">
              Calculé par lexique (français, kiswahili, lingala). Un ton négatif reflète le sujet traité, pas la qualité de l’article.
            </p>
            {toneTotal > 0 ? (
              <dl className="grid gap-4 sm:grid-cols-3">
                {(['negative', 'neutral', 'positive'] as const).map((t) => (
                  <div key={t}>
                    <dt className="flex items-center gap-2 text-sm text-[var(--ink-soft)]">
                      <span aria-hidden className={`h-2 w-2 rounded-full ${TONE[t].dot}`} />
                      {TONE[t].label}
                    </dt>
                    <dd className="mt-1 text-2xl font-semibold tabular-nums">
                      {Math.round((data.tones[t] / toneTotal) * 100)} %
                      <span className="ml-2 text-sm font-normal text-[var(--ink-soft)]">{data.tones[t]} articles</span>
                    </dd>
                  </div>
                ))}
              </dl>
            ) : (
              <p className="text-sm text-[var(--ink-soft)]">Aucun article enrichi sur la période.</p>
            )}
          </section>
        </>
      ) : !error ? (
        <p className="text-sm text-[var(--ink-soft)]">Chargement…</p>
      ) : null}
    </div>
  )
}
