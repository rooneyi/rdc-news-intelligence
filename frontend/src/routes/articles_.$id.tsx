import { createFileRoute, Link } from '@tanstack/react-router'
import { useEffect, useMemo, useState } from 'react'
import { AppShell } from '#/components/AppShell'
import { CONFIDENCE, RELIABILITY, TONE } from '#/lib/trust'
import { formatDateFr, SaveButton } from '#/features/articles/ArticleCard'
import { getArticle, getMeta, type ArticleDetail, type Meta } from '#/lib/api'
import { recordView } from '#/lib/library'

export const Route = createFileRoute('/articles_/$id')({
  head: () => ({ meta: [{ title: 'Article — RDC News Intelligence' }] }),
  component: ArticlePage,
})

const KIND_LABEL: Record<string, string> = {
  media: 'Presse',
  media_eco: 'Presse économique',
  factcheck: 'Vérification',
  officiel: 'Source officielle',
  onu: 'Nations unies',
  sante_autorite: 'Autorité sanitaire',
  international: 'Presse internationale',
}

const SENSITIVE_NOTICE: Record<string, string> = {
  sante:
    'Sujet de santé : cet article ne remplace pas un avis médical. Vérifiez sa date et suivez les communiqués du ministère de la Santé, de l’INSP ou de l’OMS.',
  securite:
    'Sujet de sécurité : la situation peut évoluer d’heure en heure et les versions des parties divergent souvent. Recoupez avec d’autres sources datées.',
  humanitaire: 'Sujet humanitaire : les bilans évoluent ; vérifiez la date et la source de chaque chiffre.',
}

const CORROBORATION: Record<string, { label: string; text: string; tone: string }> = {
  large: {
    label: 'Largement recoupé',
    text: 'Plusieurs médias indépendants rapportent ce fait.',
    tone: 'bg-[var(--ok-bg)] text-[var(--ok-ink)]',
  },
  partiel: {
    label: 'Partiellement recoupé',
    text: 'Deux sources rapportent ce fait. Restez attentif aux mises à jour.',
    tone: 'bg-[var(--brand-soft)] text-[var(--brand)]',
  },
  unique: {
    label: 'Source unique',
    text: 'Aucun autre média du corpus ne rapporte encore ce fait. Ce n’est pas un signe qu’il est faux, mais il n’est pas recoupé.',
    tone: 'bg-[var(--warn-bg)] text-[var(--warn-ink)]',
  },
}

