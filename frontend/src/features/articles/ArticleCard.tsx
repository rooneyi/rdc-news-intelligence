import { Link } from '@tanstack/react-router'
import { reliabilityBadge } from '#/lib/trust'
import type { VeilleArticle } from '#/lib/api'
import { toggleSaved, useLibrary } from '#/lib/library'

const KIND_LABEL: Record<string, string> = {
  media: 'Presse',
  media_eco: 'Presse économique',
  factcheck: 'Vérification',
  officiel: 'Source officielle',
  onu: 'Nations unies',
  sante_autorite: 'Autorité sanitaire',
  international: 'Presse internationale',
}

export function formatDateFr(iso: string | null | undefined): string {
  if (!iso) return 'Date inconnue'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return iso
  return d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'Africa/Kinshasa' })
}

/**
 * Carte d’article au format « notice » : étiquettes et date, titre en lien, résumé,
 * puis ligne de métadonnées (source, provinces, thèmes). Pas d’image : on lit, on ne feuillette pas.
 */
export function ArticleCard({
  article,
  sourceName,
  sourceKind,
  provinceNames,
  themeLabels,
  langNames,
  highlight,
  onProvince,
  onTheme,
}: {
  article: VeilleArticle
  sourceName?: string
  sourceKind?: string
  provinceNames: Record<string, string>
  themeLabels: Record<string, string>
  langNames: Record<string, string>
  highlight?: string
  onProvince?: (code: string) => void
  onTheme?: (code: string) => void
}) {
  const date = article.publishedAt ?? article.collectedAt
  return (
    <article className="border-b border-[var(--line)] py-7 first:pt-2">
      <div className="flex items-start justify-between gap-3">
      <div className="flex flex-wrap items-center gap-2 text-[13px]">
        <span className="rounded bg-[var(--paper-deep)] px-2 py-0.5 text-[var(--ink-body)]">
          {KIND_LABEL[sourceKind ?? ''] ?? 'Article'}
        </span>
        {article.sensitivity === 'high' ? (
          <span className="rounded bg-[var(--warn-bg)] px-2 py-0.5 text-[var(--warn-ink)]">Sujet sensible</span>
        ) : null}
        {article.lang && article.lang !== 'fr' ? (
          <span className="rounded bg-[var(--brand-soft)] px-2 py-0.5 text-[var(--brand)]">{langNames[article.lang] ?? article.lang}</span>
        ) : null}
        <time dateTime={date ?? undefined} className="text-[var(--ink-soft)]">
          {formatDateFr(date)}
        </time>
      </div>
      <SaveButton article={article} />
      </div>

      <h2 className="mt-3 text-[17px] font-normal leading-7 text-[var(--brand)]">
        <Link to="/articles/$id" params={{ id: String(article.id) }} className="no-underline hover:underline">
          <Highlight text={article.title} term={highlight} />
        </Link>
      </h2>
      {article.excerpt ? (
        <p className="mt-2 line-clamp-4 text-[15px] leading-7 text-[var(--ink-body)]">
          <Highlight text={article.excerpt} term={highlight} />
        </p>
      ) : null}

      <div className="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13px] text-[var(--ink-soft)]">
        <span className="flex items-center gap-1.5">
          {sourceName ?? article.sourceId ?? 'Source'}
          {(() => {
            const badge = reliabilityBadge(article.sourceReliability)
            return badge ? <span className={`rounded px-1.5 py-px text-[11px] ${badge.tone}`}>{badge.label}</span> : null
          })()}
        </span>
        {article.provinces.map((p) => (
          <MetaButton key={p} onClick={onProvince ? () => onProvince(p) : undefined}>
            {provinceNames[p] ?? p}
          </MetaButton>
        ))}
        {article.themes.map((t) => (
          <MetaButton key={t} onClick={onTheme ? () => onTheme(t) : undefined}>
            {themeLabels[t] ?? t}
          </MetaButton>
        ))}
      </div>
    </article>
  )
}

export function SaveButton({ article, withLabel = false }: { article: VeilleArticle; withLabel?: boolean }) {
  const { saved } = useLibrary()
  const on = saved.some((s) => s.id === article.id)
  return (
    <button
      type="button"
      onClick={() => toggleSaved(article)}
      aria-pressed={on}
      aria-label={on ? 'Retirer des enregistrés' : 'Enregistrer'}
      title={on ? 'Retirer des enregistrés' : 'Enregistrer'}
      className={`flex shrink-0 items-center gap-1.5 rounded-md p-1.5 text-sm ${on ? 'text-[var(--brand)]' : 'text-[var(--ink)] hover:bg-[var(--paper-deep)]'}`}
    >
      <svg width="16" height="16" viewBox="0 0 24 24" fill={on ? 'currentColor' : 'none'} stroke="currentColor" strokeWidth="1.8" strokeLinejoin="round" aria-hidden>
        <path d="M6 3h12v18l-6-4-6 4z" />
      </svg>
      {withLabel ? (on ? 'Enregistré' : 'Enregistrer') : null}
    </button>
  )
}

function MetaButton({ children, onClick }: { children: React.ReactNode; onClick?: () => void }) {
  if (!onClick) return <span>{children}</span>
  return (
    <button type="button" onClick={onClick} className="hover:text-[var(--ink)] hover:underline">
      {children}
    </button>
  )
}

function Highlight({ text, term }: { text: string; term?: string }) {
  const t = term?.trim()
  if (!t || t.length < 2) return <>{text}</>
  const parts = text.split(new RegExp(`(${t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'ig'))
  return (
    <>
      {parts.map((p, i) =>
        p.toLowerCase() === t.toLowerCase() ? (
          <mark key={i} className="rounded-sm bg-[#fdf1a6] px-0.5 text-inherit">
            {p}
          </mark>
        ) : (
          p
        ),
      )}
    </>
  )
}
