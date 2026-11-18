import { useState } from 'react'
import type { ProvinceStat } from '#/lib/api'

/**
 * Carte schématique des 26 provinces en tuiles (positions approximatives, nord en haut).
 * Une tuile par province évite qu'une petite province (Kinshasa) disparaisse face à une grande (Tshopo),
 * et s'affiche bien sur téléphone. Couleur = volume d'articles (séquentiel, une seule teinte).
 */
const LAYOUT: Record<string, [col: number, row: number]> = {
  NU: [1, 0], BU: [3, 0], HU: [4, 0],
  SU: [0, 1], MO: [1, 1], TO: [3, 1], IT: [4, 1],
  EQ: [0, 2], TU: [1, 2], SA: [2, 2], MA: [3, 2], NK: [4, 2],
  MN: [0, 3], KS: [1, 3], KE: [2, 3], KO: [3, 3], SK: [4, 3],
  KN: [0, 4], KL: [1, 4], LU: [2, 4], LO: [3, 4], TA: [4, 4],
  KC: [0, 5], KG: [1, 5], HL: [3, 5], HK: [4, 5],
}

// Rampe séquentielle bleue (palette de référence validée) : clair = peu, foncé = beaucoup.
const RAMP = ['#86b6ef', '#5598e7', '#2a78d6', '#1c5cab', '#0d366b'] // validé (ordinal, clair ≥ 2:1)
const EMPTY = '#eceeed'

function bucket(value: number, max: number): number {
  if (value <= 0 || max <= 0) return -1
  return Math.min(RAMP.length - 1, Math.floor((value / max) * RAMP.length - 1e-9))
}

export function ProvinceTileMap({
  stats,
  selected,
  onSelect,
  themeLabels,
}: {
  stats: ProvinceStat[]
  selected: string | null
  onSelect: (code: string | null) => void
  themeLabels: Record<string, string>
}) {
  const [hover, setHover] = useState<ProvinceStat | null>(null)
  const max = Math.max(0, ...stats.map((s) => s.total))
  const byCode = Object.fromEntries(stats.map((s) => [s.code, s]))
  const shown = hover ?? (selected ? byCode[selected] : null)

  return (
    <div className="flex flex-col gap-3">
      <div
        className="grid gap-[2px]"
        style={{ gridTemplateColumns: 'repeat(5, minmax(0, 1fr))', gridTemplateRows: 'repeat(6, 64px)' }}
        role="group"
        aria-label="Carte des provinces de la RDC, volume d’articles"
      >
        {Object.entries(LAYOUT).map(([code, [col, row]]) => {
          const s = byCode[code]
          const b = s ? bucket(s.total, max) : -1
          const fill = b < 0 ? EMPTY : RAMP[b]
          const dark = b >= 2
          const isSel = selected === code
          return (
            <button
              key={code}
              type="button"
              onClick={() => onSelect(isSel ? null : code)}
              onMouseEnter={() => s && setHover(s)}
              onMouseLeave={() => setHover(null)}
              onFocus={() => s && setHover(s)}
              onBlur={() => setHover(null)}
              aria-pressed={isSel}
              aria-label={`${s?.name ?? code} : ${s?.total ?? 0} articles${s?.high ? `, dont ${s.high} sensibles` : ''}`}
              className="flex flex-col items-start justify-between rounded-[4px] p-1.5 text-left transition focus-visible:outline-none"
              style={{
                gridColumn: col + 1,
                gridRow: row + 1,
                background: fill,
                color: dark ? '#ffffff' : 'var(--ink)',
                boxShadow: isSel ? 'inset 0 0 0 3px var(--accent)' : undefined,
              }}
            >
              <span className="text-[11px] font-semibold leading-tight">{s?.name ?? code}</span>
              <span className="flex w-full items-baseline justify-between text-[11px]">
                <span className="text-sm font-bold tabular-nums">{s?.total ?? 0}</span>
                {s && s.high > 0 ? <span title="articles sensibles (santé, sécurité, humanitaire)">⚠ {s.high}</span> : null}
              </span>
            </button>
          )
        })}
      </div>

      <div className="flex flex-wrap items-center gap-2 text-xs text-[var(--ink-soft)]" aria-hidden>
        <span>Moins</span>
        {[EMPTY, ...RAMP].map((c) => (
          <span key={c} className="inline-block h-3 w-6 rounded-sm" style={{ background: c }} />
        ))}
        <span>Plus d’articles</span>
        <span className="ml-auto">⚠ = sujets sensibles · carte schématique</span>
      </div>

      <div className="min-h-[3.5rem] rounded-md border border-[var(--line)] bg-[var(--surface)] px-3 py-2 text-sm" aria-live="polite">
        {shown ? (
          <>
            <p className="font-semibold">
              {shown.name} <span className="font-normal text-[var(--ink-soft)]">(chef-lieu : {shown.capital})</span>
            </p>
            <p className="text-[var(--ink-soft)]">
              {shown.total} articles · {shown.high} sensibles ·{' '}
              {shown.delta === 0 ? 'stable' : shown.delta > 0 ? `+${shown.delta} vs période précédente` : `${shown.delta} vs période précédente`}
              {shown.topTheme ? ` · surtout : ${themeLabels[shown.topTheme] ?? shown.topTheme}` : ''}
            </p>
          </>
        ) : (
          <p className="text-[var(--ink-soft)]">Survolez ou touchez une province ; cliquez pour filtrer le fil.</p>
        )}
      </div>
    </div>
  )
}