function ArticlePage() {
  const { id } = Route.useParams()
  const [data, setData] = useState<ArticleDetail | null>(null)
  const [meta, setMeta] = useState<Meta | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [toast, setToast] = useState<string | null>(null)
  const [alertOpen, setAlertOpen] = useState(false)

  useEffect(() => {
    getMeta().then(setMeta).catch(() => undefined)
  }, [])
  useEffect(() => {
    setData(null)
    setError(null)
    getArticle(Number(id))
      .then((d) => {
        setData(d)
        recordView(d.article)
        document.title = `${d.article.title} — RDC News Intelligence`
      })
      .catch((e) => setError(e instanceof Error ? e.message : 'Article introuvable'))
  }, [id])
  useEffect(() => {
    if (!toast) return
    const t = setTimeout(() => setToast(null), 2500)
    return () => clearTimeout(t)
  }, [toast])

  const provinceNames = useMemo(() => Object.fromEntries((meta?.provinces ?? []).map((p) => [p.code, p.name])), [meta])
  const themeLabels = useMemo(() => Object.fromEntries((meta?.themes ?? []).map((t) => [t.code, t.label])), [meta])
  const sourceNames = useMemo(() => Object.fromEntries((meta?.sources ?? []).map((s) => [s.id, s.name])), [meta])

  if (error) {
    return (
      <AppShell>
        <p className="text-[15px] text-[var(--ink-soft)]">{error}</p>
        <Link to="/articles" className="mt-4 inline-block text-[var(--brand)]">← Retour aux articles</Link>
      </AppShell>
    )
  }

  const a = data?.article
  const date = a ? a.publishedAt ?? a.collectedAt : null
  const sourceName = a?.source?.name ?? (a?.sourceId ? sourceNames[a.sourceId] : undefined) ?? a?.sourceId ?? 'Source'
  const shareUrl = typeof window !== 'undefined' ? window.location.href : ''
  const sensitive = a ? a.themes.filter((t) => SENSITIVE_NOTICE[t]) : []
  const corro = data ? CORROBORATION[data.corroboration.level] : null
  const conf = data?.confidence ? CONFIDENCE[data.confidence.level] : null
  const followCmd = a
    ? `SUIVRE ${[a.provinces[0] ? provinceNames[a.provinces[0]] : '', a.themes[0] ? (themeLabels[a.themes[0]] ?? '').split(' ')[0].toLowerCase() : ''].filter(Boolean).join(' ')}`.trim()
    : ''

  async function copy(text: string, done: string) {
    try {
      await navigator.clipboard.writeText(text)
      setToast(done)
    } catch {
      setToast('Copie impossible dans ce navigateur')
    }
  }

  function cite() {
    if (!a) return
    const today = new Date().toLocaleDateString('fr-FR')
    void copy(`« ${a.title} », ${sourceName}, ${formatDateFr(date)}. ${a.url ?? shareUrl} (consulté le ${today}).`, 'Référence copiée')
  }

  async function share() {
    if (!a) return
    if (navigator.share) {
      try {
        await navigator.share({ title: a.title, url: shareUrl })
        return
      } catch {
        /* annulé : on copie le lien */
      }
    }
    void copy(shareUrl, 'Lien copié')
  }

  const toc = [
    { href: '#apercu', label: 'Aperçu' },
    ...(data?.storySummary ? [{ href: '#medias-disent', label: 'Ce que disent les médias' }] : []),
    { href: '#recoupement', label: `Confiance${data ? ` · ${data.confidence?.count ?? data.corroboration.count}` : ''}` },
    { href: '#fil', label: `Fil de l’histoire${data ? ` · ${data.story.length + 1}` : ''}` },
    { href: '#theme', label: `Même thème${data ? ` · ${data.related.length}` : ''}` },
  ]

  const headerActions = a ? (
            <div className="relative flex shrink-0 items-center gap-2">
              <span className="rounded-md border border-[var(--line)]"><SaveButton article={a} /></span>
              <IconButton label="Créer une alerte" onClick={() => setAlertOpen((v) => !v)} d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2Zm4 4a2 2 0 0 0 4 0M19 3v4m2-2h-4" />
              <IconButton label="Citer" onClick={cite} d="M7 7h4v6c0 2-1 3-3 4M14 7h4v6c0 2-1 3-3 4" />
              <IconButton label="Partager" onClick={() => void share()} d="M18 8a3 3 0 1 0-2.8-4M6 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm12 6a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM8.6 13.5l6.8 4M15.4 6.5l-6.8 4" />
              {a.url ? (
                <a href={a.url} target="_blank" rel="noreferrer" className="hidden h-[34px] items-center rounded-md bg-[var(--brand)] px-3 text-sm font-medium text-[var(--on-brand)] no-underline hover:bg-[var(--brand-hover)] sm:flex">
                  Lire sur {sourceName}
                </a>
              ) : null}
              {alertOpen ? (
                <div role="dialog" aria-label="Créer une alerte" className="absolute right-0 top-11 z-20 w-80 rounded-lg border border-[var(--line)] bg-[var(--surface)] p-4 text-sm shadow-lg">
                  <p className="font-semibold">Être prévenu des suites</p>
                  <p className="mt-1 text-[var(--ink-soft)]">Sur WhatsApp, envoyez simplement :</p>
                  <code className="mt-2 block rounded bg-[var(--paper-deep)] px-2 py-1.5 font-mono text-[13px]">{followCmd || 'SUIVRE Goma sécurité'}</code>
                  <div className="mt-3 flex gap-2">
                    <button type="button" onClick={() => void copy(followCmd, 'Commande copiée')} className="rounded-md border border-[var(--line)] px-3 py-1.5">Copier</button>
                    <Link to="/veille" className="rounded-md px-3 py-1.5 text-[var(--brand)] no-underline">Espace veille →</Link>
                  </div>
                </div>
              ) : null}
            </div>
          ) : null

  return (
    <AppShell
      breadcrumb={[
        { label: 'Articles', to: '/articles' },
        a?.provinces[0] ? { label: provinceNames[a.provinces[0]] ?? 'Article', to: '/articles', search: { province: a.provinces[0] } } : 'Article',
        ...(a?.provinces[0] ? ['Article'] : []),
      ]}
      actions={headerActions}
    >

      <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_240px]">
        <aside className="hidden lg:order-2 lg:block">
          <nav aria-label="Autour de l’article" className="sticky top-24 rounded-lg border border-[var(--line)] bg-[var(--surface)] p-4">
            <p className="flex items-center gap-2 text-sm font-semibold">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden><path d="m6 9 6 6 6-6" /></svg>
              Autour de l’article
            </p>
            <ul className="mt-3 flex flex-col gap-1 text-sm text-[var(--ink-soft)]">
              {toc.map((t) => (
                <li key={t.href}>
                  <a href={t.href} className="block rounded-md px-3 py-1.5 no-underline hover:bg-[var(--paper-deep)] hover:text-[var(--ink)]">{t.label}</a>
                </li>
              ))}
            </ul>
          </nav>
        </aside>

        <article className="min-w-0 max-w-[680px]">
          {!a ? (
            <p className="text-[15px] text-[var(--ink-soft)]">Chargement…</p>
          ) : (
            <>
              <div className="flex flex-wrap items-center gap-2 text-[13px]">
                <span className="rounded bg-[var(--paper-deep)] px-2 py-0.5 text-[var(--ink-body)]">{KIND_LABEL[a.source?.kind ?? ''] ?? 'Article'}</span>
                {conf ? <span className={`rounded px-2 py-0.5 ${conf.tone}`}>{conf.short}</span> : corro ? <span className={`rounded px-2 py-0.5 ${corro.tone}`}>{corro.label}</span> : null}
                {a.sensitivity === 'high' ? <span className="rounded bg-[var(--warn-bg)] px-2 py-0.5 text-[var(--warn-ink)]">Sujet sensible</span> : null}
                <time dateTime={date ?? undefined} className="text-[var(--ink-soft)]">{formatDateFr(date)}</time>
              </div>
              <h1 className="mt-4 text-[22px] font-semibold leading-9 tracking-tight">{a.title}</h1>
              <p className="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-[13px] text-[var(--ink-soft)]">
                <span>{sourceName}</span>
                {a.tone ? (
                  <span className="flex items-center gap-1.5" title="Ton du texte, calculé par lexique : il ne dit rien de la véracité">
                    <span aria-hidden className={`inline-block h-1.5 w-1.5 rounded-full ${TONE[a.tone].dot}`} />
                    {TONE[a.tone].label}
                  </span>
                ) : null}
                {a.provinces.map((p) => (
                  <Link key={p} to="/articles" search={{ province: p }} className="no-underline hover:text-[var(--ink)] hover:underline">{provinceNames[p] ?? p}</Link>
                ))}
                {a.themes.map((t) => (
                  <Link key={t} to="/articles" search={{ theme: t }} className="no-underline hover:text-[var(--ink)] hover:underline">{themeLabels[t] ?? t}</Link>
                ))}
              </p>

              {sensitive.length ? (
                <div role="note" className="mt-6 rounded-lg border border-[var(--line)] bg-[var(--warn-bg)] px-4 py-3 text-sm leading-6 text-[var(--warn-ink)]">
                  {SENSITIVE_NOTICE[sensitive[0]]}
                </div>
              ) : null}

              <section id="apercu" className="scroll-mt-24 pt-10">
                <h2 className="text-xl font-semibold tracking-tight">Aperçu</h2>
                <div className="mt-4 flex items-start gap-3 rounded-lg border border-[var(--line)] px-4 py-3 text-sm">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" className="mt-0.5 shrink-0" aria-hidden><path d="M4 4h12v16H6a2 2 0 0 1-2-2zM16 8h4v10a2 2 0 0 1-2 2M8 8h4M8 12h4M8 16h4" /></svg>
                  <span>
                    <span className="font-medium">Référence de la source</span>
                    <br />
                    <span className="text-[var(--ink-soft)]">
                      {sourceName}, {formatDateFr(date)}
                      {a.source?.authority ? ' · source d’autorité' : ''}
                      {a.source?.credibility && a.source.credibility.reliability !== 'unrated'
                        ? ` · fiabilité : ${a.source.credibility.reliabilityLabel.toLowerCase()}`
                        : ''}
                    </span>
                  </span>
                </div>
                <div className="mt-5 whitespace-pre-line text-[16px] leading-8 text-[var(--ink-body)]">{a.preview || a.excerpt}</div>

                {a.url ? (
                  <div className="mt-8 rounded-xl border border-[var(--line)] bg-[var(--paper)] p-6">
                    <h3 className="text-lg font-semibold tracking-tight">Lire l’article complet.</h3>
                    <p className="mt-1 text-sm leading-6 text-[var(--ink-soft)]">
                      Nous affichons un aperçu ; le texte intégral appartient à {sourceName}. Lisez-le sur son site pour
                      soutenir le média et voir d’éventuelles mises à jour.
                    </p>
                    <a href={a.url} target="_blank" rel="noreferrer" className="mt-4 inline-flex rounded-md bg-[var(--brand)] px-4 py-2.5 text-sm font-medium text-[var(--on-brand)] no-underline hover:bg-[var(--brand-hover)]">
                      Lire sur {sourceName} ↗
                    </a>
                  </div>
                ) : null}
              </section>

              {data?.storySummary ? (
                <section id="medias-disent" className="scroll-mt-24 border-t border-[var(--line)] pt-10 mt-12">
                  <h2 className="text-xl font-semibold tracking-tight">Ce que disent les médias</h2>
                  <p className="mt-3 whitespace-pre-line text-[15px] leading-7">{data.storySummary.text}</p>
                  <p className="mt-3 text-xs leading-5 text-[var(--ink-soft)]">
                    Synthèse rédigée par l’IA à partir des articles de {data.storySummary.sources} médias listés ci-dessous, le{' '}
                    {new Date(data.storySummary.createdAt).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })}. Elle
                    résume ce qui est rapporté ; elle ne dit pas si c’est vrai. Vérifiez toujours dans les articles.
                  </p>
                </section>
              ) : null}

              {data && data.confidence && conf ? (
                <section id="recoupement" className="scroll-mt-24 border-t border-[var(--line)] pt-10 mt-12">
                  <h2 className="text-xl font-semibold tracking-tight">Indice de confiance</h2>
                  <p className="mt-3 text-[15px] leading-7 text-[var(--ink-soft)]">
                    <span className={`mr-2 rounded px-2 py-0.5 text-[13px] ${conf.tone}`}>{data.confidence.label}</span>
                    {data.confidence.summary}
                  </p>
                  <table className="mt-5 w-full border-collapse text-sm">
                    <caption className="sr-only">Médias qui rapportent ce fait</caption>
                    <thead>
                      <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
                        <th className="py-2 font-medium">Média</th>
                        <th className="py-2 font-medium">Fiabilité évaluée</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.confidence.sources.map((s) => (
                        <tr key={s.id} className="border-b border-[var(--line)]">
                          <td className="py-2.5">
                            <Link to="/articles" search={{ source: s.id }} className="no-underline hover:underline">{s.name}</Link>
                            {s.authority ? <span className="ml-2 text-xs text-[var(--ink-soft)]">institution</span> : null}
                          </td>
                          <td className="py-2.5">
                            <span className={`whitespace-nowrap rounded px-2 py-0.5 text-xs ${RELIABILITY[s.reliability].tone}`}>{RELIABILITY[s.reliability].label}</span>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <p className="mt-3 text-xs leading-5 text-[var(--ink-soft)]">
                    Calcul : médias distincts ayant publié un article au titre proche dans les 10 jours, croisés avec
                    l’évaluation de chaque média. L’indice décrit la couverture, pas la vérité du fait.{' '}
                    <Link to="/medias" className="underline">Comment les médias sont évalués</Link>
                  </p>
                </section>
              ) : null}

              {data ? (
                <section id="fil" className="scroll-mt-24 border-t border-[var(--line)] pt-10 mt-12">
                  <h2 className="text-xl font-semibold tracking-tight">Fil de l’histoire</h2>
                  <p className="mt-2 text-sm text-[var(--ink-soft)]">Les articles qui racontent la même histoire, du plus ancien au plus récent.</p>
                  <ol className="mt-6 border-l border-[var(--line-strong)] pl-6">
                    {[...data.story, { ...a, score: 1 }]
                      .sort((x, y) => new Date(x.publishedAt ?? x.collectedAt).getTime() - new Date(y.publishedAt ?? y.collectedAt).getTime())
                      .map((s) => {
                        const current = s.id === a.id
                        return (
                          <li key={s.id} className="relative pb-6 last:pb-0">
                            <span
                              aria-hidden
                              className={`absolute -left-[31px] top-1.5 h-3 w-3 rounded-full border-2 ${current ? 'border-[var(--brand)] bg-[var(--brand)]' : 'border-[var(--line-strong)] bg-[var(--surface)]'}`}
                            />
                            <p className="text-[13px] text-[var(--ink-soft)]">
                              {formatDateFr(s.publishedAt ?? s.collectedAt)} · {s.sourceId ? sourceNames[s.sourceId] ?? s.sourceId : 'Source'}
                            </p>
                            {current ? (
                              <p className="mt-1 text-[15px] font-medium">{s.title} <span className="text-xs font-normal text-[var(--brand)]">(vous lisez cet article)</span></p>
                            ) : (
                              <Link to="/articles/$id" params={{ id: String(s.id) }} className="mt-1 block text-[15px] text-[var(--brand)] no-underline hover:underline">{s.title}</Link>
                            )}
                          </li>
                        )
                      })}
                  </ol>
                  {data.story.length === 0 ? <p className="mt-4 text-sm text-[var(--ink-soft)]">Aucun autre article sur cette histoire pour l’instant.</p> : null}
                </section>
              ) : null}

              {data ? (
                <section id="theme" className="scroll-mt-24 border-t border-[var(--line)] pt-10 mt-12">
                  <h2 className="text-xl font-semibold tracking-tight">Sur le même thème</h2>
                  {data.related.length === 0 ? <p className="mt-3 text-sm text-[var(--ink-soft)]">Rien de proche sur la période.</p> : null}
                  <div className="mt-2">
                    {data.related.map((r) => (
                      <div key={r.id} className="border-b border-[var(--line)] py-5 last:border-b-0">
                        <Link to="/articles/$id" params={{ id: String(r.id) }} className="text-[15px] text-[var(--brand)] no-underline hover:underline">{r.title}</Link>
                        <p className="mt-1 line-clamp-3 text-sm leading-6 text-[var(--ink-body)]">{r.excerpt}</p>
                      </div>
                    ))}
                  </div>
                </section>
              ) : null}
            </>
          )}
        </article>
      </div>

      {toast ? (
        <div role="status" className="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-md bg-[var(--ink)] px-4 py-2 text-sm text-[var(--surface)] shadow-lg">{toast}</div>
      ) : null}
    </AppShell>
  )
}

function IconButton({ label, onClick, d }: { label: string; onClick: () => void; d: string }) {
  return (
    <button type="button" onClick={onClick} aria-label={label} title={label} className="rounded-md border border-[var(--line)] p-2 hover:bg-[var(--paper-deep)]">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden>
        <path d={d} />
      </svg>
    </button>
  )
}
