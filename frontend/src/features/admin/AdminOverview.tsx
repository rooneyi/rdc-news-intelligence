import { useEffect, useState } from 'react'
import { Card, CardContent, CardHeader, CardTitle } from '#/components/ui/card'
import { apiGet } from '#/lib/api'

type OverviewPayload = {
  status?: string
  articles?: number
  sources?: number
  checks?: number
  stats?: {
    total_articles?: number
    embedded_articles?: number
    total_sources?: number
    embedding_coverage?: number
  }
  crawler?: {
    running?: boolean
    latest?: null | {
      status?: string
      saved?: number
      skipped?: number
      startedAt?: string
    }
  }
  top_sources?: Array<{ source: string; count: number }>
}

export function AdminOverview() {
  const [data, setData] = useState<OverviewPayload | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    apiGet<OverviewPayload>('/api/v1/admin/overview', { admin: true })
      .then(setData)
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  if (error) return <p className="text-sm text-red-700">{error}</p>
  if (!data) return <p className="text-sm text-[var(--ink-soft)]">Chargement…</p>

  const articles = data.stats?.total_articles ?? data.articles ?? 0
  const sources = data.stats?.total_sources ?? data.sources ?? 0
  const embedded = data.stats?.embedded_articles
  const coverage = data.stats?.embedding_coverage

  return (
    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <Card>
        <CardHeader>
          <CardTitle>Articles</CardTitle>
        </CardHeader>
        <CardContent className="text-3xl font-semibold tabular-nums tracking-tight">{articles}</CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>Sources</CardTitle>
        </CardHeader>
        <CardContent className="text-3xl font-semibold tabular-nums tracking-tight">{sources}</CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>{embedded != null ? 'Embarqués' : 'Checks'}</CardTitle>
        </CardHeader>
        <CardContent className="text-3xl font-semibold tabular-nums tracking-tight">
          {embedded != null ? embedded : (data.checks ?? '—')}
        </CardContent>
      </Card>
      {coverage != null ? (
        <Card>
          <CardHeader>
            <CardTitle>Couverture embeddings</CardTitle>
          </CardHeader>
          <CardContent className="text-3xl font-semibold tabular-nums tracking-tight">
            {Math.round(coverage * (coverage <= 1 ? 100 : 1))}%
          </CardContent>
        </Card>
      ) : null}
      <Card className="sm:col-span-2 lg:col-span-3">
        <CardHeader>
          <CardTitle>Crawler</CardTitle>
        </CardHeader>
        <CardContent className="text-sm text-[var(--ink-soft)]">
          {data.crawler?.running
            ? 'En cours…'
            : data.crawler?.latest
              ? `Dernier: ${data.crawler.latest.status ?? '—'} — sauvés ${data.crawler.latest.saved ?? 0}, ignorés ${data.crawler.latest.skipped ?? 0}`
              : 'Aucun détail crawler dans l’overview'}
        </CardContent>
      </Card>
      {data.top_sources && data.top_sources.length > 0 ? (
        <Card className="sm:col-span-2 lg:col-span-3">
          <CardHeader>
            <CardTitle>Top sources</CardTitle>
          </CardHeader>
          <CardContent>
            <ul className="flex flex-col gap-2 text-sm">
              {data.top_sources.slice(0, 8).map((row) => (
                <li key={row.source} className="flex justify-between border-b border-[var(--line)] py-2">
                  <span>{row.source}</span>
                  <span className="font-semibold">{row.count}</span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      ) : null}
    </div>
  )
}
