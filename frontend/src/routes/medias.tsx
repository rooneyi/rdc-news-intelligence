import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { getSources, type PublicSource, type Reliability } from '#/lib/api'
import { RELIABILITY } from '#/lib/trust'

export const Route = createFileRoute('/medias')({
  head: () => ({ meta: [{ title: 'Médias et crédibilité — RDC News Intelligence' }] }),
  component: MediasPage,
})

const KIND: Record<string, string> = {
  media: 'Média',
  media_eco: 'Média économique',
  factcheck: 'Vérification',
  officiel: 'Institution',
  onu: 'Nations unies',
  sante_autorite: 'Autorité sanitaire',
  international: 'Média international',
}

const ORDER: Reliability[] = ['trusted', 'reliable', 'average', 'low_trust', 'unreliable', 'unrated']

function MediasPage() {
  const [items, setItems] = useState<PublicSource[] | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [filter, setFilter] = useState<Reliability | 'all'>('all')

  useEffect(() => {
    getSources()
      .then((r) => setItems(r.items))
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  const counts = useMemo(() => {
    const out: Partial<Record<Reliability, number>> = {}
    for (const s of items ?? []) out[s.credibility.reliability] = (out[s.credibility.reliability] ?? 0) + 1
    return out
  }, [items])
  const shown = (items ?? []).filter((s) => filter === 'all' || s.credibility.reliability === filter)
  const rated = (items ?? []).filter((s) => s.credibility.reliability !== 'unrated').length

  return (
    <AppShell breadcrumb={['RDC News Intelligence', 'Médias et crédibilité']}>
      <div className="flex max-w-5xl flex-col gap-8">
        <header className="max-w-[72ch]">
          <h1 className="text-2xl font-semibold tracking-tight">Médias et crédibilité</h1>
          <p className="mt-1 text-sm leading-6 text-[var(--ink-soft)]">
            Les {items?.length ?? '…'} sources suivies, leur activité sur 30 jours et leur évaluation éditoriale
            ({rated} évaluée{rated > 1 ? 's' : ''}). Un média non évalué n’est pas suspect : il n’a simplement pas encore été examiné.
          </p>
        </header>

        <div className="flex flex-wrap gap-1.5" role="group" aria-label="Filtrer par fiabilité">
          <FilterChip active={filter === 'all'} onClick={() => setFilter('all')}>Toutes · {items?.length ?? 0}</FilterChip>
          {ORDER.filter((r) => counts[r]).map((r) => (
            <FilterChip key={r} active={filter === r} onClick={() => setFilter(r)}>
              {RELIABILITY[r].label} · {counts[r]}
            </FilterChip>
          ))}
        </div>

        {error ? <p className="text-sm text-[var(--danger-ink)]">{error}</p> : null}
        <div className="overflow-x-auto rounded-lg border border-[var(--line)]">
          <table className="w-full min-w-[760px] border-collapse text-sm">
            <caption className="sr-only">Médias suivis et évaluation</caption>
            <thead>
              <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                <th className="px-4 py-2.5 font-medium">Média</th>
                <th className="px-3 py-2.5 font-medium">Couverture</th>
                <th className="whitespace-nowrap px-3 py-2.5 text-right font-medium">30 jours</th>
                <th className="px-3 py-2.5 font-medium">Fiabilité</th>
                <th className="px-3 py-2.5 font-medium">Orientation</th>
                <th className="px-4 py-2.5 font-medium">Transparence</th>
              </tr>
            </thead>
            <tbody>
              {shown.map((s) => (
                <tr key={s.id} className="border-b border-[var(--line)] last:border-0">
                  <td className="px-4 py-3">
                    <Link to="/articles" search={{ source: s.id }} className="font-medium no-underline hover:underline">{s.name}</Link>
                    <p className="text-xs text-[var(--ink-soft)]">{KIND[s.kind] ?? s.kind}</p>
                  </td>
                  <td className="px-3 py-3 text-[var(--ink-soft)]">{s.coverage.length ? s.coverage.map((c) => c.name).join(', ') : 'Nationale'}</td>
                  <td className="px-3 py-3 text-right tabular-nums">{s.articles30d}</td>
                  <td className="px-3 py-3">
                    <span className={`whitespace-nowrap rounded px-2 py-0.5 text-xs ${RELIABILITY[s.credibility.reliability].tone}`}>{RELIABILITY[s.credibility.reliability].label}</span>
                  </td>
                  <td className="px-3 py-3 text-[var(--ink-soft)]">{s.credibility.bias === 'unrated' ? '—' : s.credibility.biasLabel}</td>
                  <td className="px-4 py-3 text-[var(--ink-soft)]">{s.credibility.transparency === 'unrated' ? '—' : s.credibility.transparencyLabel}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {!items ? <p className="px-4 py-6 text-sm text-[var(--ink-soft)]">Chargement…</p> : null}
        </div>

        <section aria-labelledby="grille" className="grid gap-6 border-t border-[var(--line)] pt-8 md:grid-cols-3">
          <h2 id="grille" className="text-lg font-semibold tracking-tight md:col-span-3">Comment les médias sont évalués</h2>
          <Criterion title="Fiabilité">
            Publication de corrections, sources nommées, séparation entre faits et opinion, informations fausses déjà relevées
            par des vérificateurs.
          </Criterion>
          <Criterion title="Orientation">
            Proximité affichée ou établie avec un parti, un gouvernement provincial, un groupe armé ou un intérêt économique ;
            équilibre des points de vue rapportés.
          </Criterion>
          <Criterion title="Transparence">
            Propriétaire et direction connus, articles signés, adresse et contact publiés, mentions des contenus sponsorisés.
          </Criterion>
          <p className="text-xs leading-5 text-[var(--ink-soft)] md:col-span-3">
            L’évaluation est faite par l’équipe éditoriale à partir de cette grille et peut être contestée par le média.
            Elle sert à pondérer l’indice de confiance des articles, jamais à exclure une source.
          </p>
        </section>
      </div>
    </AppShell>
  )
}

function FilterChip({ active, onClick, children }: { active: boolean; onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      onClick={onClick}
      className={`rounded-md border px-3 py-1 text-sm ${active ? 'border-[var(--ink)] bg-[var(--ink)] text-[var(--surface)]' : 'border-[var(--line)] text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
    >
      {children}
    </button>
  )
}

function Criterion({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <div>
      <h3 className="text-sm font-semibold">{title}</h3>
      <p className="mt-1 text-sm leading-6 text-[var(--ink-soft)]">{children}</p>
    </div>
  )
}
