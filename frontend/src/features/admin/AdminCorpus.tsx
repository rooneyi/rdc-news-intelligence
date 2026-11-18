import { useEffect, useState } from 'react'
import { Card, CardContent, CardHeader, CardTitle } from '#/components/ui/card'
import { apiGet } from '#/lib/api'

type CorpusPayload = {
  total?: number
  bySource?: Array<{ sourceId?: string; source?: string; count: number }>
  stats?: {
    total_articles?: number
    embedded_articles?: number
    embedding_coverage?: number
  }
  sources_breakdown?: Array<{ source: string; count: number }>
}

export function AdminCorpus() {
  const [data, setData] = useState<CorpusPayload | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    apiGet<CorpusPayload>('/api/v1/admin/corpus', { admin: true })
      .then(setData)
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  if (error) return <p className="text-sm text-red-700">{error}</p>
  if (!data) return <p className="text-sm text-[var(--ink-soft)]">Chargement…</p>

  const total = data.stats?.total_articles ?? data.total ?? 0
  const rows =
    data.bySource?.map((r) => ({
      key: r.sourceId || r.source || '?',
      label: r.sourceId || r.source || '?',
      count: r.count,
    })) ??
    data.sources_breakdown?.map((r) => ({
      key: r.source,
      label: r.source,
      count: r.count,
    })) ??
    []

  return (
    <Card>
      <CardHeader>
        <CardTitle>Corpus — {total} articles</CardTitle>
      </CardHeader>
      <CardContent>
        <ul className="flex flex-col gap-2 text-sm">
          {rows.map((row) => (
            <li key={row.key} className="flex justify-between border-b border-[var(--line)] py-2">
              <span>{row.label}</span>
              <span className="font-semibold">{row.count}</span>
            </li>
          ))}
          {rows.length === 0 ? (
            <li className="text-[var(--ink-soft)]">Aucune répartition disponible</li>
          ) : null}
        </ul>
      </CardContent>
    </Card>
  )
}
