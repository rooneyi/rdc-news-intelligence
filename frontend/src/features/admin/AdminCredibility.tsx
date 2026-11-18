import { useEffect, useState } from 'react'
import { apiGet, rateSource, type AdminSource, type CredibilityScales } from '#/lib/api'
import { RELIABILITY } from '#/lib/trust'

type Draft = { reliability: string; bias: string; transparency: string; note: string }

/** Évaluation éditoriale des médias : une ligne par source, enregistrement ligne par ligne. */
export function AdminCredibility() {
  const [sources, setSources] = useState<AdminSource[] | null>(null)
  const [scales, setScales] = useState<CredibilityScales | null>(null)
  const [drafts, setDrafts] = useState<Record<string, Draft>>({})
  const [saving, setSaving] = useState<string | null>(null)
  const [message, setMessage] = useState<{ id: string; text: string; ok: boolean } | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    apiGet<{ items: AdminSource[]; scales: CredibilityScales }>('/api/v1/admin/sources', { admin: true })
      .then((r) => {
        setSources(r.items)
        setScales(r.scales)
        setDrafts(Object.fromEntries(r.items.map((s) => [s.id, {
          reliability: s.credibility.reliability,
          bias: s.credibility.bias,
          transparency: s.credibility.transparency,
          note: s.credibility.note ?? '',
        }])))
      })
      .catch((e) => setError(e instanceof Error ? e.message : 'Erreur'))
  }, [])

  async function save(id: string) {
    const d = drafts[id]
    setSaving(id)
    try {
      const r = await rateSource(id, d)
      setSources((prev) => prev?.map((s) => (s.id === id ? { ...s, credibility: r.credibility } : s)) ?? prev)
      setMessage({ id, text: 'Enregistré', ok: true })
    } catch (e) {
      setMessage({ id, text: e instanceof Error ? e.message : 'Échec', ok: false })
    } finally {
      setSaving(null)
    }
  }

  const set = (id: string, patch: Partial<Draft>) => setDrafts((prev) => ({ ...prev, [id]: { ...prev[id], ...patch } }))

  return (
    <div className="flex flex-col gap-6">
      <div className="max-w-[72ch]">
        <h1 className="text-2xl font-semibold tracking-tight">Crédibilité des médias</h1>
        <p className="mt-1 text-sm leading-6 text-[var(--ink-soft)]">
          Notez chaque média selon la grille publiée sur la page Médias. Les notes pondèrent l’indice de confiance des
          articles ; elles sont publiques. Laissez « Non évaluée » tant que le média n’a pas été examiné.
        </p>
      </div>
      {error ? <p className="text-sm text-[var(--danger-ink)]">{error}</p> : null}
      <div className="overflow-x-auto rounded-lg border border-[var(--line)] bg-[var(--surface)]">
        <table className="w-full min-w-[960px] border-collapse text-sm">
          <thead>
            <tr className="border-b border-[var(--line)] text-left text-[var(--ink-soft)]">
              <th className="px-4 py-2.5 font-medium">Média</th>
              <th className="px-2 py-2.5 font-medium">Fiabilité</th>
              <th className="px-2 py-2.5 font-medium">Orientation</th>
              <th className="px-2 py-2.5 font-medium">Transparence</th>
              <th className="px-2 py-2.5 font-medium">Justification</th>
              <th className="px-4 py-2.5" />
            </tr>
          </thead>
          <tbody>
            {(sources ?? []).map((s) => {
              const d = drafts[s.id]
              if (!d || !scales) return null
              const dirty = d.reliability !== s.credibility.reliability || d.bias !== s.credibility.bias
                || d.transparency !== s.credibility.transparency || d.note !== (s.credibility.note ?? '')
              return (
                <tr key={s.id} className="border-b border-[var(--line)] align-top last:border-0">
                  <td className="px-4 py-3">
                    <p className="font-medium">{s.name}</p>
                    <span className={`mt-1 inline-block rounded px-1.5 py-px text-[11px] ${RELIABILITY[s.credibility.reliability].tone}`}>
                      {RELIABILITY[s.credibility.reliability].label}
                    </span>
                  </td>
                  <td className="px-2 py-3"><Select label={`Fiabilité de ${s.name}`} value={d.reliability} options={scales.reliability} onChange={(v) => set(s.id, { reliability: v })} /></td>
                  <td className="px-2 py-3"><Select label={`Orientation de ${s.name}`} value={d.bias} options={scales.bias} onChange={(v) => set(s.id, { bias: v })} /></td>
                  <td className="px-2 py-3"><Select label={`Transparence de ${s.name}`} value={d.transparency} options={scales.transparency} onChange={(v) => set(s.id, { transparency: v })} /></td>
                  <td className="px-2 py-3">
                    <label className="sr-only" htmlFor={`note-${s.id}`}>Justification pour {s.name}</label>
                    <textarea
                      id={`note-${s.id}`}
                      rows={1}
                      value={d.note}
                      maxLength={1000}
                      onChange={(e) => set(s.id, { note: e.target.value })}
                      placeholder="Sources, faits relevés…"
                      className="w-56 resize-y rounded-md border border-[var(--input)] bg-transparent px-2 py-1.5 text-sm"
                    />
                  </td>
                  <td className="whitespace-nowrap px-4 py-3 text-right">
                    <button
                      type="button"
                      disabled={!dirty || saving === s.id}
                      onClick={() => void save(s.id)}
                      className="rounded-md bg-[var(--brand)] px-3 py-1.5 text-sm font-medium text-[var(--on-brand)] disabled:opacity-40"
                    >
                      {saving === s.id ? 'Enregistrement…' : 'Enregistrer'}
                    </button>
                    {message?.id === s.id ? (
                      <p role="status" className={`mt-1 text-xs ${message.ok ? 'text-[var(--ok-ink)]' : 'text-[var(--danger-ink)]'}`}>{message.text}</p>
                    ) : null}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
        {!sources && !error ? <p className="px-4 py-6 text-sm text-[var(--ink-soft)]">Chargement…</p> : null}
      </div>
    </div>
  )
}

function Select({ label, value, options, onChange }: { label: string; value: string; options: Record<string, string>; onChange: (v: string) => void }) {
  return (
    <select
      aria-label={label}
      value={value}
      onChange={(e) => onChange(e.target.value)}
      className="rounded-md border border-[var(--input)] bg-transparent px-2 py-1.5 text-sm"
    >
      {Object.entries(options).map(([code, text]) => (
        <option key={code} value={code}>{text}</option>
      ))}
    </select>
  )
}
