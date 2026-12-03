import { createFileRoute } from '@tanstack/react-router'
import { useEffect, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { getPublishedRumours, type PublishedRumour, type RumourCoverage } from '#/lib/api'

export const Route = createFileRoute('/rumeurs')({
  head: () => ({ meta: [{ title: 'Rumeurs vérifiées — RDC News Intelligence' }] }),
  component: RumeursPublicPage,
})

const COVERAGE: Record<RumourCoverage, { label: string; tone: string }> = {
  aucun_article: { label: 'Aucun média suivi n’en parle', tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]' },
  peu_documente: { label: 'Un seul article : à recouper', tone: 'bg-[var(--brand-soft)] text-[var(--brand)]' },
  documente: { label: 'Rapporté par plusieurs articles', tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]' },
}

function RumeursPublicPage() {
  const [items, setItems] = useState<PublishedRumour[] | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    getPublishedRumours()
      .then((r) => setItems(r.items))
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  return (
    <AppShell breadcrumb={['RDC News Intelligence', 'Rumeurs vérifiées']}>
      <div className="max-w-[760px]">
        <h1 className="text-2xl font-semibold tracking-tight">Rumeurs vérifiées</h1>
        <p className="mt-2 text-[15px] leading-6 text-[var(--ink-soft)]">
          Les messages que beaucoup de personnes nous ont demandé de vérifier sur WhatsApp et Telegram, et ce qu’en dit la presse
          suivie. Nous indiquons si le fait est rapporté, pas s’il est vrai : un sujet absent des médias n’est pas forcément faux.
        </p>
        {error ? <p className="mt-4 text-sm text-[var(--danger-ink)]">{error}</p> : null}
        {items && items.length === 0 ? (
          <p className="mt-8 rounded-lg border border-[var(--line)] p-6 text-[15px] text-[var(--ink-soft)]">Aucune rumeur publiée pour l’instant.</p>
        ) : null}
        <ol className="mt-6 flex flex-col gap-4">
          {(items ?? []).map((r) => (
            <li key={r.id} className="rounded-lg border border-[var(--line)] bg-[var(--surface)] p-5">
              <div className="flex flex-wrap items-center gap-2 text-[13px]">
                <span className={`rounded px-2 py-0.5 ${COVERAGE[r.coverage].tone}`}>{COVERAGE[r.coverage].label}</span>
                <span className="text-[var(--ink-soft)]">
                  demandé par {r.askedBy} personne{r.askedBy > 1 ? 's' : ''} · publié le{' '}
                  {new Date(r.publishedAt).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })}
                </span>
              </div>
              <p className="mt-3 text-[16px] leading-7">« {r.question} »</p>
              {r.note ? <p className="mt-2 text-[15px] leading-7 text-[var(--ink-body)]">{r.note}</p> : null}
              {r.articles.length ? (
                <ul className="mt-3 flex flex-col gap-1.5 border-t border-[var(--line)] pt-3 text-sm">
                  {r.articles.map((a) => (
                    <li key={a.id}>
                      <a href={`/articles/${a.id}`} className="text-[var(--brand)] no-underline hover:underline">{a.title}</a>
                    </li>
                  ))}
                </ul>
              ) : null}
            </li>
          ))}
        </ol>
        <p className="mt-8 text-sm text-[var(--ink-soft)]">
          Vous avez reçu un message douteux ? Transférez-le au bot WhatsApp ou Telegram : il vous dit ce que la presse en dit.
        </p>
      </div>
    </AppShell>
  )
}
