import { createFileRoute } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { getNote, getNotesIndex, type VeilleNote } from '#/lib/api'

type Search = { p?: string }

export const Route = createFileRoute('/notes')({
  head: () => ({ meta: [{ title: 'Notes du jour — RDC News Intelligence' }] }),
  validateSearch: (s: Record<string, unknown>): Search => (typeof s.p === 'string' && /^[A-Za-z]{2,3}$/.test(s.p) ? { p: s.p.toUpperCase() } : {}),
  component: NotesPage,
})

function NotesPage() {
  const { p } = Route.useSearch()
  const navigate = Route.useNavigate()
  const scope = p ?? 'RDC'
  const [index, setIndex] = useState<Array<{ scope: string; name: string; createdAt: string }> | null>(null)
  const [note, setNote] = useState<VeilleNote | null | undefined>(undefined)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    getNotesIndex()
      .then((r) => setIndex(r.items))
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  useEffect(() => {
    setNote(undefined)
    getNote(scope)
      .then((r) => setNote(r.note))
      .catch(() => setNote(null))
  }, [scope])

  const scopes = [...(index ?? [])].sort((a, b) => (a.scope === 'RDC' ? -1 : b.scope === 'RDC' ? 1 : a.name.localeCompare(b.name, 'fr')))

  return (
    <AppShell breadcrumb={['RDC News Intelligence', 'Notes du jour']}>
      <div className="max-w-[760px]">
        <h1 className="text-2xl font-semibold tracking-tight">Notes du jour</h1>
        <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
          Chaque jour, une note courte par province : l’essentiel des trois derniers jours et ce qu’il faut surveiller, rédigée
          par l’IA à partir des articles de la presse suivie. Pour la recevoir chaque matin sur WhatsApp ou Telegram, envoyez
          au bot <strong>NOTE</strong> suivi du nom de la province (par exemple « NOTE Nord-Kivu »).
        </p>

        <div className="mt-6 flex flex-wrap gap-1.5" role="group" aria-label="Province">
          {scopes.map((s) => (
            <button
              key={s.scope}
              type="button"
              aria-pressed={scope === s.scope}
              onClick={() => void navigate({ search: s.scope === 'RDC' ? {} : { p: s.scope } })}
              className={`rounded-md border px-3 py-1.5 text-sm ${scope === s.scope ? 'border-[var(--ink)] bg-[var(--paper-deep)] font-medium' : 'border-[var(--line)] text-[var(--ink-soft)] hover:text-[var(--ink)]'}`}
            >
              {s.scope === 'RDC' ? 'National' : s.name}
            </button>
          ))}
        </div>
        {error ? <p className="mt-4 text-sm text-[var(--danger-ink)]">{error}</p> : null}
        {index && index.length === 0 ? (
          <p className="mt-8 rounded-lg border border-[var(--line)] p-6 text-[15px] text-[var(--ink-soft)]">
            Les premières notes sont en cours de rédaction. Revenez dans quelques heures.
          </p>
        ) : null}

        {note === undefined ? <p className="mt-8 text-sm text-[var(--ink-soft)]">Chargement…</p> : null}
        {note === null && index && index.length > 0 ? (
          <p className="mt-8 text-[15px] text-[var(--ink-soft)]">Pas encore de note pour cette province : trop peu d’articles ces trois derniers jours.</p>
        ) : null}
        {note ? (
          <article className="mt-8 rounded-lg border border-[var(--line)] bg-[var(--surface)] p-6">
            <h2 className="text-lg font-semibold tracking-tight">{note.name}</h2>
            <p className="mt-1 text-[13px] text-[var(--ink-soft)]">
              {new Date(note.createdAt).toLocaleString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })} · {note.days} derniers jours
            </p>
            <p className="mt-4 whitespace-pre-line text-[15px] leading-7">{note.text}</p>
            {note.articles.length ? (
              <>
                <h3 className="mt-6 text-sm font-semibold">Articles utilisés</h3>
                <ul className="mt-2 flex flex-col gap-1.5 text-sm">
                  {note.articles.map((a) => (
                    <li key={a.id}>
                      <a href={`/articles/${a.id}`} className="text-[var(--brand)] no-underline hover:underline">{a.title}</a>
                    </li>
                  ))}
                </ul>
              </>
            ) : null}
            <p className="mt-6 border-t border-[var(--line)] pt-3 text-xs leading-5 text-[var(--ink-soft)]">
              Note rédigée automatiquement par l’IA : elle résume ce que les médias rapportent, sans juger si c’est vrai. Elle
              peut se tromper ; ouvrez les articles pour vérifier.
            </p>
          </article>
        ) : null}
      </div>
    </AppShell>
  )
}
