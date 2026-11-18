import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { apiGet, type Rumour } from '#/lib/api'

export const Route = createFileRoute('/admin/rumeurs')({ component: RumeursPage })

const STATUS: Record<Rumour['corpus']['status'], { label: string; text: string; tone: string }> = {
  aucun_article: {
    label: 'Aucun article',
    text: 'Aucun média du corpus n’en parle : rumeur possible, ou sujet non couvert.',
    tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]',
  },
  peu_documente: { label: 'Peu documenté', text: 'Un seul article trouvé : à recouper.', tone: 'bg-[var(--brand-soft)] text-[var(--brand)]' },
  documente: { label: 'Documenté', text: 'Plusieurs articles du corpus traitent ce sujet.', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
}

function RumeursPage() {
  const [days, setDays] = useState(7)
  const [items, setItems] = useState<Rumour[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    setItems(null)
    apiGet<{ items: Rumour[] }>(`/api/v1/admin/rumours?days=${days}`, { admin: true })
      .then((r) => setItems(r.items))
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [days])

  return (
    <div className="flex max-w-4xl flex-col gap-6">
      <div>
        <h1 className="text-2xl font-semibold tracking-tight">Rumeurs et questions récurrentes</h1>
        <p className="mt-1 text-[15px] leading-6 text-[var(--ink-soft)]">
          Les questions reçues sur WhatsApp, regroupées quand elles portent sur le même sujet, avec ce que le corpus en dit.
          Une question posée par beaucoup de personnes et absente de la presse est une piste pour les rédactions et les
          vérificateurs. Numéros et adresses e-mail sont masqués.
        </p>
      </div>
      <div className="flex gap-1" role="group" aria-label="Période">
        {[1, 7, 30].map((d) => (
          <button
            key={d}
            type="button"
            aria-pressed={days === d}
            onClick={() => setDays(d)}
            className={`rounded-md px-3 py-1.5 text-sm ${days === d ? 'bg-[var(--paper-deep)] font-medium' : 'text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
          >
            {d === 1 ? '24 heures' : `${d} jours`}
          </button>
        ))}
      </div>
      {error ? <p className="text-sm text-[var(--danger-ink)]">{error}</p> : null}
      {items && items.length === 0 ? <p className="text-[15px] text-[var(--ink-soft)]">Aucune question posée au moins deux fois sur la période.</p> : null}
      <ol className="flex flex-col gap-4">
        {(items ?? []).map((r, i) => {
          const st = STATUS[r.corpus.status]
          return (
            <li key={i} className="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
              <div className="flex flex-wrap items-center gap-2 text-[13px]">
                <span className="rounded bg-[var(--ink)] px-2 py-0.5 font-medium text-[var(--surface)]">{r.count} demandes</span>
                <span className={`rounded px-2 py-0.5 ${st.tone}`}>{st.label}</span>
                <span className="text-[var(--ink-soft)]">
                  dernière le {new Date(r.lastSeen).toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}
                </span>
              </div>
              <p className="mt-3 text-[16px] leading-7">« {r.question} »</p>
              <p className="mt-2 text-[13px] text-[var(--ink-soft)]">
                Mots-clés : {r.keywords.join(', ')} · {Object.entries(r.channels).map(([c, n]) => `${c} ${n}`).join(', ')}
              </p>
              <p className="mt-3 text-sm text-[var(--ink-soft)]">{st.text}</p>
              {r.corpus.items.length ? (
                <ul className="mt-2 flex flex-col gap-1.5 border-t border-[var(--line)] pt-3 text-sm">
                  {r.corpus.items.map((a) => (
                    <li key={a.id}>
                      <Link to="/articles/$id" params={{ id: String(a.id) }} className="text-[var(--brand)] no-underline hover:underline">{a.title}</Link>
                    </li>
                  ))}
                </ul>
              ) : null}
            </li>
          )
        })}
      </ol>
    </div>
  )
}
