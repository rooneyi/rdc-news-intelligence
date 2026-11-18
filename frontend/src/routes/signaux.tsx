import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { formatDateFr } from '#/features/articles/ArticleCard'
import { getBlindSpots, getSignals, rssUrl, type BlindSpots, type Signal } from '#/lib/api'

export const Route = createFileRoute('/signaux')({
  head: () => ({ meta: [{ title: 'Signaux et angles morts — RDC News Intelligence' }] }),
  component: SignauxPage,
})

const LEVEL: Record<Signal['level'], { label: string; tone: string }> = {
  fort: { label: 'Hausse forte', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
  modere: { label: 'Hausse', tone: 'bg-[var(--brand-soft)] text-[var(--brand)]' },
  nouveau: { label: 'Sujet nouveau', tone: 'bg-[var(--paper-deep)] text-[var(--ink-body)]' },
}

const COVER: Record<BlindSpots['provinces'][number]['status'], { label: string; tone: string }> = {
  silence: { label: 'Aucun article', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
  source_unique: { label: 'Une seule source', tone: 'bg-[var(--brand-soft)] text-[var(--brand)]' },
  faible: { label: 'Couverture faible', tone: 'bg-[var(--paper-deep)] text-[var(--ink-body)]' },
  couverte: { label: 'Couverte', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
}

function SignauxPage() {
  const [signals, setSignals] = useState<Awaited<ReturnType<typeof getSignals>> | null>(null)
  const [blind, setBlind] = useState<BlindSpots | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    getSignals(12).then(setSignals).catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
    getBlindSpots(30).then(setBlind).catch(() => undefined)
  }, [])

  const weak = (blind?.provinces ?? []).filter((p) => p.status !== 'couverte')

  return (
    <AppShell bare>
      <div className="border-b border-[var(--line)]">
        <ol className="mx-auto flex max-w-6xl items-center gap-2 px-5 py-4 text-[15px] text-[var(--ink-soft)]" aria-label="Fil d’Ariane">
          <li><Link to="/" className="no-underline hover:text-[var(--ink)]">RDC News Intelligence</Link></li>
          <li aria-hidden>›</li>
          <li className="text-[var(--ink)]">Signaux</li>
        </ol>
      </div>

      <div className="mx-auto grid max-w-6xl gap-10 px-5 py-10 lg:grid-cols-[230px_minmax(0,1fr)]">
        <aside className="hidden lg:block">
          <nav aria-label="Sur cette page" className="sticky top-24 rounded-lg border border-[var(--line)] bg-[var(--surface)] p-4 text-sm">
            <p className="font-semibold">Sur cette page</p>
            <ul className="mt-3 flex flex-col gap-1 text-[var(--ink-soft)]">
              <li><a href="#signaux" className="block rounded-md px-3 py-1.5 no-underline hover:bg-[var(--paper-deep)]">Signaux · {signals?.items.length ?? 0}</a></li>
              <li><a href="#angles-morts" className="block rounded-md px-3 py-1.5 no-underline hover:bg-[var(--paper-deep)]">Angles morts · {weak.length}</a></li>
              <li><a href="#methode" className="block rounded-md px-3 py-1.5 no-underline hover:bg-[var(--paper-deep)]">Méthode</a></li>
            </ul>
          </nav>
        </aside>

        <div className="min-w-0 max-w-[760px]">
          <section id="signaux" className="scroll-mt-24">
            <h1 className="text-2xl font-semibold tracking-tight">Signaux de la semaine</h1>
            <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
              Les provinces et thèmes dont la couverture augmente nettement par rapport à leurs habitudes. Un signal invite à
              regarder de plus près ; il ne prouve pas à lui seul qu’un événement a eu lieu.
            </p>
            {error ? <p className="mt-4 text-sm text-[var(--danger-ink)]">{error}</p> : null}
            {signals && signals.items.length === 0 ? (
              <p className="mt-8 rounded-lg border border-[var(--line)] p-6 text-[15px] text-[var(--ink-soft)]">Aucune hausse anormale cette semaine.</p>
            ) : null}
            <div className="mt-6 flex flex-col gap-4">
              {(signals?.items ?? []).map((s) => {
                const max = Math.max(s.count, s.expected, 1)
                return (
                  <article key={`${s.province}-${s.theme}`} className="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
                    <div className="flex flex-wrap items-center gap-2 text-[13px]">
                      <span className={`rounded px-2 py-0.5 ${LEVEL[s.level].tone}`}>{LEVEL[s.level].label}</span>
                      {s.sensitive ? <span className="rounded bg-[var(--warn-bg)] px-2 py-0.5 text-[var(--warn-ink)]">Sujet sensible</span> : null}
                      <span className="text-[var(--ink-soft)]">score {s.score.toLocaleString('fr-FR')}</span>
                    </div>
                    <h2 className="mt-3 text-lg font-semibold tracking-tight">
                      {s.provinceName}
                      {s.themeLabel ? <span className="font-normal text-[var(--ink-soft)]"> · {s.themeLabel}</span> : null}
                    </h2>
                    <dl className="mt-4 grid gap-2 text-sm" aria-label="Comparaison avec la moyenne">
                      <Bar label="Cette semaine" value={s.count} max={max} strong />
                      <Bar label="Semaine habituelle" value={s.expected} max={max} />
                    </dl>
                    <ul className="mt-4 flex flex-col gap-2 border-t border-[var(--line)] pt-4">
                      {s.articles.map((a) => (
                        <li key={a.id} className="text-sm">
                          <Link to="/articles/$id" params={{ id: String(a.id) }} className="text-[var(--brand)] no-underline hover:underline">{a.title}</Link>
                          <span className="text-[var(--ink-soft)]"> · {formatDateFr(a.publishedAt ?? a.collectedAt)}</span>
                        </li>
                      ))}
                    </ul>
                    <div className="mt-4 flex flex-wrap gap-4 text-sm">
                      <Link to="/articles" search={{ province: s.province, theme: s.theme ?? undefined, days: 7 }} className="text-[var(--brand)] no-underline hover:underline">
                        Tous les articles →
                      </Link>
                      <a href={rssUrl({ province: s.province, theme: s.theme ?? undefined })} className="text-[var(--ink-soft)] no-underline hover:text-[var(--ink)]">Flux RSS</a>
                    </div>
                  </article>
                )
              })}
            </div>
          </section>

          <section id="angles-morts" className="mt-16 scroll-mt-24 border-t border-[var(--line)] pt-10">
            <h2 className="text-xl font-semibold tracking-tight">Angles morts</h2>
            <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
              Sur les 30 derniers jours, {blind?.silent ?? '—'} province(s) n’apparaissent dans aucun article et{' '}
              {blind?.singleSource ?? '—'} ne sont couvertes que par une seule source. L’absence d’articles ne signifie pas
              l’absence d’événements : ce sont les zones où une information circule sans pouvoir être recoupée.
            </p>
            <table className="mt-6 w-full border-collapse text-sm">
              <caption className="sr-only">Couverture médiatique par province</caption>
              <thead>
                <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                  <th className="py-2 font-medium">Province</th>
                  <th className="py-2 font-medium">Région</th>
                  <th className="py-2 text-right font-medium">Articles</th>
                  <th className="py-2 text-right font-medium">Sources</th>
                  <th className="py-2 pl-4 font-medium">État</th>
                </tr>
              </thead>
              <tbody>
                {weak.map((p) => (
                  <tr key={p.code} className="border-b border-[var(--line)]">
                    <td className="py-2.5">
                      <Link to="/articles" search={{ province: p.code }} className="text-[var(--brand)] no-underline hover:underline">{p.name}</Link>
                      <span className="ml-2 text-[13px] text-[var(--ink-soft)]">{p.capital}</span>
                    </td>
                    <td className="py-2.5 text-[var(--ink-soft)]">{p.region}</td>
                    <td className="py-2.5 text-right tabular-nums">{p.articles}</td>
                    <td className="py-2.5 text-right tabular-nums">{p.sources}</td>
                    <td className="py-2.5 pl-4"><span className={`rounded px-2 py-0.5 text-[13px] ${COVER[p.status].tone}`}>{COVER[p.status].label}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
            <p className="mt-4 text-sm text-[var(--ink-soft)]">
              Pour combler un angle mort : ajoutez une radio ou un média local dans le catalogue de sources (administration).
            </p>
          </section>

          <section id="methode" className="mt-16 scroll-mt-24 border-t border-[var(--line)] pt-10">
            <h2 className="text-xl font-semibold tracking-tight">Méthode</h2>
            <p className="mt-3 text-[15px] leading-7 text-[var(--ink-soft)]">{signals?.method}</p>
          </section>
        </div>
      </div>
    </AppShell>
  )
}

function Bar({ label, value, max, strong = false }: { label: string; value: number; max: number; strong?: boolean }) {
  return (
    <div className="grid grid-cols-[150px_minmax(0,1fr)_48px] items-center gap-3">
      <dt className="text-[var(--ink-soft)]">{label}</dt>
      <dd className="h-2.5 rounded-full bg-[var(--paper-deep)]">
        <span className="block h-2.5 rounded-full" style={{ width: `${Math.max(2, (value / max) * 100)}%`, background: strong ? 'var(--brand)' : 'var(--line-strong)' }} />
      </dd>
      <dd className="text-right tabular-nums">{value.toLocaleString('fr-FR')}</dd>
    </div>
  )
}
