import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { apiGet, getPublishedRumours, publishRumour, unpublishRumour, type PublishedRumour, type Rumour } from '#/lib/api'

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
  const [published, setPublished] = useState<PublishedRumour[]>([])
  const [feedback, setFeedback] = useState<{ yes: number; no: number; asked: number } | null>(null)
  const [editing, setEditing] = useState<number | null>(null)

  const reloadPublished = () => {
    getPublishedRumours()
      .then((r) => setPublished(r.items))
      .catch(() => {})
  }
  useEffect(reloadPublished, [])

  useEffect(() => {
    setItems(null)
    apiGet<{ items: Rumour[]; feedback?: { yes: number; no: number; asked: number } }>(`/api/v1/admin/rumours?days=${days}`, { admin: true })
      .then((r) => {
        setItems(r.items)
        setFeedback(r.feedback ?? null)
      })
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
      {feedback && feedback.yes + feedback.no > 0 ? (
        <p className="text-sm text-[var(--ink-soft)]">
          Retours des usagers sur la période : <b>{Math.round((100 * feedback.yes) / (feedback.yes + feedback.no))} % « utile »</b> ({feedback.yes} oui, {feedback.no} non, sur {feedback.asked} vérifications).
        </p>
      ) : null}
      {items && items.length === 0 ? <p className="text-[15px] text-[var(--ink-soft)]">Aucune question posée au moins deux fois sur la période.</p> : null}
      <ol className="flex flex-col gap-4">
        {(items ?? []).map((r, i) => {
          const st = STATUS[r.corpus.status]
          return (
            <li key={i} className="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
              <div className="flex flex-wrap items-center gap-2 text-[13px]">
                <span className="rounded bg-[var(--ink)] px-2 py-0.5 font-medium text-[var(--surface)]">
                  {r.people !== undefined && r.people !== r.count ? `${r.people} personnes · ${r.count} demandes` : `${r.count} demandes`}
                </span>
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
              {editing === i ? (
                <PublishForm
                  rumour={r}
                  onCancel={() => setEditing(null)}
                  onDone={() => {
                    setEditing(null)
                    reloadPublished()
                  }}
                />
              ) : (
                <button type="button" onClick={() => setEditing(i)} className="mt-4 rounded-md border border-[var(--line-strong)] px-3 py-1.5 text-sm hover:bg-[var(--paper-deep)]">
                  Publier sur la page « Rumeurs vérifiées »…
                </button>
              )}
            </li>
          )
        })}
      </ol>

      <section className="border-t border-[var(--line)] pt-6">
        <h2 className="text-lg font-semibold tracking-tight">Publiées</h2>
        <p className="mt-1 text-sm text-[var(--ink-soft)]">
          Visibles par tous sur <Link to="/rumeurs" className="underline">la page Rumeurs vérifiées</Link>.
        </p>
        {published.length === 0 ? <p className="mt-3 text-sm text-[var(--ink-soft)]">Aucune pour l’instant.</p> : null}
        <ul className="mt-3 flex flex-col gap-2">
          {published.map((p) => (
            <li key={p.id} className="flex items-start justify-between gap-4 rounded-md border border-[var(--line)] p-3 text-sm">
              <span>« {p.question} » <span className="text-[var(--ink-soft)]">· {STATUS[p.coverage].label}</span></span>
              <button
                type="button"
                className="shrink-0 text-[var(--danger-ink)] hover:underline"
                onClick={() => {
                  if (!window.confirm('Retirer cette rumeur de la page publique ?')) return
                  void unpublishRumour(p.id).then(reloadPublished)
                }}
              >
                Retirer
              </button>
            </li>
          ))}
        </ul>
      </section>
    </div>
  )
}

function PublishForm({ rumour, onCancel, onDone }: { rumour: Rumour; onCancel: () => void; onDone: () => void }) {
  const [question, setQuestion] = useState(rumour.question)
  const [note, setNote] = useState(STATUS[rumour.corpus.status].text)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const submit = async () => {
    setBusy(true)
    setError(null)
    try {
      await publishRumour({
        question,
        note,
        coverage: rumour.corpus.status,
        articleIds: rumour.corpus.items.slice(0, 5).map((a) => a.id),
        askedBy: rumour.people ?? rumour.count,
      })
      onDone()
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Erreur')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className="mt-4 flex flex-col gap-3 rounded-md border border-[var(--line-strong)] bg-[var(--paper)] p-4">
      <p className="text-[13px] text-[var(--ink-soft)]">
        Reformulez la question telle qu’elle apparaîtra publiquement : sans nom de particulier ni détail permettant d’identifier
        la personne qui l’a posée.
      </p>
      <label className="flex flex-col gap-1 text-sm">
        Question publiée
        <textarea value={question} onChange={(e) => setQuestion(e.target.value)} rows={2} maxLength={280} className="rounded-md border border-[var(--line-strong)] bg-[var(--surface)] p-2" />
      </label>
      <label className="flex flex-col gap-1 text-sm">
        Ce que dit la presse suivie
        <textarea value={note} onChange={(e) => setNote(e.target.value)} rows={3} maxLength={1000} className="rounded-md border border-[var(--line-strong)] bg-[var(--surface)] p-2" />
      </label>
      <p className="text-[13px] text-[var(--ink-soft)]">
        Couverture : {STATUS[rumour.corpus.status].label} · {Math.min(5, rumour.corpus.items.length)} article(s) joint(s)
      </p>
      {error ? <p className="text-sm text-[var(--danger-ink)]">{error}</p> : null}
      <div className="flex gap-2">
        <button type="button" disabled={busy || question.trim().length < 10} onClick={() => void submit()} className="rounded-md bg-[var(--brand)] px-3 py-1.5 text-sm font-medium text-[var(--on-brand)] disabled:opacity-50">
          {busy ? 'Publication…' : 'Publier'}
        </button>
        <button type="button" onClick={onCancel} className="rounded-md px-3 py-1.5 text-sm text-[var(--ink-soft)] hover:text-[var(--ink)]">
          Annuler
        </button>
      </div>
    </div>
  )
}
